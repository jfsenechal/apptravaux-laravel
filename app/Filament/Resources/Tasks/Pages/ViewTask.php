<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Resources\Tasks\Actions\TaskFeedbackAction;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

final class ViewTask extends ViewRecord
{
    protected static string $resource = TaskResource::class;

    public function getTitle(): string
    {
        $entry = $this->task();

        return sprintf('Tâche %d — %s', $entry->id, $entry->date->translatedFormat('l j F Y'));
    }

    public function getSubheading(): string
    {
        return $this->task()->description;
    }

    protected function getHeaderActions(): array
    {
        return [
            TaskFeedbackAction::make(),
            EditAction::make()
                ->icon(Heroicon::PencilSquare),
            DeleteAction::make()
                ->icon(Heroicon::Trash),
        ];
    }

    private function task(): Task
    {
        $record = $this->getRecord();

        abort_unless($record instanceof Task, 404);

        return $record;
    }
}
