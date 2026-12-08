<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\PlanningEntryDate;
use App\Models\Team;
use App\Services\Planning\PlanningExportService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Planning matrix: one row per entry, one column per employee (1 when assigned), with an hours total row.
 */
final readonly class PlanningMatrixXlsx
{
    public function __construct(private PlanningExportService $entries) {}

    /**
     * Writes the spreadsheet to a temporary file and returns its path.
     */
    public function build(Team $team, CarbonInterface $from, CarbonInterface $to, string $title): string
    {
        $entries = $this->entries->entriesFor($team, $from, $to);

        /** @var Collection<int, Employee> $employees */
        $employees = $entries
            ->flatMap(fn (PlanningEntry $entry): Collection => $entry->employees)
            ->unique('id')
            ->sortBy(fn (Employee $employee): string => $employee->last_name.' '.$employee->first_name)
            ->values();

        $directory = storage_path('app/tmp');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/'.Str::uuid()->toString().'.xlsx';

        $writer = new Writer;
        $writer->openToFile($path);

        $writer->addRow(Row::fromValues([sprintf('Planning %s — %s', $team->name, $title)]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues([
            'Date(s)', 'Description', 'Village', 'Lieu', 'Bâtiment', 'Début', 'Fin', 'Durée (h)', 'Éligible',
            ...$employees->map(fn (Employee $employee): string => $employee->full_name)->all(),
        ]));

        $totals = $employees->mapWithKeys(fn (Employee $employee): array => [$employee->id => 0.0])->all();

        foreach ($entries as $entry) {
            $hours = round($entry->duration_minutes / 60, 2);
            $assigned = $entry->employees->pluck('id')->all();

            foreach ($assigned as $employeeId) {
                $totals[$employeeId] += $hours * $entry->dates->count();
            }

            $writer->addRow(Row::fromValues([
                $entry->dates->map(fn (PlanningEntryDate $date): string => $date->date->format('d/m/Y'))->implode(', '),
                Str::limit($entry->description, 120),
                $entry->village->name,
                $entry->location_detail,
                $entry->building->name ?? '',
                mb_substr((string) $entry->starts_at, 0, 5),
                mb_substr((string) $entry->ends_at, 0, 5),
                $hours,
                $entry->is_eligible ? 'Oui' : 'Non',
                ...$employees->map(fn (Employee $employee): int|string => in_array($employee->id, $assigned, true) ? 1 : '')->all(),
            ]));
        }

        $writer->addRow(Row::fromValues([
            'Total heures', '', '', '', '', '', '', '', '',
            ...$employees->map(fn (Employee $employee): float => round($totals[$employee->id], 2))->all(),
        ]));

        $writer->close();

        return $path;
    }
}
