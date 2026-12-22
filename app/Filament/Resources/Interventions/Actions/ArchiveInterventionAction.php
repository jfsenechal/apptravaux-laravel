<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

final class ArchiveInterventionAction
{
    public static function make(): Action
    {
        return Action::make('archive')
            ->label('Archiver')
            ->icon(Heroicon::ArchiveBox)
            ->color('warning')
            ->authorize('archive')
            ->requiresConfirmation()
            ->modalDescription("L'intervention sera archivée et un mail sera envoyé.")
            ->action(function (Action $action, Intervention $record): void {
                /** @var User $user */
                $user = auth()->user();

                WorkflowActionRunner::run(
                    $action,
                    fn () => app(InterventionWorkflowService::class)->archive($record, $user),
                    "L'intervention a été archivée.",
                );
            });
    }
}
