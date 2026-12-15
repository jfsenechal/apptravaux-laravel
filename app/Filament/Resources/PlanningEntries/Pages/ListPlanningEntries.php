<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Resources\PlanningEntries\Actions\ExportPlanningPdfAction;
use App\Filament\Resources\PlanningEntries\Actions\ExportPlanningXlsxAction;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListPlanningEntries extends ListRecords
{
    protected static string $resource = PlanningEntryResource::class;

    protected static ?string $title = 'Planning des interventions';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            ExportPlanningPdfAction::make(),
            ExportPlanningXlsxAction::make(),
        ];
    }
}
