<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskCategories\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

final class TaskCategoryForm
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
            ]);
    }
}
