<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

final class EditPlanningEntry extends EditRecord
{
    use SendsPlanningWarnings;

    protected static string $resource = PlanningEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()
                ->icon(Heroicon::Eye),
        ];
    }

    protected function afterSave(): void
    {
        $this->sendPlanningWarnings();
    }
}
