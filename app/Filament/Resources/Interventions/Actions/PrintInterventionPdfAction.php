<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Models\Intervention;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

final class PrintInterventionPdfAction
{
    public static function make(): Action
    {
        return Action::make('pdf')
            ->label('PDF')
            ->icon(Heroicon::DocumentArrowDown)
            ->color('success')
            ->authorize('view')
            ->url(fn (Intervention $record): string => route('exports.interventions.pdf', ['ids' => $record->id]))
            ->openUrlInNewTab();
    }
}
