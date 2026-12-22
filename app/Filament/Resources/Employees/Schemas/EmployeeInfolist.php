<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employees\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Absences are listed below by the AbsencesRelationManager.
 */
final class EmployeeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextEntry::make('last_name')
                            ->label('Nom'),
                        TextEntry::make('first_name')
                            ->label('Prénom'),
                        TextEntry::make('teams.name')
                            ->label('Équipes')
                            ->badge()
                            ->color('gray')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
