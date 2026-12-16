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

    protected function getHeaderActions(): array
    {
        return [
            GenerateEmployeePinAction::make(),
            RevokeEmployeePinAction::make(),
            EditAction::make()
                ->icon(Heroicon::PencilSquare),
            DeleteAction::make()
                ->icon(Heroicon::Trash),
        ];
    }
}
