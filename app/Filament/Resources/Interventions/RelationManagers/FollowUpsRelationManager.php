<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\RelationManagers;

use App\Filament\Resources\Interventions\Actions\AddFollowUpAction;
use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

final class FollowUpsRelationManager extends RelationManager
{
    protected static string $relationship = 'followUps';

    protected static ?string $title = 'Suivis';

    protected static ?string $modelLabel = 'suivi';

    /**
     * Reloads the table when the header shortcut of the page adds a follow-up.
     */
    #[On(ViewIntervention::RELATIONS_UPDATED)]
    public function refreshFollowUps(): void {}

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                AddFollowUpAction::contentField(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('content')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('author.name')
                    ->label('Auteur'),
                TextColumn::make('content')
                    ->label('Suivi')
                    ->wrap()
                    ->searchable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Ajouter un suivi')
                    ->authorize(fn (): bool => $this->currentUser()->can('create', [FollowUp::class, $this->getOwnerRecord()]))
                    ->using(function (array $data): Model {
                        /** @var Intervention $intervention */
                        $intervention = $this->getOwnerRecord();

                        return app(InterventionWorkflowService::class)
                            ->addFollowUp($intervention, $this->currentUser(), (string) $data['content']);
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
