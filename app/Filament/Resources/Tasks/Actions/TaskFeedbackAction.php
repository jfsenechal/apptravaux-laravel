<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tasks\Actions;

use App\Models\Task;
use App\Services\Tasks\TaskWorkloadService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Workers' feedback: how long the task really took, on which day it was carried out, and an optional comment.
 */
final class TaskFeedbackAction
{
    public static function make(): Action
    {
        return Action::make('feedback')
            ->label('Retour')
            ->icon(Heroicon::ChatBubbleLeftEllipsis)
            ->color(fn (Task $record): string => $record->hasFeedback() ? 'gray' : 'warning')
            ->authorize('update')
            ->visible(fn (Task $record): bool => $record->is_eligible)
            ->modalHeading('Retour des ouvriers')
            ->modalWidth('md')
            ->fillForm(fn (Task $record): array => [
                'date' => $record->date,
                'duration_minutes' => $record->duration_minutes,
                'feedback_comment' => $record->feedback_comment,
            ])
            ->schema([
                DatePicker::make('date')
                    ->label('Date de prestation')
                    ->helperText('À modifier si la tâche a été réalisée un autre jour.')
                    ->required()
                    ->native(false)
                    ->displayFormat('d/m/Y'),
                TextInput::make('duration_minutes')
                    ->label('Durée')
                    ->required()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(24 * 60)
                    ->suffix('minutes'),
                Textarea::make('feedback_comment')
                    ->label('Commentaire')
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(function (array $data, Task $record): void {
                $record->update([
                    'date' => $data['date'],
                    'duration_minutes' => (int) $data['duration_minutes'],
                    'feedback_comment' => $data['feedback_comment'] ?? null,
                    'feedback_employee_id' => null,
                ]);

                Notification::make()->success()->title('Retour enregistré.')->send();

                $warnings = app(TaskWorkloadService::class)->warningsFor($record->load('employees'));

                if ($warnings !== []) {
                    Notification::make()
                        ->warning()
                        ->title('Points d’attention')
                        ->body(implode("\n", $warnings))
                        ->persistent()
                        ->send();
                }
            });
    }
}
