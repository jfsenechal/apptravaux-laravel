<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;

final class PostponeInterventionAction
{
    public static function make(): Action
    {
        return Action::make('postpone')
            ->label('Reporter')
            ->icon(Heroicon::CalendarDays)
            ->color('primary')
            ->authorize('postpone')
            ->modalHeading("Reporter l'intervention")
            ->schema([
                DatePicker::make('execution_on')
                    ->label('À réaliser à partir du')
                    ->required()
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->after('today'),
                Textarea::make('message')
                    ->label('Message (facultatif)')
                    ->rows(4)
                    ->maxLength(5000),
            ])
            ->action(function (Action $action, array $data, Intervention $record): void {
                /** @var User $user */
                $user = auth()->user();

                WorkflowActionRunner::run(
                    $action,
                    fn () => app(InterventionWorkflowService::class)->postpone($record, $user, CarbonImmutable::parse($data['execution_on']), $data['message'] ?? null),
                    "L'intervention a été reportée.",
                );
            });
    }
}
