<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Tables;

use App\Enums\WorkflowState;
use App\Filament\Exports\InterventionExporter;
use App\Filament\Resources\Interventions\Actions\AcceptInterventionAction;
use App\Filament\Resources\Interventions\Actions\ArchiveInterventionAction;
use App\Filament\Resources\Interventions\Actions\PostponeInterventionAction;
use App\Filament\Resources\Interventions\Actions\PrintSelectedPdfBulkAction;
use App\Filament\Resources\Interventions\Actions\RefuseInterventionAction;
use App\Filament\Resources\Interventions\Actions\RequestInformationAction;
use App\Filament\Resources\Interventions\Actions\UnarchiveInterventionAction;
use App\Filament\Resources\Interventions\Pages\ListInterventions;
use App\Models\Intervention;
use App\Models\Priority;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class InterventionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByDesc(
                    Priority::query()->select('level')->whereColumn('priorities.id', 'interventions.priority_id')
                )
                ->orderBy('introduced_on'))
            ->columns([
                TextColumn::make('id')
                    ->label('N°')
                    ->sortable()
                    ->searchable(isIndividual: false),
                TextColumn::make('title')
                    ->label('Intitulé')
                    ->searchable(['title', 'description', 'assignment'])
                    ->sortable()
                    ->limit(60)
                    ->description(fn (Intervention $record): ?string => $record->building?->name),
                TextColumn::make('priority.name')
                    ->label('Priorité')
                    ->badge()
                    ->color(fn (Intervention $record): string => match ($record->priority->level) {
                        3 => 'danger',
                        1 => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('status.name')
                    ->label('État')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('workflow_state')
                    ->label('Validation')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('introduced_on')
                    ->label('Introduite le')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('execution_on')
                    ->label('À réaliser le')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('domain.name')
                    ->label('Type')
                    ->toggleable(),
                TextColumn::make('creator.name')
                    ->label('Encodé par')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_transmitted')
                    ->label('Transmis')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->persistFiltersInSession()
            ->filters([
                SelectFilter::make('status')
                    ->label('État')
                    ->relationship('status', 'name')
                    ->multiple(),
                SelectFilter::make('priority')
                    ->label('Priorité')
                    ->relationship('priority', 'name'),
                SelectFilter::make('domain')
                    ->label('Type')
                    ->relationship('domain', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('building')
                    ->label('Bâtiment')
                    ->relationship('building', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('category')
                    ->label('Catégorie')
                    ->relationship('category', 'name')
                    ->default(fn (ListInterventions $livewire): ?int => $livewire->getDefaultFilterValues()['category']),
                SelectFilter::make('creator')
                    ->label('Encodé par')
                    ->relationship('creator', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('workflow_state')
                    ->label('Validation')
                    ->options(WorkflowState::class)
                    ->default(fn (ListInterventions $livewire): ?string => $livewire->getDefaultFilterValues()['workflow_state']),
                Filter::make('introduced_between')
                    ->form([
                        DatePicker::make('from')->label('Introduite entre le'),
                        DatePicker::make('until')->label('et le'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['from'] ?? null,
                            fn (Builder $query, string $date): Builder => $query->whereDate('introduced_on', '>=', $date)
                        )
                        ->when(
                            $data['until'] ?? null,
                            fn (Builder $query, string $date): Builder => $query->whereDate('introduced_on', '<=', $date)
                        )),
                TernaryFilter::make('is_archived')
                    ->label('Archivée')
                    ->default(fn (ListInterventions $livewire): ?int => $livewire->getDefaultFilterValues()['is_archived']),
                TernaryFilter::make('is_assigned_to_private')
                    ->label('Affectée à un privé')
                    ->default(fn (ListInterventions $livewire): ?int => $livewire->getDefaultFilterValues()['is_assigned_to_private']),
                TernaryFilter::make('needs_visit')
                    ->label("Besoin d'une visite"),
            ])
            ->headerActions([
                ExportAction::make()
                    ->label('Exporter (Excel)')
                    ->exporter(InterventionExporter::class)
                    ->formats([ExportFormat::Xlsx, ExportFormat::Csv]),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make([
                    AcceptInterventionAction::make(),
                    RefuseInterventionAction::make(),
                    RequestInformationAction::make(),
                    PostponeInterventionAction::make(),
                    ArchiveInterventionAction::make(),
                    UnarchiveInterventionAction::make(),
                ])->icon(Heroicon::EllipsisVertical),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    PrintSelectedPdfBulkAction::make(),
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }
}
