<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskCategories;

use App\Filament\Resources\TaskCategories\Pages\ManageTaskCategories;
use App\Filament\Resources\TaskCategories\Schemas\TaskCategoryForm;
use App\Filament\Resources\TaskCategories\Tables\TaskCategoriesTable;
use App\Models\TaskCategory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

final class TaskCategoryResource extends Resource
{
    protected static ?string $model = TaskCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Catégories';

    protected static ?string $modelLabel = 'catégorie de tâche';

    protected static ?string $pluralModelLabel = 'Catégories de tâches';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function form(Schema $schema): Schema
    {
        return TaskCategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TaskCategoriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTaskCategories::route('/'),
        ];
    }
}
