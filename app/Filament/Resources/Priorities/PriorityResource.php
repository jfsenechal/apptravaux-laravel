<?php

declare(strict_types=1);

namespace App\Filament\Resources\Priorities;

use App\Filament\Resources\Priorities\Pages\ManagePriorities;
use App\Filament\Resources\Priorities\Schemas\PriorityForm;
use App\Filament\Resources\Priorities\Tables\PrioritiesTable;
use App\Models\Priority;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

final class PriorityResource extends Resource
{
    protected static ?string $model = Priority::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string|UnitEnum|null $navigationGroup = 'Paramètres';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'priorité';

    protected static ?string $pluralModelLabel = 'priorités';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return PriorityForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PrioritiesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePriorities::route('/'),
        ];
    }
}
