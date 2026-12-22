<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Pages;

use App\Filament\Resources\Interventions\Actions\AcceptInterventionAction;
use App\Filament\Resources\Interventions\Actions\AddDocumentAction;
use App\Filament\Resources\Interventions\Actions\AddFollowUpAction;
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
    /**
     * Dispatched when a header shortcut adds a document or a follow-up, so the tabs reload.
     */
    public const string RELATIONS_UPDATED = 'intervention-relations-updated';

    protected static string $resource = InterventionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->icon(Heroicon::PencilSquare),
            AddFollowUpAction::make(),
            AddDocumentAction::make(),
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
