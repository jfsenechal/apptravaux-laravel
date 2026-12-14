<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningCategories\Pages;

use App\Filament\Resources\PlanningCategories\PlanningCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

final class ManagePlanningCategories extends ManageRecords
{
    protected static string $resource = PlanningCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
