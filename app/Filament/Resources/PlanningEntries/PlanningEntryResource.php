<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries;

use App\Filament\Resources\PlanningEntries\Pages\CreatePlanningEntry;
use App\Filament\Resources\PlanningEntries\Pages\EditPlanningEntry;
use App\Filament\Resources\PlanningEntries\Pages\ListPlanningEntries;
use App\Filament\Resources\PlanningEntries\Pages\ViewPlanningEntry;
use App\Filament\Resources\PlanningEntries\Schemas\PlanningEntryForm;
use App\Filament\Resources\PlanningEntries\Schemas\PlanningEntryInfolist;
use App\Filament\Resources\PlanningEntries\Tables\PlanningEntriesTable;
use App\Models\PlanningEntry;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

final class PlanningEntryResource extends Resource
{
    protected static ?string $model = PlanningEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Planning';

    protected static ?string $modelLabel = 'tâche planifiée';

    protected static ?string $pluralModelLabel = 'planning';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'description';

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof PlanningEntry ? 'Tâche n°'.$record->id : 'Tâche planifiée';
    }

    public static function form(Schema $schema): Schema
    {
        return PlanningEntryForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PlanningEntryInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PlanningEntriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlanningEntries::route('/'),
            'create' => CreatePlanningEntry::route('/create'),
            'view' => ViewPlanningEntry::route('/{record}'),
            'edit' => EditPlanningEntry::route('/{record}/edit'),
        ];
    }
}
