<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Resources\PlanningEntries\Actions\PlanningFeedbackAction;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Models\PlanningEntry;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

final class ViewPlanningEntry extends ViewRecord
{
    protected static string $resource = PlanningEntryResource::class;

    public function getTitle(): string
    {
        $entry = $this->planningEntry();

        return sprintf('Tâche %d — %s', $entry->id, $entry->date->translatedFormat('l j F Y'));
    }

    public function getSubheading(): string
    {
        return $this->planningEntry()->description;
    }

    protected function getHeaderActions(): array
    {
        return [
            PlanningFeedbackAction::make(),
            EditAction::make()
                ->icon(Heroicon::PencilSquare),
            DeleteAction::make()
                ->icon(Heroicon::Trash),
        ];
    }

    private function planningEntry(): PlanningEntry
    {
        $record = $this->getRecord();

        abort_unless($record instanceof PlanningEntry, 404);

        return $record;
    }
}
