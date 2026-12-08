<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use Filament\Resources\Pages\CreateRecord;

final class CreatePlanningEntry extends CreateRecord
{
    use SendsPlanningWarnings;

    protected static string $resource = PlanningEntryResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->sendPlanningWarnings();
    }
}
