<?php

declare(strict_types=1);

namespace App\Filament\Resources\Statuses\Tables;

use App\Models\Status;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

final class StatusesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('position')
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('position')
                    ->label('Ordre')
                    ->sortable(),
                IconColumn::make('is_initial')
                    ->label('Initial')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Status $record): void {
                        if ($record->interventions()->exists()) {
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
                            if ($records->contains(fn (Status $record): bool => $record->interventions()->exists())) {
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
