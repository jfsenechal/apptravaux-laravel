<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlanningEntries\Tables;

use App\Filament\Resources\PlanningEntries\Actions\PlanningFeedbackAction;
use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class PlanningEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('date')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('period')
                    ->label('Période')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('team.name')
                    ->label('Équipe')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('category.name')
                    ->label('Catégorie')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('description')
                    ->label('Description')
                    ->limit(60)
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('location')
                    ->label('Lieux')
                    ->separator(PlanningEntry::LOCATION_SEPARATOR)
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('employees.last_name')
                    ->label('Ouvriers')
                    ->badge()
                    ->limitList(4)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_eligible')
                    ->label('Éligible')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('duration_minutes')
                    ->label('Durée (retour)')
                    ->formatStateUsing(fn (int $state): string => PlanningEntry::formatMinutes($state))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('creator.name')
                    ->label('Encodé par')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('team')
                    ->label('Équipe')
                    ->relationship('team', 'name'),
                Filter::make('month')
                    ->form([
                        DatePicker::make('month')
                            ->label('Mois')
                            ->native(false)
                            ->displayFormat('m/Y')
                            ->default(now()->startOfMonth()),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['month'] ?? null,
                        fn (Builder $query, string $month): Builder => $query->whereBetween('date', [
                            CarbonImmutable::parse($month)->startOfMonth()->toDateString(),
                            CarbonImmutable::parse($month)->endOfMonth()->toDateString(),
                        ]),
                    ))
                    ->indicateUsing(fn (array $data): ?string => filled($data['month'] ?? null)
                        ? 'Mois : '.CarbonImmutable::parse($data['month'])->format('m/Y')
                        : null),
                Filter::make('day')
                    ->form([
                        DatePicker::make('day')
                            ->label('Jour')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['day'] ?? null,
                        fn (Builder $query, string $day): Builder => $query->whereDate('date', $day),
                    )),
                SelectFilter::make('category')
                    ->label('Catégorie')
                    ->relationship('category', 'name'),
                SelectFilter::make('employee')
                    ->label('Ouvrier')
                    ->relationship('employees', 'last_name')
                    ->getOptionLabelFromRecordUsing(fn (Employee $record): string => $record->full_name)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('village')
                    ->label('Village')
                    ->options(fn (): array => Village::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        Village::query()->find($data['value'] ?? null),
                        fn (Builder $query, Village $village): Builder => $query->whereIn('location', self::locationsNaming($village)),
                    )),
                TernaryFilter::make('is_eligible')
                    ->label('Éligible'),
                TernaryFilter::make('feedback')
                    ->label('Retour')
                    ->trueLabel('Reçu')
                    ->falseLabel('En attente')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('duration_minutes'),
                        false: fn (Builder $query): Builder => $query->where('is_eligible', true)->whereNull(
                            'duration_minutes'
                        ),
                    ),
            ])
            ->recordActions([
                PlanningFeedbackAction::make(),
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }

    /**
     * Locations are free text: the village is searched as a whole word, so "On" skips "Station".
     *
     * @return Collection<int, string>
     */
    private static function locationsNaming(Village $village): Collection
    {
        return PlanningEntry::query()
            ->whereNotNull('location')
            ->distinct()
            ->pluck('location')
            ->filter(fn (string $location): bool => $village->isMentionedIn($location))
            ->values();
    }
}
