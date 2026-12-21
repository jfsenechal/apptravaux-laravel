<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\Actions\GenerateEmployeePinAction;
use App\Filament\Resources\Employees\Actions\RevokeEmployeePinAction;
use App\Filament\Resources\Employees\EmployeeResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

final class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    /**
     * The PIN buttons are hidden while the workers sign in with the shared code: remove hidden() to bring them back.
     */
    protected function getHeaderActions(): array
    {
        return [
            GenerateEmployeePinAction::make()->hidden(),
            RevokeEmployeePinAction::make()->hidden(),
            EditAction::make()
                ->icon(Heroicon::PencilSquare),
            DeleteAction::make()
                ->icon(Heroicon::Trash),
        ];
    }
}
