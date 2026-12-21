<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Models\Absence;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;

final class TaskWorkloadService
{
    public const int MAX_MINUTES_PER_DAY = 9 * 60;

    /**
     * Non-blocking warnings: more than 9 hours on the day (reported durations, else the
     * periods' expected durations), or employee absent.
     *
     * @return list<string>
     */
    public function warningsFor(Task $entry): array
    {
        $warnings = [];
        $date = $entry->date;

        foreach ($entry->employees as $employee) {
            $totalMinutes = Task::query()
                ->whereDate('date', $date->toDateString())
                ->whereHas('employees', fn (Builder $query): Builder => $query->whereKey($employee->id))
                ->get()
                ->sum(fn (Task $other): int => $other->effective_minutes);

            if ($totalMinutes > self::MAX_MINUTES_PER_DAY) {
                $warnings[] = sprintf(
                    '%s : %s de travail le %s (plus de 9 h)',
                    $employee->full_name,
                    Task::formatMinutes($totalMinutes),
                    $date->format('d/m/Y'),
                );
            }

            $absence = $employee->absences()->covering($date)->first();

            if ($absence instanceof Absence) {
                $warnings[] = sprintf('%s est absent le %s (%s)', $employee->full_name, $date->format('d/m/Y'), $absence->reason);
            }
        }

        return $warnings;
    }
}
