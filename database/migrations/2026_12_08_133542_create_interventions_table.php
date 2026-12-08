<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('interventions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('status_id')->constrained()->restrictOnDelete();
            $table->foreignId('priority_id')->constrained()->restrictOnDelete();
            $table->foreignId('domain_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('building_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description');
            $table->text('assignment')->nullable();
            $table->text('solution')->nullable();
            $table->string('workflow_state', 32)->index();
            $table->date('introduced_on');
            $table->date('reminder_on')->nullable();
            $table->date('submitted_on')->nullable();
            $table->date('solved_on')->nullable();
            $table->date('validated_on')->nullable();
            $table->date('execution_on')->nullable()->index();
            $table->decimal('labour_cost', 9, 2)->nullable();
            $table->decimal('material_cost', 9, 2)->nullable();
            $table->boolean('is_transmitted')->default(false);
            $table->boolean('is_assigned_to_private')->default(false)->index();
            $table->boolean('needs_visit')->default(false);
            $table->boolean('is_archived')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interventions');
    }
};
