<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('employee_team', function (Blueprint $table): void {
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->primary(['employee_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_team');
    }
};
