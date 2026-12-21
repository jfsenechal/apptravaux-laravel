<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planning entries become tasks: tables, key columns, constraint names and the "planning" user role.
 * Foreign keys are dropped and added again so that their names follow the new table names.
 * Table names are written out so that Larastan can follow the schema.
 */
return new class() extends Migration
{
    public function up(): void
    {
        $this->dropForeignKeys('planning_entries', ['team_id', 'user_id', 'planning_category_id', 'feedback_employee_id']);
        $this->dropForeignKeys('employee_planning_entry', ['employee_id', 'planning_entry_id']);
        $this->dropForeignKeys('intervention_planning_entry', ['intervention_id', 'planning_entry_id']);

        Schema::rename('planning_entries', 'tasks');
        Schema::rename('planning_categories', 'task_categories');
        Schema::rename('employee_planning_entry', 'employee_task');
        Schema::rename('intervention_planning_entry', 'intervention_task');

        Schema::table('tasks', function (Blueprint $table): void {
            $table->renameColumn('planning_category_id', 'task_category_id');
            $table->renameIndex('planning_entries_date_index', 'tasks_date_index');
        });

        Schema::table('task_categories', function (Blueprint $table): void {
            $table->renameIndex('planning_categories_name_unique', 'task_categories_name_unique');
        });

        Schema::table('employee_task', function (Blueprint $table): void {
            $table->renameColumn('planning_entry_id', 'task_id');
        });

        Schema::table('intervention_task', function (Blueprint $table): void {
            $table->renameColumn('planning_entry_id', 'task_id');
        });

        $this->addForeignKeys('tasks', 'task_categories', 'employee_task', 'intervention_task', 'task_category_id', 'task_id');
        $this->renameRole('planning', 'task');
    }

    public function down(): void
    {
        $this->dropForeignKeys('tasks', ['team_id', 'user_id', 'task_category_id', 'feedback_employee_id']);
        $this->dropForeignKeys('employee_task', ['employee_id', 'task_id']);
        $this->dropForeignKeys('intervention_task', ['intervention_id', 'task_id']);

        Schema::rename('tasks', 'planning_entries');
        Schema::rename('task_categories', 'planning_categories');
        Schema::rename('employee_task', 'employee_planning_entry');
        Schema::rename('intervention_task', 'intervention_planning_entry');

        Schema::table('planning_entries', function (Blueprint $table): void {
            $table->renameColumn('task_category_id', 'planning_category_id');
            $table->renameIndex('tasks_date_index', 'planning_entries_date_index');
        });

        Schema::table('planning_categories', function (Blueprint $table): void {
            $table->renameIndex('task_categories_name_unique', 'planning_categories_name_unique');
        });

        Schema::table('employee_planning_entry', function (Blueprint $table): void {
            $table->renameColumn('task_id', 'planning_entry_id');
        });

        Schema::table('intervention_planning_entry', function (Blueprint $table): void {
            $table->renameColumn('task_id', 'planning_entry_id');
        });

        $this->addForeignKeys('planning_entries', 'planning_categories', 'employee_planning_entry', 'intervention_planning_entry', 'planning_category_id', 'planning_entry_id');
        $this->renameRole('task', 'planning');
    }

    /**
     * Drops the foreign keys, then the index MariaDB kept under the same name to back each of them.
     *
     * @param  list<string>  $columns
     */
    private function dropForeignKeys(string $tableName, array $columns): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->dropForeign([$column]);
            }
        });

        foreach ($columns as $column) {
            $index = $tableName.'_'.$column.'_foreign';

            if (Schema::hasIndex($tableName, $index)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }

    private function addForeignKeys(string $entries, string $categories, string $employees, string $interventions, string $categoryKey, string $entryKey): void
    {
        Schema::table($entries, function (Blueprint $table) use ($categories, $categoryKey): void {
            $table->foreign('team_id')->references('id')->on('teams')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign($categoryKey)->references('id')->on($categories)->nullOnDelete();
            $table->foreign('feedback_employee_id')->references('id')->on('employees')->nullOnDelete();
        });

        Schema::table($employees, function (Blueprint $table) use ($entries, $entryKey): void {
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            $table->foreign($entryKey)->references('id')->on($entries)->cascadeOnDelete();
        });

        Schema::table($interventions, function (Blueprint $table) use ($entries, $entryKey): void {
            $table->foreign('intervention_id')->references('id')->on('interventions')->cascadeOnDelete();
            $table->foreign($entryKey)->references('id')->on($entries)->cascadeOnDelete();
        });
    }

    private function renameRole(string $from, string $to): void
    {
        DB::table('users')->whereJsonContains('roles', $from)->orderBy('id')->each(function (object $user) use ($from, $to): void {
            /** @var list<string> $roles */
            $roles = json_decode($user->roles, true);

            DB::table('users')->where('id', $user->id)->update([
                'roles' => json_encode(array_values(array_map(fn (string $role): string => $role === $from ? $to : $role, $roles))),
            ]);
        });
    }
};
