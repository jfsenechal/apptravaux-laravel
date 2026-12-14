<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Filament\Resources\PlanningEntries\Actions\PlanningFeedbackAction;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Models\PlanningEntry;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

final class ViewPlanningEntry extends ViewRecord
{
    protected static string $resource = PlanningEntryResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var PlanningEntry $entry */
        $entry = $this->record;

        return sprintf('Tâche %d — %s', $entry->id, $entry->date->translatedFormat('l j F Y'));
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->record->description;
    }

    protected function getHeaderActions(): array
    {
        return [
            PlanningFeedbackAction::make(),
            EditAction::make(),
        ];
    }
}
