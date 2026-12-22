<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Actions;

use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Models\Document;
use App\Models\Intervention;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

/**
 * Shortcut in the header of the intervention page. The upload field and the stored attributes
 * are shared with the documents tab.
 */
final class AddDocumentAction
{
    public static function make(): Action
    {
        return Action::make('addDocument')
            ->label('Ajouter un document')
            ->icon(Heroicon::PaperClip)
            ->color('gray')
            ->authorize(fn (Intervention $record): bool => self::currentUser()->can('create', [Document::class, $record]))
            ->modalHeading('Ajouter un document')
            ->modalSubmitActionLabel('Ajouter')
            ->schema(fn (Intervention $record): array => [
                self::uploadField(fn (): Intervention => $record),
            ])
            ->action(function (array $data, Intervention $record, Component $livewire): void {
                $record->documents()->create(self::attributes($data, self::currentUser()));
                $record->unsetRelation('documents');

                $livewire->dispatch(ViewIntervention::RELATIONS_UPDATED);

                Notification::make()->title('Le document a été ajouté.')->success()->send();
            });
    }

    /**
     * @param  Closure(): Model  $intervention  the intervention receiving the file
     */
    public static function uploadField(Closure $intervention): FileUpload
    {
        return FileUpload::make('file_path')
            ->label('Fichier')
            ->required()
            ->disk('local')
            ->directory(fn (): string => 'interventions/'.$intervention()->getKey())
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
            ->storeFileNamesIn('original_name');
    }

    /**
     * @param  array{file_path: string, original_name: string}  $data
     * @return array{file_path: string, original_name: string, user_id: int, mime_type: string, size: int}
     */
    public static function attributes(array $data, User $uploader): array
    {
        $disk = Storage::disk('local');

        return [
            ...$data,
            'user_id' => $uploader->id,
            'mime_type' => $disk->mimeType($data['file_path']) ?: 'application/octet-stream',
            'size' => $disk->size($data['file_path']),
        ];
    }

    private static function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
