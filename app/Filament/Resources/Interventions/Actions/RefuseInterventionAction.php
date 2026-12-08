<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;

final class RefuseInterventionAction
{
    public static function make(): Action
    {
        return Action::make('refuse')
            ->label('Refuser')
            ->icon(Heroicon::XMark)
            ->color('danger')
            ->authorize('refuse')
            ->modalHeading("Refuser l'intervention")
            ->schema([
                Textarea::make('message')
                    ->label('Message (facultatif)')
                    ->rows(4)
                    ->maxLength(5000),
            ])
            ->action(function (Action $action, array $data, Intervention $record): void {
                /** @var User $user */
                $user = auth()->user();

                WorkflowActionRunner::run(
                    $action,
                    fn () => app(InterventionWorkflowService::class)->refuse($record, $user, $data['message'] ?? null),
                    "L'intervention a été refusée.",
                );
            });
    }
}
