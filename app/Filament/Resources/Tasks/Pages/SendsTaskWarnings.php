<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Pages;

use App\Models\Task;
use App\Services\Tasks\TaskWorkloadService;
use Filament\Notifications\Notification;

/**
 * Non-blocking workload/absence warnings sent after a task is saved.
 */
trait SendsTaskWarnings
{
    protected function sendTaskWarnings(): void
    {
        /** @var Task $entry */
        $entry = $this->record;

        $warnings = app(TaskWorkloadService::class)->warningsFor($entry->fresh(['employees']) ?? $entry);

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
