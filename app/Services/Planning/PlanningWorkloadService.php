<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\Absence;
use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\PlanningEntryDate;
use Illuminate\Database\Eloquent\Builder;

final class PlanningWorkloadService
{
    public const int MAX_MINUTES_PER_DAY = 9 * 60;

    /**
     * Non-blocking warnings: more than 9 hours planned, or employee absent.
     *
     * @return list<string>
     */
    public function warningsFor(PlanningEntry $entry): array
    {
        $warnings = [];

        foreach ($entry->employees as $employee) {
            foreach ($entry->dates as $entryDate) {
                $date = $entryDate->date;

                $totalMinutes = PlanningEntry::query()
                    ->whereHas('dates', fn (Builder $query): Builder => $query->whereDate('date', $date->toDateString()))
                    ->whereHas('employees', fn (Builder $query): Builder => $query->whereKey($employee->id))
                    ->get()
                    ->sum(fn (PlanningEntry $other): int => $other->duration_minutes);

                if ($totalMinutes > self::MAX_MINUTES_PER_DAY) {
                    $warnings[] = sprintf(
                        '%s : %dh%02d planifiées le %s (plus de 9 h)',
                        $employee->full_name,
                        intdiv($totalMinutes, 60),
                        $totalMinutes % 60,
                        $date->format('d/m/Y'),
                    );
                }

                $absence = $this->absenceOf($employee, $entryDate);

                if ($absence instanceof Absence) {
                    $warnings[] = sprintf('%s est absent le %s (%s)', $employee->full_name, $date->format('d/m/Y'), $absence->reason);
                }
            }
        }

        return $warnings;
    }

    private function absenceOf(Employee $employee, PlanningEntryDate $entryDate): ?Absence
    {
        return $employee->absences()->covering($entryDate->date)->first();
    }
}
