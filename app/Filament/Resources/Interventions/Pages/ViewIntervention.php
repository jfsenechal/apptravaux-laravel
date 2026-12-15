<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Pages;

use App\Filament\Resources\Interventions\Actions\AcceptInterventionAction;
use App\Filament\Resources\Interventions\Actions\ArchiveInterventionAction;
use App\Filament\Resources\Interventions\Actions\PostponeInterventionAction;
use App\Filament\Resources\Interventions\Actions\PrintInterventionPdfAction;
use App\Filament\Resources\Interventions\Actions\RefuseInterventionAction;
use App\Filament\Resources\Interventions\Actions\RequestInformationAction;
use App\Filament\Resources\Interventions\Actions\UnarchiveInterventionAction;
use App\Filament\Resources\Interventions\InterventionResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

final class ViewIntervention extends ViewRecord
{
    protected static string $resource = InterventionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->icon(Heroicon::PencilSquare),
            ActionGroup::make([
                AcceptInterventionAction::make(),
                RefuseInterventionAction::make(),
                RequestInformationAction::make(),
                PostponeInterventionAction::make(),
            ])
                ->label('Validation')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->button(),
            ArchiveInterventionAction::make(),
            UnarchiveInterventionAction::make(),
            PrintInterventionPdfAction::make(),
            DeleteAction::make()
                ->icon(Heroicon::Trash),
        ];
    }
}
