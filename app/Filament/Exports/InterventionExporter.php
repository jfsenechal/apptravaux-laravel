<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use App\Enums\WorkflowState;
use App\Models\Intervention;
use Carbon\CarbonInterface;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

final class InterventionExporter extends Exporter
{
    protected static ?string $model = Intervention::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')->label('Numéro'),
            ExportColumn::make('introduced_on')
                ->label('Date')
                ->formatStateUsing(fn (?CarbonInterface $state): string => $state?->format('d/m/Y') ?? ''),
            ExportColumn::make('title')->label('Intitulé'),
            ExportColumn::make('assignment')->label('Affectation'),
            ExportColumn::make('domain.name')->label('Type'),
            ExportColumn::make('building.name')->label('Bâtiment'),
            ExportColumn::make('description')->label('Description'),
            ExportColumn::make('status.name')->label('État'),
            ExportColumn::make('priority.name')->label('Priorité'),
            ExportColumn::make('workflow_state')
                ->label('Validation')
                ->formatStateUsing(fn (?WorkflowState $state): string => $state?->getLabel() ?? ''),
            ExportColumn::make('execution_on')
                ->label('À réaliser le')
                ->formatStateUsing(fn (?CarbonInterface $state): string => $state?->format('d/m/Y') ?? ''),
            ExportColumn::make('labour_cost')->label("Coût main d'œuvre"),
            ExportColumn::make('material_cost')->label('Coût matériel'),
            ExportColumn::make('creator.name')->label('Encodé par'),
        ];
    }

    /**
     * @param  Builder<Intervention>  $query
     * @return Builder<Intervention>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['domain', 'building', 'status', 'priority', 'creator']);
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = sprintf("L'export de %d intervention(s) est terminé.", $export->successful_rows);

        if (($failedRowsCount = $export->getFailedRowsCount()) > 0) {
            $body .= sprintf(' %d ligne(s) en échec.', $failedRowsCount);
        }

        return $body;
    }
}
