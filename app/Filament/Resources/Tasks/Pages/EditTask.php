<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Resources\Tasks\TaskResource;
use App\Services\Tasks\TaskLocationService;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

final class EditTask extends EditRecord
{
    use SendsTaskWarnings;

    protected static string $resource = TaskResource::class;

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
            app(TaskLocationService::class)->remember(
                $this->getRecord()->getAttribute('location'),
                $this->getRecord()->getPrevious()['location'] ?? null,
            );
        }

        $this->sendTaskWarnings();
    }
}
