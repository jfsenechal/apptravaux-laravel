<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('planning_entry_dates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('planning_entry_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->unique(['planning_entry_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_entry_dates');
    }
};
