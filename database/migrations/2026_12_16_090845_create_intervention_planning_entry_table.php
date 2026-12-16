<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('intervention_planning_entry', function (Blueprint $table): void {
            $table->foreignId('intervention_id')->constrained()->cascadeOnDelete();
            $table->foreignId('planning_entry_id')->constrained()->cascadeOnDelete();
            $table->primary(['intervention_id', 'planning_entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intervention_planning_entry');
    }
};
