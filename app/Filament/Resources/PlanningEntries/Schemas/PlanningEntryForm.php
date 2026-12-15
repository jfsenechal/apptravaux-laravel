<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Schemas;

use App\Enums\DayPeriod;
use App\Filament\Pages\PlanningEligibility;
use App\Filament\Resources\PlanningEntries\Pages\CreatePlanningEntry;
use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\Team;
use App\Rules\SpecificLocation;
use App\Services\Planning\PlanningConflictService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Component;

final class PlanningEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Tâche')
                    ->columns(2)
                    ->schema([
                        Select::make('planning_category_id')
                            ->label('Catégorie')
                            ->relationship('category', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->required()
                            ->preload(),
                        ToggleButtons::make('is_eligible')
                            ->label('Éligible')
                            ->helperText('Retour des ouvriers nécessaires')
                            ->hintAction(
                                Action::make('eligibilityRules')
                                    ->label('Quand est-ce éligible ?')
                                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                                    ->url(fn (): string => PlanningEligibility::getUrl(), shouldOpenInNewTab: true),
                            )
                            ->boolean('Oui', 'Non')
                            ->inline()
                            ->required(),
                        Textarea::make('description')
                            ->label('Description (une seule mission)')
                            ->helperText('Une entrée = une seule mission. Scindez les tâches mixtes.')
                            ->required()
                            ->minLength(5)
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Lieu')
                    ->columns(2)
                    ->schema([
                        Select::make('village_id')
                            ->label('Village')
                            ->relationship('village', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->searchable()
                            ->preload(),
                        Select::make('building_id')
                            ->label('Bâtiment')
                            ->relationship('building', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->searchable()
                            ->preload(),
                        TextInput::make('location_detail')
                            ->label('Rue / lieu précis')
                            ->maxLength(255)
                            ->rules([new SpecificLocation])
                            ->dehydrateStateUsing(fn (?string $state): string => SpecificLocation::normalize($state))
                            ->columnSpanFull(),
                    ]),
                Section::make('Date et ouvriers')
                    ->description('L’horaire précis sera indiqué par le retour des ouvriers.')
                    ->columns(2)
                    ->schema([
                        DatePicker::make('date')
                            ->label('Date')
                            ->default(fn (Component $livewire): ?string => $livewire instanceof CreatePlanningEntry ? $livewire->preselectedDate() : null)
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
                        Select::make('team_id')
                            ->label('Équipe')
                            ->relationship('team', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->helperText('Facultatif : choisir une équipe ajoute ses ouvriers, que vous pouvez ensuite modifier.')
                            ->live()
                            ->afterStateUpdated(function (mixed $state, mixed $old, Get $get, Set $set, string $operation): void {
                                if ($operation === 'create' && filled($state)) {
                                    // ToggleButtons::boolean() keeps its state as 1/0.
                                    $set('is_eligible', (int) (bool) Team::query()->find($state)?->default_eligible);
                                    $set('employees', self::switchTeamEmployees($get('employees'), $old, $state));
                                }
                            }),
                        Select::make('employees')
                            ->label('Ouvriers')
                            ->relationship('employees', 'last_name', fn (Builder $query): Builder => $query->orderBy('last_name'))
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
                                    ->action(fn (Get $get, Set $set): mixed => $set('employees', self::mergeTeamEmployees($get('employees'), $get('team_id')))),
                            ),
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

    private static function overlapRule(Get $get, ?PlanningEntry $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            $conflicts = app(PlanningConflictService::class)->find(
                $get('date'),
                (array) ($get('employees') ?? []),
                $value instanceof DayPeriod ? $value : (string) $value,
                $record?->getKey(),
            );

            if ($conflicts->isEmpty()) {
                return;
            }

            $fail('Chevauchement : '.$conflicts->take(5)->map(fn (array $conflict): string => sprintf(
                '%s avec la tâche n°%d (%s)',
                $conflict['employee']->full_name,
                $conflict['entry']->id,
                $conflict['entry']->period->getLabel(),
            ))->implode(' ; '));
        };
    }
}
