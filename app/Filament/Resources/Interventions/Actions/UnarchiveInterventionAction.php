<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

final class UnarchiveInterventionAction
{
    public static function make(): Action
    {
        return Action::make('unarchive')
            ->label('Désarchiver')
            ->icon(Heroicon::ArrowUturnLeft)
            ->color('warning')
            ->authorize('unarchive')
            ->requiresConfirmation()
            ->action(function (Action $action, Intervention $record): void {
                /** @var User $user */
                $user = auth()->user();

                WorkflowActionRunner::run(
                    $action,
                    fn () => app(InterventionWorkflowService::class)->unarchive($record, $user),
                    "L'intervention a été désarchivée.",
                );
            });
    }
}
