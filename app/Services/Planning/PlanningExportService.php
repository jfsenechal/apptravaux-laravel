<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\PlanningEntry;
use App\Models\PlanningEntryDate;
use App\Models\Team;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Loads a team's planning entries for a period, ordered by earliest date in range then start time.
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
            ->whereHas('dates', fn (Builder $query): Builder => $query->whereBetween('date', $range))
            ->with([
                'dates' => fn ($query) => $query->whereBetween('date', $range),
                'employees' => fn ($query) => $query->orderBy('last_name')->orderBy('first_name'),
                'employees.absences',
                'village',
                'building',
            ])
            ->get()
            ->sortBy(fn (PlanningEntry $entry): string => $entry->dates->min(fn (PlanningEntryDate $date): string => $date->date->toDateString()).' '.$entry->starts_at)
            ->values();
    }
}
