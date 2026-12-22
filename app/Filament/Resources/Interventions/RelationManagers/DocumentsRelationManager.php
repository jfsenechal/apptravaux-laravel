<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\RelationManagers;

use App\Filament\Resources\Interventions\Actions\AddDocumentAction;
use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Models\Document;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use Livewire\Attributes\On;

final class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Pièces jointes';

    protected static ?string $modelLabel = 'document';

    /**
     * Reloads the table when the header shortcut of the page adds a document.
     */
    #[On(ViewIntervention::RELATIONS_UPDATED)]
    public function refreshDocuments(): void {}

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                AddDocumentAction::uploadField(fn (): Model => $this->getOwnerRecord()),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('original_name')
                    ->label('Nom')
                    ->searchable(),
                TextColumn::make('mime_type')
                    ->label('Type')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('size')
                    ->label('Taille')
                    ->formatStateUsing(fn (int $state): string => Number::fileSize($state)),
                TextColumn::make('uploader.name')
                    ->label('Ajouté par'),
                TextColumn::make('created_at')
                    ->label('Ajouté le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Ajouter un document')
                    ->authorize(fn (): bool => $this->currentUser()->can('create', [Document::class, $this->getOwnerRecord()]))
                    ->mutateDataUsing(fn (array $data): array => AddDocumentAction::attributes($data, $this->currentUser())),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Télécharger')
                    ->icon(Heroicon::ArrowDownTray)
                    ->authorize('view')
                    ->url(fn (Document $record): string => route('documents.download', $record))
                    ->openUrlInNewTab(),
                DeleteAction::make(),
            ]);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
