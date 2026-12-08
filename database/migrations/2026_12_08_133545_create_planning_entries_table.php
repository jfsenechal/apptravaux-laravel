<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('planning_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('village_id')->constrained()->restrictOnDelete();
            $table->foreignId('building_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location_detail');
            $table->text('description');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_eligible');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_entries');
    }
};
