<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\PlanningCategory;
use App\Models\PlanningEntry;
use App\Models\Team;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Loads the planning entries of a category, optionally limited to a team, for a period, ordered by date then period (morning first).
 */
final class PlanningExportService
{
    /**
     * @return Collection<int, PlanningEntry>
     */
    public function entriesFor(PlanningCategory $category, ?Team $team, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $range = [$from->toDateString(), $to->toDateString()];

        return PlanningEntry::query()
            ->where('planning_category_id', $category->id)
            ->when($team, fn (Builder $query, Team $team): Builder => $query->where('team_id', $team->id))
            ->whereBetween('date', $range)
            ->with([
                'employees' => fn ($query) => $query->orderBy('last_name')->orderBy('first_name'),
                'employees.absences',
                'village',
                'building',
            ])
            ->get()
            ->sortBy([
                fn (PlanningEntry $a, PlanningEntry $b): int => $a->date <=> $b->date,
                fn (PlanningEntry $a, PlanningEntry $b): int => $a->period->sortOrder() <=> $b->period->sortOrder(),
                fn (PlanningEntry $a, PlanningEntry $b): int => $a->id <=> $b->id,
            ])
            ->values();
    }
}
