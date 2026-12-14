<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Schemas;

use App\Models\PlanningEntry;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;

/**
 * The description is shown as the page subheading (see ViewPlanningEntry).
 */
final class PlanningEntryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make()
                    ->columnSpan(2)
                    ->schema([
                        Section::make('Lieu')
                            ->columns(2)
                            ->schema([
                                TextEntry::make('village.name')->label('Village'),
                                TextEntry::make('building.name')->label('Bâtiment')->placeholder('—'),
                                TextEntry::make('location_detail')
                                    ->label('Rue / lieu précis')
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Équipe et ouvriers')
                            ->schema([
                                TextEntry::make('team.name')
                                    ->label('Équipe')
                                    ->badge()
                                    ->color('gray'),
                                TextEntry::make('employees.full_name')
                                    ->label('Ouvriers')
                                    ->badge()
                                    ->placeholder('—'),
                            ]),
                    ]),
                Section::make('Planification')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('period')->label('Période')->badge()->color('gray'),
                        TextEntry::make('category.name')->label('Catégorie')->placeholder('—'),
                        IconEntry::make('is_eligible')->label('Éligible')->boolean(),
                        TextEntry::make('duration_minutes')
                            ->label('Durée (retour des ouvriers)')
                            ->formatStateUsing(fn (int $state): string => PlanningEntry::formatMinutes($state))
                            ->placeholder('En attente')
                            ->visible(fn (PlanningEntry $record): bool => $record->is_eligible),
                        TextEntry::make('creator.name')->label('Encodé par'),
                        TextEntry::make('created_at')->label('Créée le')->dateTime('d/m/Y H:i'),
                    ]),
            ]);
    }
}
