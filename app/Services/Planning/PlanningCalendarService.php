<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\Absence;
use App\Models\Employee;
use App\Models\PlanningEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Builds the month calendar: full weeks (Monday to Sunday) with, for each day, the planned
 * tasks labelled by their workers and the workers who are absent.
 */
final class PlanningCalendarService
{
    /**
     * @return list<array{
     *     date: CarbonImmutable,
     *     isCurrentMonth: bool,
     *     entries: list<array{entry: PlanningEntry, workers: string}>,
     *     absentees: list<string>,
     * }>
     */
    public function daysFor(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
        $to = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);

        $workerNames = $this->workerNames();
        $entriesByDate = $this->entriesBetween($from, $to)
            ->groupBy(fn (PlanningEntry $entry): string => $entry->date->toDateString());
        $absences = $this->absencesBetween($from, $to);

        $days = [];

        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            $day = $date->toDateString();

            $entries = $entriesByDate->get($day, new EloquentCollection)
                ->map(fn (PlanningEntry $entry): array => [
                    'entry' => $entry,
                    'workers' => implode(', ', $this->namesOf($entry->employees->modelKeys(), $workerNames)),
                ])
                ->values()
                ->all();

            $absentIds = $absences
                ->filter(fn (Absence $absence): bool => $absence->starts_on->toDateString() <= $day
                    && $absence->ends_on->toDateString() >= $day)
                ->pluck('employee_id')
                ->all();

            $days[] = [
                'date' => $date,
                'isCurrentMonth' => $date->isSameMonth($month),
                'entries' => $entries,
                'absentees' => $this->namesOf($absentIds, $workerNames),
            ];
        }

        return $days;
    }

    /**
     * @return Collection<int, PlanningEntry>
     */
    private function entriesBetween(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return PlanningEntry::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with('employees')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (PlanningEntry $entry): int => $entry->period->sortOrder())
            ->values();
    }

    /**
     * @return Collection<int, Absence>
     */
    private function absencesBetween(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Absence::query()
            ->whereDate('starts_on', '<=', $to->toDateString())
            ->whereDate('ends_on', '>=', $from->toDateString())
            ->get();
    }

    /**
     * Last names in alphabetical order, followed by the first name's initial only for
     * workers sharing the same last name.
     *
     * @return Collection<int, string>
     */
    private function workerNames(): Collection
    {
        $employees = Employee::query()->orderBy('last_name')->orderBy('first_name')->get();
        $occurrences = $employees->countBy('last_name');

        return $employees->mapWithKeys(fn (Employee $employee): array => [
            $employee->id => $occurrences[$employee->last_name] > 1
                ? sprintf('%s %s.', $employee->last_name, mb_substr($employee->first_name, 0, 1))
                : $employee->last_name,
        ]);
    }

    /**
     * @param  array<int, int>  $employeeIds
     * @param  Collection<int, string>  $workerNames
     * @return list<string>
     */
    private function namesOf(array $employeeIds, Collection $workerNames): array
    {
        return $workerNames->only($employeeIds)->values()->all();
    }
}
