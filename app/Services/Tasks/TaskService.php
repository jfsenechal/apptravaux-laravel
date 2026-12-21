<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Saves a task with its workers and remembers its new locations.
 */
final readonly class TaskService
{
    public function __construct(private TaskLocationService $locations) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $employeeIds
     */
    public function save(Task $entry, array $attributes, array $employeeIds): Task
    {
        $previousLocation = $entry->exists ? $entry->location : null;

        DB::transaction(function () use ($entry, $attributes, $employeeIds, $previousLocation): void {
            $entry->fill($attributes)->save();
            $entry->employees()->sync($employeeIds);

            $this->locations->remember($entry->location, $previousLocation);
        });

        return $entry->refresh();
    }
}
