<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Pages;

use App\Filament\Concerns\HasAddFormAction;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Resources\Pages\CreateRecord;

final class CreateIntervention extends CreateRecord
{
    use HasAddFormAction;

    protected static string $resource = InterventionResource::class;

    protected static ?string $title = 'Ajouter une intervention';

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = $this->currentUser();

        $data['user_id'] = $user->id;
        $data['workflow_state'] = app(InterventionWorkflowService::class)->initialStateFor($user);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return InterventionResource::getUrl('view', ['record' => $this->record]);
    }

    protected function afterCreate(): void
    {
        /** @var Intervention $intervention */
        $intervention = $this->record;

        app(InterventionWorkflowService::class)->afterCreated($intervention, $this->currentUser());
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
