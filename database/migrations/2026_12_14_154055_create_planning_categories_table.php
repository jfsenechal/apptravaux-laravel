<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('planning_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->foreignId('planning_category_id')->nullable()->after('team_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('planning_category_id');
        });

        Schema::dropIfExists('planning_categories');
    }
};
