<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The teams copied from the legacy planning categories duplicate these categories: only the
 * fixed crews remain, and the team of a task becomes optional. Not reversible.
 */
return new class() extends Migration
{
    private const string PREFIX = 'Equipe ';

    private const array CATEGORY_TEAMS = [
        'Equipe Cadre de vie / Parc et Jardin',
        'Equipe Ouvriers',
        'Equipe Bâtiment - Patrimoine',
        'Equipe Voirie',
        'Equipe Cimetières',
        'Equipe Ateliers (dépôt)',
    ];

    public function up(): void
    {
        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->foreignId('team_id')->nullable()->change();
        });

        DB::transaction(function (): void {
            foreach (DB::table('teams')->whereIn('name', self::CATEGORY_TEAMS)->get(['id', 'name']) as $team) {
                $this->keepTeamAsCategory((int) $team->id, Str::after($team->name, self::PREFIX));

                DB::table('planning_entries')->where('team_id', $team->id)->update(['team_id' => null]);
                DB::table('teams')->where('id', $team->id)->delete();
            }

            // Test team, only removed while nothing uses it.
            DB::table('teams')
                ->where('name', 'ezezez')
                ->whereNotIn('id', DB::table('planning_entries')->whereNotNull('team_id')->select('team_id'))
                ->delete();
        });
    }

    /**
     * Tasks without a category get the one named after their team, so nothing is lost.
     */
    private function keepTeamAsCategory(int $teamId, string $categoryName): void
    {
        $uncategorized = DB::table('planning_entries')->where('team_id', $teamId)->whereNull('planning_category_id');

        if ($uncategorized->doesntExist()) {
            return;
        }

        $categoryId = DB::table('planning_categories')->where('name', $categoryName)->value('id')
            ?? DB::table('planning_categories')->insertGetId(['name' => $categoryName, 'created_at' => now(), 'updated_at' => now()]);

        $uncategorized->update(['planning_category_id' => $categoryId]);
    }
};
