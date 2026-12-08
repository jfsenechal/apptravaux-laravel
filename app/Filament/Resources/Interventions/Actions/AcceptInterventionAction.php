<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;

final class AcceptInterventionAction
{
    public static function make(): Action
    {
        return Action::make('accept')
            ->label('Accepter')
            ->icon(Heroicon::Check)
            ->color('success')
            ->authorize('accept')
            ->modalHeading("Accepter l'intervention")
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
                    fn () => app(InterventionWorkflowService::class)->accept($record, $user, $data['message'] ?? null),
                    "L'intervention a été acceptée.",
                );
            });
    }
}
