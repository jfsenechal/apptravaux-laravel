<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Concerns\HasAddFormAction;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Services\Planning\PlanningLocationService;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Livewire\Attributes\Url;

final class CreatePlanningEntry extends CreateRecord
{
    use HasAddFormAction;
    use SendsPlanningWarnings;

    /**
     * Day (Y-m-d) preselected by the planning calendar.
     */
    #[Url]
    public ?string $date = null;

    protected static ?string $title = 'Ajouter une tâche planifiée';

    protected static string $resource = PlanningEntryResource::class;

    public function preselectedDate(): ?string
    {
        return $this->date !== null && CarbonImmutable::hasFormat($this->date, 'Y-m-d') ? $this->date : null;
    }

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
        app(PlanningLocationService::class)->remember($this->getRecord()->getAttribute('location'));

        $this->sendPlanningWarnings();
    }
}
