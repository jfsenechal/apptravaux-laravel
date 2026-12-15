<?php

declare(strict_types=1);

namespace App\Filament\Resources\Teams\Tables;

use App\Models\Team;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

final class TeamsTable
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
                IconColumn::make('default_eligible')
                    ->label('Éligible par défaut')
                    ->boolean(),
                TextColumn::make('employees_count')
                    ->label('Ouvriers')
                    ->counts('employees'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Team $record): void {
                        if ($record->planningEntries()->exists()) {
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
                            if ($records->contains(fn (Team $record): bool => $record->planningEntries()->exists())) {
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
