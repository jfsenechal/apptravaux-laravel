<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employees\Actions;

use App\Models\Employee;
use App\Services\EmployeePinService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Gives the worker access to the mobile app. The PIN is shown once.
 */
final class GenerateEmployeePinAction
{
    public static function make(): Action
    {
        return Action::make('generatePin')
            ->label(fn (Employee $record): string => $record->hasPin() ? 'Nouveau code PIN' : 'Générer un code PIN')
            ->icon(Heroicon::Key)
            ->color('gray')
            ->authorize('update')
            ->requiresConfirmation()
            ->modalDescription(fn (Employee $record): string => $record->hasPin()
                ? 'Le code actuel ne fonctionnera plus et les appareils de cet ouvrier seront déconnectés.'
                : 'Ce code permet à l’ouvrier de se connecter à l’application mobile. Il ne sera affiché qu’une seule fois.')
            ->action(function (Employee $record, EmployeePinService $pins): void {
                Notification::make()
                    ->success()
                    ->title('Code PIN : '.$pins->generate($record))
                    ->body("À transmettre à {$record->full_name}. Il ne sera plus affiché.")
                    ->persistent()
                    ->send();
            });
    }
}
