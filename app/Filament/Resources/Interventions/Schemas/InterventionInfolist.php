<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Schemas;

use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Intervention;
use App\Models\Task;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

final class InterventionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Demande')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('description')
                            ->formatStateUsing(self::withLineBreaks(...))
                            ->label('Description')
                            ->hiddenLabel()
                            ->prose()
                            ->columnSpanFull(),
                        TextEntry::make('assignment')
                            ->formatStateUsing(self::withLineBreaks(...))
                            ->label('Affectation')
                            ->placeholder('—')
                            ->columnSpanFull(),
                        TextEntry::make('solution')
                            ->formatStateUsing(self::withLineBreaks(...))
                            ->label('Solution')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make('Statut')
                    ->columnSpan(1)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('id')
                            ->label('Numéro'),
                        TextEntry::make('workflow_state')
                            ->label('Validation')
                            ->badge(),
                        TextEntry::make('status.name')
                            ->label('État')
                            ->badge(),
                        TextEntry::make('priority.name')
                            ->label('Priorité')
                            ->badge(),
                        TextEntry::make('introduced_on')
                            ->label('Introduite le')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('submitted_on')
                            ->label('Soumis le')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('solved_on')
                            ->label('Solution le')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('validated_on')
                            ->label('Validée le')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('creator.name')
                            ->label('Encodé par'),
                        TextEntry::make('created_at')
                            ->label('Créée le')
                            ->dateTime('d/m/Y H:i'),
                    ]),
                Section::make('Détails')
                    ->columnSpanFull()
                    ->columns(['default' => 2, 'lg' => 4])
                    ->schema([
                        TextEntry::make('category.name')
                            ->label('Catégorie')
                            ->placeholder('—'),
                        TextEntry::make('building.name')
                            ->label('Bâtiment')
                            ->placeholder('—'),
                        TextEntry::make('domain.name')
                            ->label('Type')
                            ->placeholder('—'),
                        TextEntry::make('service.name')
                            ->label('Service')
                            ->placeholder('—'),
                        TextEntry::make('reminder_on')
                            ->label('Rappel le')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('execution_on')
                            ->label('À réaliser à partir du')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        IconEntry::make('is_transmitted')
                            ->label('Transmis')
                            ->boolean(),
                        IconEntry::make('is_assigned_to_private')
                            ->label('Affecté à un privé')
                            ->boolean(),
                        IconEntry::make('needs_visit')
                            ->label('Visite nécessaire')
                            ->boolean(),
                        IconEntry::make('is_archived')
                            ->label('Archivée')
                            ->boolean(),
                        TextEntry::make('labour_cost')
                            ->label("Coût main d'œuvre")
                            ->money('EUR')
                            ->placeholder('—'),
                        TextEntry::make('material_cost')
                            ->label('Coût matériel')
                            ->money('EUR')
                            ->placeholder('—'),
                    ]),
                Section::make('Tâches')
                    ->key('tasks')
                    ->columnSpanFull()
                    ->visible(fn (Intervention $record): bool => (auth()->user()?->can('viewAny', Task::class) ?? false) && $record->tasks->isNotEmpty())
                    ->schema([
                        TextEntry::make('tasks')
                            ->hiddenLabel()
                            ->state(fn (Intervention $record): Collection => $record->tasks->sortByDesc('date')->values())
                            ->formatStateUsing(fn (Task $state): string => $state->label())
                            ->url(fn (Task $state): string => TaskResource::getUrl('view', ['record' => $state]))
                            ->listWithLineBreaks(),
                    ]),
                Section::make('Documents')
                    ->key('documents')
                    ->columnSpanFull()
                    ->hidden(fn (Intervention $record): bool => $record->documents->isEmpty())
                    ->schema([
                        ViewEntry::make('documents')
                            ->hiddenLabel()
                            ->view('filament.infolists.intervention-documents')
                            ->state(fn (Intervention $record): Collection => $record->documents
                                ->sortByDesc('created_at')
                                ->values()),
                    ]),
            ]);
    }

    /**
     * Keeps the line breaks typed in a textarea. The text is escaped first, so no HTML gets through.
     */
    private static function withLineBreaks(string $state): HtmlString
    {
        return new HtmlString(nl2br(e($state)));
    }
}
