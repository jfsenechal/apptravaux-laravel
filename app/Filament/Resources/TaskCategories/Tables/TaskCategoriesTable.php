<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskCategories\Tables;

use App\Models\TaskCategory;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

final class TaskCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tasks_count')
                    ->label('Tâches')
                    ->counts('tasks')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, TaskCategory $record): void {
                        if ($record->tasks()->exists()) {
                            Notification::make()
                                ->danger()
                                ->title('Impossible de supprimer : élément utilisé.')
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            if ($records->contains(fn (TaskCategory $record): bool => $record->tasks()->exists())) {
                                Notification::make()
                                    ->danger()
                                    ->title('Impossible de supprimer : élément utilisé.')
                                    ->send();

                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }
}
