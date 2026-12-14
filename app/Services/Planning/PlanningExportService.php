<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\PlanningEntry;
use App\Models\Team;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Loads a team's planning entries for a period, ordered by date then period (morning first).
 */
final class PlanningExportService
{
    /**
     * @return Collection<int, PlanningEntry>
     */
    public function entriesFor(Team $team, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $range = [$from->toDateString(), $to->toDateString()];

        return PlanningEntry::query()
            ->where('team_id', $team->id)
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
