<?php

declare(strict_types=1);

namespace App\Filament\Resources\Teams\Schemas;

use App\Models\Employee;
use App\Models\Team;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

final class TeamInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('name')
                    ->label('Nom'),
                IconEntry::make('default_eligible')
                    ->label('Éligible par défaut')
                    ->boolean(),
                TextEntry::make('members')
                    ->label('Ouvriers')
                    ->state(fn (Team $record): array => $record->employees()
                        ->orderBy('last_name')
                        ->orderBy('first_name')
                        ->get()
                        ->map(fn (Employee $employee): string => $employee->full_name)
                        ->all())
                    ->badge()
                    ->placeholder('—')
                    ->columnSpanFull(),
            ]);
    }
}
