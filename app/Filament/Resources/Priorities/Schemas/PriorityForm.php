<?php

declare(strict_types=1);

namespace App\Filament\Resources\Priorities\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

final class PriorityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->label('Nom')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('level')
                    ->label('Niveau (plus haut = plus urgent)')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(9)
                    ->required(),
            ]);
    }
}
