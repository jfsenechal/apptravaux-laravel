<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Pages;

use App\Models\PlanningEntry;
use App\Services\Planning\PlanningWorkloadService;
use Filament\Notifications\Notification;

/**
 * Non-blocking workload/absence warnings sent after a planning entry is saved.
 */
trait SendsPlanningWarnings
{
    protected function sendPlanningWarnings(): void
    {
        /** @var PlanningEntry $entry */
        $entry = $this->record;

        $warnings = app(PlanningWorkloadService::class)->warningsFor($entry->fresh(['dates', 'employees']) ?? $entry);

        if ($warnings === []) {
            return;
        }

        Notification::make()
            ->warning()
            ->title('Points d’attention')
            ->body(implode("\n", $warnings))
            ->persistent()
            ->send();
    }
}
