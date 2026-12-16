<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\PlanningEntry;
use Illuminate\Support\Facades\DB;

/**
 * Saves a planning entry with its workers and remembers its new locations.
 */
final readonly class PlanningEntryService
{
    public function __construct(private PlanningLocationService $locations) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $employeeIds
     */
    public function save(PlanningEntry $entry, array $attributes, array $employeeIds): PlanningEntry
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
