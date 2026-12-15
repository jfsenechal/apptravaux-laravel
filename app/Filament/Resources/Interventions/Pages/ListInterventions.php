<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Pages;

use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\Intervention;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

final class ListInterventions extends ListRecords
{
    protected static string $resource = InterventionResource::class;

    protected static ?string $title = 'Liste des interventions';

    public function getTabs(): array
    {
        /** @var User $user */
        $user = auth()->user();

        $awaitingCount = Intervention::query()->visibleTo($user)->awaitingValidationBy($user)->count();

        return [
            'actives' => Tab::make('En cours')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->scopes('active')),
            'a_valider' => Tab::make('À valider')
                ->visible($user->hasAnyRole(Role::Admin, Role::Auteur))
                ->badge($awaitingCount > 0 ? $awaitingCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->scopes(['awaitingValidationBy' => [$user]])),
            'reportees' => Tab::make('Reportées')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->scopes('postponed')),
            'prive' => Tab::make('Affectées à un privé')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('is_assigned_to_private', true)
                    ->where('is_archived', false)),
            'archives' => Tab::make('Archives')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_archived', true)),
            'refusees' => Tab::make('Refusées')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('workflow_state', WorkflowState::Refused->value)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
