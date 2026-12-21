<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Models\Task;
use App\Models\Team;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Loads the tasks of a period, optionally limited to a team, ordered by date then period (morning first).
 */
final class TaskExportService
{
    /**
     * @return Collection<int, Task>
     */
    public function entriesFor(?Team $team, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $range = [$from->toDateString(), $to->toDateString()];

        return Task::query()
            ->when($team, fn (Builder $query, Team $team): Builder => $query->where('team_id', $team->id))
            ->whereBetween('date', $range)
            ->with([
                'employees' => fn ($query) => $query->orderBy('last_name')->orderBy('first_name'),
                'employees.absences',
            ])
            ->get()
            ->sortBy([
                fn (Task $a, Task $b): int => $a->date <=> $b->date,
                fn (Task $a, Task $b): int => $a->period->sortOrder() <=> $b->period->sortOrder(),
                fn (Task $a, Task $b): int => $a->id <=> $b->id,
            ])
            ->values();
    }
}
