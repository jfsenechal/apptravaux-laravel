<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\RelationManagers;

use App\Models\Document;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

final class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Pièces jointes';

    protected static ?string $modelLabel = 'document';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                FileUpload::make('file_path')
                    ->label('Fichier')
                    ->required()
                    ->disk('local')
                    ->directory(fn (): string => 'interventions/'.$this->getOwnerRecord()->getKey())
                    ->visibility('private')
                    ->maxSize(7168)
                    ->acceptedFileTypes([
                        'application/pdf',
                        'image/jpeg',
                        'image/png',
                        'image/webp',
                        'application/msword',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->storeFileNamesIn('original_name'),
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
                    ->mutateDataUsing(function (array $data): array {
                        $disk = Storage::disk('local');

                        $data['user_id'] = $this->currentUser()->id;
                        $data['mime_type'] = $disk->mimeType($data['file_path']) ?: 'application/octet-stream';
                        $data['size'] = $disk->size($data['file_path']);

                        return $data;
                    }),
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
