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
                TextEntry::make('time_range')
                    ->label('Horaire')
                    ->state(fn (PlanningEntry $record): string => $record->time_range),
                TextEntry::make('dates.date')
                    ->label('Dates')
                    ->date('d/m/Y')
                    ->listWithLineBreaks(),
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
