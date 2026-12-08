<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;

final class RequestInformationAction
{
    public static function make(): Action
    {
        return Action::make('requestInformation')
            ->label("Plus d'infos")
            ->icon(Heroicon::QuestionMarkCircle)
            ->color('warning')
            ->authorize('requestInformation')
            ->modalHeading("Demander plus d'informations")
            ->schema([
                Textarea::make('message')
                    ->label('Informations demandées')
                    ->required()
                    ->rows(4)
                    ->maxLength(5000),
            ])
            ->action(function (Action $action, array $data, Intervention $record): void {
                /** @var User $user */
                $user = auth()->user();

                WorkflowActionRunner::run(
                    $action,
                    fn () => app(InterventionWorkflowService::class)->requestInformation($record, $user, (string) $data['message']),
                    "La demande d'informations a été envoyée.",
                );
            });
    }
}
