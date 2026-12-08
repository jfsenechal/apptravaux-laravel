<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\PlanningEntryDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Canonical overlap rule: an employee may not have two entries on the same date whose
 * [starts_at, ends_at) intervals intersect. Touching intervals do not conflict.
 */
final class PlanningConflictService
{
    public static function normalizeTime(string $time): string
    {
        return CarbonImmutable::parse($time)->format('H:i:s');
    }

    /**
     * @param  array<int, mixed>  $dates
     * @param  array<int, mixed>  $employeeIds
     * @return Collection<int, array{employee: Employee, date: string, entry: PlanningEntry}>
     */
    public function find(array $dates, array $employeeIds, ?string $startsAt, ?string $endsAt, ?int $ignoreEntryId = null): Collection
    {
        $dates = collect($dates)
            ->filter(fn (mixed $date): bool => filled($date))
            ->map(fn (mixed $date): string => CarbonImmutable::parse($date)->toDateString())
            ->unique()
            ->values();

        $employeeIds = collect($employeeIds)
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($dates->isEmpty() || $employeeIds->isEmpty() || blank($startsAt) || blank($endsAt)) {
            return collect();
        }

        $start = self::normalizeTime($startsAt);
        $end = self::normalizeTime($endsAt);

        if ($start >= $end) {
            return collect();
        }

        $entries = PlanningEntry::query()
            ->when($ignoreEntryId, fn (Builder $query, int $id): Builder => $query->whereKeyNot($id))
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->whereHas('dates', fn (Builder $query): Builder => $query->whereIn('date', $dates->all()))
            ->whereHas('employees', fn (Builder $query): Builder => $query->whereIn('employees.id', $employeeIds->all()))
            ->with([
                'dates' => fn ($query) => $query->whereIn('date', $dates->all()),
                'employees' => fn ($query) => $query->whereIn('employees.id', $employeeIds->all()),
            ])
            ->orderBy('id')
            ->get();

        return $entries->flatMap(fn (PlanningEntry $entry): Collection => $entry->employees->flatMap(
            fn (Employee $employee): Collection => $entry->dates->map(fn (PlanningEntryDate $date): array => [
                'employee' => $employee,
                'date' => $date->date->toDateString(),
                'entry' => $entry,
            ]),
        ))->values();
    }
}
