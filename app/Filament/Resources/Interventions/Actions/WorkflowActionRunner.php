<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Exceptions\InvalidWorkflowTransition;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Runs a workflow operation and turns invalid transitions into a danger notification.
 */
final class WorkflowActionRunner
{
    public static function run(Action $action, Closure $operation, string $successMessage): void
    {
        try {
            $operation();
        } catch (InvalidWorkflowTransition $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            $action->halt();
        }

        Notification::make()->success()->title($successMessage)->send();
    }
}
