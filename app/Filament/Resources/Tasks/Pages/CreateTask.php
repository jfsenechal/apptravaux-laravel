<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Concerns\HasAddFormAction;
use App\Filament\Resources\Tasks\TaskResource;
use App\Services\Tasks\TaskLocationService;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Livewire\Attributes\Url;

final class CreateTask extends CreateRecord
{
    use HasAddFormAction;
    use SendsTaskWarnings;

    /**
     * Day (Y-m-d) preselected by the task calendar.
     */
    #[Url]
    public ?string $date = null;

    protected static ?string $title = 'Ajouter une tâche';

    protected static string $resource = TaskResource::class;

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
        app(TaskLocationService::class)->remember($this->getRecord()->getAttribute('location'));

        $this->sendTaskWarnings();
    }
}
