<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Schemas;

use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\Team;
use App\Rules\SpecificLocation;
use App\Services\Planning\PlanningConflictService;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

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
                        Select::make('team_id')
                            ->label('Équipe')
                            ->relationship('team', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (mixed $state, Set $set, string $operation): void {
                                if ($operation === 'create' && filled($state)) {
                                    // ToggleButtons::boolean() keeps its state as 1/0.
                                    $set('is_eligible', (int) (bool) Team::query()->find($state)?->default_eligible);
                                }
                            }),
                        ToggleButtons::make('is_eligible')
                            ->label('Éligible (travail en équipe)')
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
                            ->required()
                            ->searchable()
                            ->preload(),
                        Select::make('building_id')
                            ->label('Bâtiment')
                            ->relationship('building', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                            ->searchable()
                            ->preload(),
                        TextInput::make('location_detail')
                            ->label('Rue / lieu précis')
                            ->required()
                            ->maxLength(255)
                            ->rules([new SpecificLocation])
                            ->dehydrateStateUsing(fn (?string $state): string => SpecificLocation::normalize($state))
                            ->columnSpanFull(),
                    ]),
                Section::make('Horaire et dates')
                    ->columns(2)
                    ->schema([
                        TimePicker::make('starts_at')
                            ->label('Début')
                            ->seconds(false)
                            ->required(),
                        TimePicker::make('ends_at')
                            ->label('Fin')
                            ->seconds(false)
                            ->required()
                            ->after('starts_at')
                            ->rules([self::overlapRule(...)]),
                        Repeater::make('dates')
                            ->label('Dates')
                            ->relationship('dates')
                            ->schema([
                                DatePicker::make('date')
                                    ->label('Date')
                                    ->required()
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->distinct(),
                            ])
                            ->minItems(1)
                            ->defaultItems(1)
                            ->grid(4)
                            ->addActionLabel('Ajouter une date')
                            ->reorderable(false)
                            ->columnSpanFull(),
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
        $teamEmployeeIds = Team::query()->find($teamId)?->employees()->pluck('employees.id') ?? collect();

        return collect((array) $current)
            ->map(fn (mixed $id): int => (int) $id)
            ->merge($teamEmployeeIds)
            ->unique()
            ->values()
            ->all();
    }

    private static function overlapRule(Get $get, ?PlanningEntry $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            $dates = collect($get('dates') ?? [])->pluck('date')->filter()->all();

            $conflicts = app(PlanningConflictService::class)->find(
                $dates,
                (array) ($get('employees') ?? []),
                (string) $get('starts_at'),
                (string) $value,
                $record?->getKey(),
            );

            if ($conflicts->isEmpty()) {
                return;
            }

            $fail('Chevauchement : '.$conflicts->take(5)->map(fn (array $conflict): string => sprintf(
                '%s le %s avec la tâche n°%d (%s)',
                $conflict['employee']->full_name,
                CarbonImmutable::parse($conflict['date'])->format('d/m/Y'),
                $conflict['entry']->id,
                $conflict['entry']->time_range,
            ))->implode(' ; '));
        };
    }
}
