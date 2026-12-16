<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employees\Actions;

use App\Models\Employee;
use App\Services\EmployeePinService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

final class RevokeEmployeePinAction
{
    public static function make(): Action
    {
        return Action::make('revokePin')
            ->label('Retirer le code PIN')
            ->icon(Heroicon::NoSymbol)
            ->color('danger')
            ->authorize('update')
            ->visible(fn (Employee $record): bool => $record->hasPin())
            ->requiresConfirmation()
            ->modalDescription('L’ouvrier n’aura plus accès à l’application mobile et ses appareils seront déconnectés.')
            ->successNotificationTitle('Code PIN retiré.')
            ->action(function (Action $action, Employee $record, EmployeePinService $pins): void {
                $pins->revoke($record);

                $action->success();
            });
    }
}
