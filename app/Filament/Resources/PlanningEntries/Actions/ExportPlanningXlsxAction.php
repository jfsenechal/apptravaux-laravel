<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Actions;

use App\Models\PlanningCategory;
use App\Models\PlanningEntry;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

final class ExportPlanningXlsxAction
{
    public static function make(): Action
    {
        return Action::make('exportXlsx')
            ->label('Excel')
            ->icon(Heroicon::TableCells)
            ->color('gray')
            ->authorize('viewAny', PlanningEntry::class)
            ->modalHeading('Exporter le planning en Excel')
            ->modalSubmitActionLabel('Exporter')
            ->schema([
                Select::make('category_id')
                    ->label('Catégorie')
                    ->options(fn (): array => PlanningCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->required(),
                Select::make('team_id')
                    ->label('Équipe')
                    ->placeholder('Toutes')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all()),
                Radio::make('mode')
                    ->label('Période')
                    ->options(['month' => 'Mois', 'year' => 'Année'])
                    ->default('month')
                    ->inline()
                    ->required()
                    ->live(),
                DatePicker::make('month')
                    ->label('Mois')
                    ->native(false)
                    ->displayFormat('m/Y')
                    ->default(now()->startOfMonth())
                    ->required(fn (Get $get): bool => $get('mode') === 'month')
                    ->visible(fn (Get $get): bool => $get('mode') === 'month'),
                TextInput::make('year')
                    ->label('Année')
                    ->integer()
                    ->minValue(2000)
                    ->maxValue(2100)
                    ->default(now()->year)
                    ->required(fn (Get $get): bool => $get('mode') === 'year')
                    ->visible(fn (Get $get): bool => $get('mode') === 'year'),
            ])
            ->action(function (array $data, Component $livewire): void {
                $livewire->redirect(route('exports.planning.xlsx', array_filter([
                    'category_id' => $data['category_id'],
                    'team_id' => $data['team_id'],
                    'mode' => $data['mode'],
                    'month' => $data['mode'] === 'month' ? CarbonImmutable::parse($data['month'])->format('Y-m') : null,
                    'year' => $data['mode'] === 'year' ? (int) $data['year'] : null,
                ])));
            });
    }
}
