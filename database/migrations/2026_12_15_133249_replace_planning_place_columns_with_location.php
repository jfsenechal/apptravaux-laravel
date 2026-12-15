<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The place of a planning entry becomes a single free text. Not reversible: for imported entries
 * the dropped village was only guessed from that text, which is kept as is.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('village_id');
            $table->dropConstrainedForeignId('building_id');
        });

        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->renameColumn('location_detail', 'location');
        });

        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->string('location')->nullable()->change();
        });
    }
};
