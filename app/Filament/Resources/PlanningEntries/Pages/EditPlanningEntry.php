<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Services\Planning\PlanningLocationService;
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
        // Only the added locations: those imported from the legacy application are not worth suggesting.
        if ($this->getRecord()->wasChanged('location')) {
            app(PlanningLocationService::class)->remember(
                $this->getRecord()->getAttribute('location'),
                $this->getRecord()->getPrevious()['location'] ?? null,
            );
        }

        $this->sendPlanningWarnings();
    }
}
