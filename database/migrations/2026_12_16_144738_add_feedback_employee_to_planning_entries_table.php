<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->foreignId('feedback_employee_id')->nullable()->after('duration_minutes')->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('feedback_employee_id');
        });
    }
};
