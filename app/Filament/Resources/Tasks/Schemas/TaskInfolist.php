<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Schemas;

use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\Intervention;
use App\Models\Task;
use App\Models\User;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;

/**
 * The description is shown as the page subheading (see ViewTask).
 */
final class TaskInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make()
                    ->columnSpan(2)
                    ->schema([
                        Section::make('Lieux')
                            ->schema([
                                TextEntry::make('location')
                                    ->hiddenLabel()
                                    ->separator(Task::LOCATION_SEPARATOR)
                                    ->badge()
                                    ->color('gray')
                                    ->placeholder('—'),
                            ]),
                        Section::make('Interventions')
                            ->visible(fn (): bool => auth()->user()?->can('viewAny', Intervention::class) ?? false)
                            ->schema([
                                TextEntry::make('interventions')
                                    ->hiddenLabel()
                                    ->state(self::visibleInterventions(...))
                                    ->formatStateUsing(fn (Intervention $state): string => $state->label())
                                    ->url(fn (Intervention $state): string => InterventionResource::getUrl('view', ['record' => $state]))
                                    ->listWithLineBreaks()
                                    ->placeholder('—'),
                            ]),
                        Section::make('Équipe et ouvriers')
                            ->schema([
                                TextEntry::make('team.name')
                                    ->label('Équipe')
                                    ->badge()
                                    ->color('gray')
                                    ->placeholder('—'),
                                TextEntry::make('employees.full_name')
                                    ->label('Ouvriers')
                                    ->badge()
                                    ->placeholder('—'),
                            ]),
                    ]),
                Section::make('Planification')
                    ->columnSpan(1)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('period')
                            ->label('Période')
                            ->badge()
                            ->color('gray'),
                        IconEntry::make('is_eligible')
                            ->label('Éligible')
                            ->boolean(),
                        TextEntry::make('duration_minutes')
                            ->label('Durée (retour des ouvriers)')
                            ->formatStateUsing(fn (int $state): string => Task::formatMinutes($state))
                            ->placeholder('En attente')
                            ->visible(fn (Task $record): bool => $record->is_eligible),
                        TextEntry::make('feedbackEmployee.full_name')
                            ->label('Retour envoyé par')
                            ->visible(fn (Task $record): bool => $record->feedback_employee_id !== null),
                        TextEntry::make('feedback_comment')
                            ->label('Commentaire (retour des ouvriers)')
                            ->columnSpanFull()
                            ->visible(fn (Task $record): bool => filled($record->feedback_comment)),
                        TextEntry::make('creator.name')
                            ->label('Encodé par'),
                        TextEntry::make('created_at')
                            ->label('Créée le')
                            ->dateTime('d/m/Y H:i'),
                    ]),
            ]);
    }

    /**
     * @return Collection<int, Intervention>
     */
    private static function visibleInterventions(Task $record): Collection
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $record->interventions()->visibleTo($user)->orderBy('interventions.id')->get();
    }
}
