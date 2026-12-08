<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Component;

final class PrintSelectedPdfBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('printPdf')
            ->label('Imprimer en PDF')
            ->icon(Heroicon::DocumentArrowDown)
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, Component $livewire): void {
                $livewire->redirect(route('exports.interventions.pdf', [
                    'ids' => $records->pluck('id')->implode(','),
                ]));
            });
    }
}
