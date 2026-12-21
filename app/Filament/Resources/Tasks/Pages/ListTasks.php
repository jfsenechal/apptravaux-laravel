<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Resources\Tasks\Actions\ExportTasksPdfAction;
use App\Filament\Resources\Tasks\Actions\ExportTasksXlsxAction;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    protected static ?string $title = 'Tâches';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            ExportTasksPdfAction::make(),
            ExportTasksXlsxAction::make(),
        ];
    }
}
