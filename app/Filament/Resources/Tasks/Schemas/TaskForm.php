<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Schemas;

use App\Enums\DayPeriod;
use App\Filament\Resources\Tasks\Pages\CreateTask;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\Tasks\TaskConflictService;
use App\Services\Tasks\TaskLocationService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Component;

final class TaskForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Tâche')
                    ->columns(3)
                    ->schema([
                        DatePicker::make('date')
                            ->label('Date')
                            ->default(
                                fn (Component $livewire
                                ): ?string => $livewire instanceof CreateTask ? $livewire->preselectedDate() : null
                            )
                            ->required()
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        ToggleButtons::make('period')
                            ->label('Période')
                            ->options(DayPeriod::class)
                            ->default(DayPeriod::FullDay)
                            ->inline()
                            ->required()
                            ->rules([self::overlapRule(...)]),
                        ToggleButtons::make('is_eligible')
                            ->label('Éligible')
                            ->helperText('Retour des ouvriers nécessaires')
                            ->boolean('Oui', 'Non')
                            ->inline()
                            ->required(),
                        Textarea::make('description')
                            ->label('Description')
                            ->helperText('Si éligible, une entrée = une seule mission. Pour le retour.')
                            ->required()
                            ->minLength(5)
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Lieux')
                    ->description('Le lieux doit être renseigné précisément pour les tâches éligibles.')
                    ->schema([
                        Select::make('location')
                            ->label('Lieux')
                            ->hiddenLabel()
                            ->multiple()
                            ->searchable()
                            ->placeholder('Village, bâtiment, rue ou autre lieu')
                            ->searchPrompt('Tapez une partie du nom du lieu')
                            ->helperText(
                                'Un ou plusieurs lieux. Si un lieu n’est pas proposé, tapez-le puis choisissez-le en bas de la liste : il sera ajouté à la liste des lieux.'
                            )
                            ->getSearchResultsUsing(
                                fn (string $search): array => self::locationOptions(
                                    app(TaskLocationService::class)->search($search)
                                )
                            )
                            ->getOptionLabelsUsing(fn (array $values): array => self::locationOptions($values))
                            ->nestedRecursiveRule('max:255')
                            ->formatStateUsing(
                                // The multiple select empties the stored text before it gets here.
                                fn (?Task $record): array => app(TaskLocationService::class)
                                    ->split($record?->location)
                                    ->all()
                            )
                            ->dehydrateStateUsing(
                                fn (?array $state): ?string => app(TaskLocationService::class)->canonicalize(
                                    $state ?? []
                                )
                            ),
                    ]),
                Section::make('Ouvriers')
                    ->columns(2)
                    ->schema([
                        Select::make('team_id')
                            ->label('Équipe')
                            ->relationship('team', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->helperText(
                                'Facultatif : choisir une équipe ajoute ses ouvriers, que vous pouvez ensuite modifier.'
                            )
                            ->live()
                            ->afterStateUpdated(
                                function (mixed $state, mixed $old, Get $get, Set $set, string $operation): void {
                                    if ($operation === 'create' && filled($state)) {
                                        // ToggleButtons::boolean() keeps its state as 1/0.
                                        $set('is_eligible', (int) (bool) Team::query()->find($state)?->default_eligible);
                                        $set('employees', self::switchTeamEmployees($get('employees'), $old, $state));
                                    }
                                }
                            ),
                        Select::make('employees')
                            ->label('Ouvriers')
                            ->relationship(
                                'employees',
                                'last_name',
                                fn (Builder $query): Builder => $query->orderBy('last_name')
                            )
                            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => $record->full_name)
                            ->multiple()
                            ->searchable(['last_name', 'first_name'])
                            ->preload()
                            ->required()
                            ->columnSpanFull()
                            ->suffixAction(
                                Action::make('addTeam')
                                    ->label("Toute l'équipe")
                                    ->tooltip("Ajouter tous les ouvriers de l'équipe")
                                    ->icon(Heroicon::UserGroup)
                                    ->visible(fn (Get $get): bool => filled($get('team_id')))
                                    ->action(
                                        fn (Get $get, Set $set): mixed => $set(
                                            'employees',
                                            self::mergeTeamEmployees($get('employees'), $get('team_id'))
                                        )
                                    ),
                            ),
                    ]),
                Section::make('Interventions')
                    ->description('Facultatif : les interventions auxquelles répond cette tâche.')
                    ->visible(fn (): bool => auth()->user()?->can('viewAny', Intervention::class) ?? false)
                    ->schema([
                        Select::make('interventions')
                            ->label('Interventions')
                            ->hiddenLabel()
                            ->relationship('interventions', 'title', self::selectableInterventions(...))
                            ->getOptionLabelFromRecordUsing(fn (Intervention $record): string => $record->label())
                            ->multiple()
                            ->searchable(['interventions.id', 'title'])
                            ->placeholder('Rechercher par numéro ou intitulé'),
                    ]),
            ]);
    }

    /**
     * @return list<int>
     */
    public static function mergeTeamEmployees(mixed $current, mixed $teamId): array
    {
        return collect((array) $current)
            ->map(fn (mixed $id): int => (int) $id)
            ->merge(self::teamEmployeeIds($teamId))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * A location is its own value and label.
     *
     * @param  array<array-key, string>  $locations
     * @return array<string, string>
     */
    private static function locationOptions(array $locations): array
    {
        return array_combine($locations, $locations);
    }

    /**
     * Replaces the previous team's workers by the new team's, keeping those added by hand.
     *
     * @return list<int>
     */
    private static function switchTeamEmployees(mixed $current, mixed $previousTeamId, mixed $teamId): array
    {
        $addedByHand = collect((array) $current)
            ->map(fn (mixed $id): int => (int) $id)
            ->diff(self::teamEmployeeIds($previousTeamId))
            ->all();

        return self::mergeTeamEmployees($addedByHand, $teamId);
    }

    /**
     * @return Collection<int, int>
     */
    private static function teamEmployeeIds(mixed $teamId): Collection
    {
        return Team::query()->find($teamId)?->employees()->pluck('employees.id') ?? collect();
    }

    /**
     * Only a search skips the archived interventions, so those already attached stay selected.
     * Attached interventions the user may not see are left out, and Filament keeps them on save.
     *
     * @param  Builder<Intervention>  $query
     * @return Builder<Intervention>
     */
    private static function selectableInterventions(Builder $query, ?string $search): Builder
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $query
            ->scopes(['visibleTo' => [$user]])
            ->when($search !== null, fn (Builder $query): Builder => $query->where('is_archived', false))
            ->orderByDesc('interventions.id');
    }

    private static function overlapRule(Get $get, ?Task $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            $conflicts = app(TaskConflictService::class)->find(
                $get('date'),
                (array) ($get('employees') ?? []),
                $value instanceof DayPeriod ? $value : (string) $value,
                $record?->getKey(),
            );

            if ($conflicts->isEmpty()) {
                return;
            }

            $fail(app(TaskConflictService::class)->describe($conflicts));
        };
    }
}
