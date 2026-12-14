<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Schemas;

use App\Models\PlanningEntry;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

final class PlanningEntryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('team.name')->label('Équipe'),
                TextEntry::make('category.name')->label('Catégorie')->placeholder('—'),
                TextEntry::make('date')
                    ->label('Date')
                    ->date('d/m/Y'),
                TextEntry::make('period')->label('Période'),
                TextEntry::make('duration_minutes')
                    ->label('Durée (retour des ouvriers)')
                    ->formatStateUsing(fn (int $state): string => PlanningEntry::formatMinutes($state))
                    ->placeholder('En attente')
                    ->visible(fn (PlanningEntry $record): bool => $record->is_eligible),
                TextEntry::make('village.name')->label('Village'),
                TextEntry::make('building.name')->label('Bâtiment')->placeholder('—'),
                TextEntry::make('location_detail')->label('Lieu'),
                IconEntry::make('is_eligible')->label('Éligible')->boolean(),
                TextEntry::make('employees')
                    ->label('Ouvriers')
                    ->state(fn (PlanningEntry $record): string => $record->employees->pluck('full_name')->implode(', ')),
                TextEntry::make('description')
                    ->label('Description')
                    ->prose()
                    ->columnSpanFull(),
                TextEntry::make('creator.name')->label('Encodé par'),
                TextEntry::make('created_at')->label('Créée le')->dateTime('d/m/Y H:i'),
            ]);
    }
}
