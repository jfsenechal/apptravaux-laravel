<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * Shortcut in the header of the intervention page. The text field is shared with the follow-ups tab.
 */
final class AddFollowUpAction
{
    public static function make(): Action
    {
        return Action::make('addFollowUp')
            ->label('Ajouter un suivi')
            ->icon(Heroicon::ChatBubbleLeftEllipsis)
            ->color('gray')
            ->authorize(fn (Intervention $record): bool => self::currentUser()->can('create', [FollowUp::class, $record]))
            ->modalHeading('Ajouter un suivi')
            ->modalSubmitActionLabel('Ajouter')
            ->schema([
                self::contentField(),
            ])
            ->action(function (array $data, Intervention $record, Component $livewire): void {
                app(InterventionWorkflowService::class)->addFollowUp($record, self::currentUser(), (string) $data['content']);

                $livewire->dispatch(ViewIntervention::RELATIONS_UPDATED);

                Notification::make()->title('Le suivi a été ajouté.')->success()->send();
            });
    }

    public static function contentField(): Textarea
    {
        return Textarea::make('content')
            ->label('Suivi')
            ->required()
            ->rows(5)
            ->maxLength(10000);
    }

    private static function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
