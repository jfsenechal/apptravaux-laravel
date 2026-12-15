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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

final class ExportPlanningPdfAction
{
    public static function make(): Action
    {
        return Action::make('exportPdf')
            ->label('PDF')
            ->icon(Heroicon::DocumentArrowDown)
            ->color('gray')
            ->authorize('viewAny', PlanningEntry::class)
            ->modalHeading('Exporter le planning en PDF')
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
                    ->options(['day' => 'Jour', 'month' => 'Mois'])
                    ->default('month')
                    ->inline()
                    ->required()
                    ->live(),
                DatePicker::make('date')
                    ->label('Jour')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(now())
                    ->required(fn (Get $get): bool => $get('mode') === 'day')
                    ->visible(fn (Get $get): bool => $get('mode') === 'day'),
                DatePicker::make('month')
                    ->label('Mois')
                    ->native(false)
                    ->displayFormat('m/Y')
                    ->default(now()->startOfMonth())
                    ->required(fn (Get $get): bool => $get('mode') === 'month')
                    ->visible(fn (Get $get): bool => $get('mode') === 'month'),
            ])
            ->action(function (array $data, Component $livewire): void {
                $livewire->redirect(route('exports.planning.pdf', array_filter([
                    'category_id' => $data['category_id'],
                    'team_id' => $data['team_id'],
                    'mode' => $data['mode'],
                    'date' => $data['mode'] === 'day' ? CarbonImmutable::parse($data['date'])->format('Y-m-d') : null,
                    'month' => $data['mode'] === 'month' ? CarbonImmutable::parse($data['month'])->format('Y-m') : null,
                ])));
            });
    }
}
