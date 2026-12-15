<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningCategories;

use App\Filament\Resources\PlanningCategories\Pages\ManagePlanningCategories;
use App\Filament\Resources\PlanningCategories\Schemas\PlanningCategoryForm;
use App\Filament\Resources\PlanningCategories\Tables\PlanningCategoriesTable;
use App\Models\PlanningCategory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

final class PlanningCategoryResource extends Resource
{
    protected static ?string $model = PlanningCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Catégories';

    protected static ?string $modelLabel = 'catégorie de planning';

    protected static ?string $pluralModelLabel = 'Catégories de planning';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function form(Schema $schema): Schema
    {
        return PlanningCategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PlanningCategoriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePlanningCategories::route('/'),
        ];
    }
}
