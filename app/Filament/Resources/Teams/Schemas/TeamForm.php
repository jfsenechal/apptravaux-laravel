<?php

declare(strict_types=1);

namespace App\Filament\Resources\Teams\Schemas;

use App\Models\Employee;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

final class TeamForm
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
                Toggle::make('default_eligible')
                    ->label('Éligible par défaut')
                    ->helperText('Valeur proposée pour les nouvelles tâches de cette équipe'),
                Select::make('employees')
                    ->label('Ouvriers')
                    ->helperText('Ajoutez ou retirez les ouvriers de l’équipe.')
                    ->relationship('employees', 'last_name', fn (Builder $query): Builder => $query->orderBy('last_name')->orderBy('first_name'))
                    ->getOptionLabelFromRecordUsing(fn (Employee $record): string => $record->full_name)
                    ->multiple()
                    ->searchable(['last_name', 'first_name'])
                    ->preload(),
            ]);
    }
}
