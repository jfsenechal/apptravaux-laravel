<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A planning entry now covers a single day and a period (morning, afternoon or full day).
 * The real duration comes later from the workers' feedback. Entries with several dates
 * are split into one entry per date.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->date('date')->nullable()->index()->after('description');
            $table->string('period')->nullable()->after('date');
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('period');
        });

        // Copies created below already have a date: they are not visited again.
        DB::table('planning_entries')->whereNull('date')->lazyById()->each(function (object $entry): void {
            $dates = DB::table('planning_entry_dates')->where('planning_entry_id', $entry->id)->orderBy('date')->pluck('date');
            $period = $this->periodFor((string) $entry->starts_at, (string) $entry->ends_at);

            if ($dates->isEmpty()) {
                DB::table('planning_entries')->delete($entry->id);

                return;
            }

            DB::table('planning_entries')->where('id', $entry->id)->update(['date' => $dates->first(), 'period' => $period]);

            $employeeIds = DB::table('employee_planning_entry')->where('planning_entry_id', $entry->id)->pluck('employee_id');

            foreach ($dates->slice(1) as $date) {
                $copy = collect((array) $entry)->except('id')->merge(['date' => $date, 'period' => $period])->all();
                $copyId = DB::table('planning_entries')->insertGetId($copy);

                DB::table('employee_planning_entry')->insert($employeeIds->map(fn (mixed $employeeId): array => [
                    'planning_entry_id' => $copyId,
                    'employee_id' => $employeeId,
                ])->all());
            }
        });

        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->date('date')->nullable(false)->change();
            $table->string('period')->nullable(false)->change();
            $table->dropColumn(['starts_at', 'ends_at']);
        });

        Schema::dropIfExists('planning_entry_dates');
    }

    public function down(): void
    {
        Schema::create('planning_entry_dates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('planning_entry_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->unique(['planning_entry_id', 'date']);
        });

        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->time('starts_at')->default('07:00:00');
            $table->time('ends_at')->default('16:00:00');
        });

        DB::table('planning_entries')->where('period', 'morning')->update(['ends_at' => '12:00:00']);
        DB::table('planning_entries')->where('period', 'afternoon')->update(['starts_at' => '12:00:00']);
        DB::table('planning_entry_dates')->insertUsing(
            ['planning_entry_id', 'date'],
            DB::table('planning_entries')->select(['id', 'date']),
        );

        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->dropIndex(['date']);
            $table->dropColumn(['date', 'period', 'duration_minutes']);
        });
    }

    private function periodFor(string $startsAt, string $endsAt): string
    {
        return match (true) {
            $endsAt <= '13:00:00' => 'morning',
            $startsAt >= '12:00:00' => 'afternoon',
            default => 'full_day',
        };
    }
};
