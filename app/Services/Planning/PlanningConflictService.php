<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Enums\DayPeriod;
use App\Models\Employee;
use App\Models\PlanningEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Canonical overlap rule: an employee may not have two entries on the same date whose
 * periods overlap. Morning and afternoon do not overlap; the full day overlaps both.
 */
final class PlanningConflictService
{
    /**
     * @param  array<int, mixed>  $employeeIds
     * @return Collection<int, array{employee: Employee, entry: PlanningEntry}>
     */
    public function find(mixed $date, array $employeeIds, DayPeriod|string|null $period, ?int $ignoreEntryId = null): Collection
    {
        $employeeIds = collect($employeeIds)
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        $period = is_string($period) ? DayPeriod::tryFrom($period) : $period;

        if (blank($date) || $employeeIds->isEmpty() || ! $period instanceof DayPeriod) {
            return collect();
        }

        $entries = PlanningEntry::query()
            ->when($ignoreEntryId, fn (Builder $query, int $id): Builder => $query->whereKeyNot($id))
            ->whereDate('date', CarbonImmutable::parse($date)->toDateString())
            ->whereIn('period', $period->overlappingPeriods())
            ->whereHas('employees', fn (Builder $query): Builder => $query->whereIn('employees.id', $employeeIds->all()))
            ->with(['employees' => fn ($query) => $query->whereIn('employees.id', $employeeIds->all())])
            ->orderBy('id')
            ->get();

        return $entries->flatMap(fn (PlanningEntry $entry): Collection => $entry->employees->map(
            fn (Employee $employee): array => ['employee' => $employee, 'entry' => $entry],
        ))->values();
    }

    /**
     * @param  Collection<int, array{employee: Employee, entry: PlanningEntry}>  $conflicts
     */
    public function describe(Collection $conflicts): string
    {
        return 'Chevauchement : '.$conflicts->take(5)->map(fn (array $conflict): string => sprintf(
            '%s avec la tâche n°%d (%s)',
            $conflict['employee']->full_name,
            $conflict['entry']->id,
            $conflict['entry']->period->getLabel(),
        ))->implode(' ; ');
    }
}
