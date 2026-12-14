<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Resources\PlanningEntries\Actions\PlanningFeedbackAction;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

final class ViewPlanningEntry extends ViewRecord
{
    protected static string $resource = PlanningEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PlanningFeedbackAction::make(),
            EditAction::make(),
        ];
    }
}
