<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

final class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * Largest file accepted on upload, in the panel and in the API.
     */
    public const int MAX_KILOBYTES = 7168;

    /**
     * Every type accepted on upload, in the panel and in the API.
     *
     * @var list<string>
     */
    public const array ACCEPTED_TYPES = [
        'application/pdf',
        ...self::IMAGE_TYPES,
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * The image types accepted on upload, all safe to show inline.
     *
     * @var list<string>
     */
    private const array IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * The attributes of a file already stored on the local disk. The type is read from its content.
     *
     * @return array{file_path: string, original_name: string, user_id: int, mime_type: string, size: int}
     */
    public static function attributesForStoredFile(string $path, string $originalName, User $uploader): array
    {
        $disk = Storage::disk('local');

        return [
            'file_path' => $path,
            'original_name' => $originalName,
            'user_id' => $uploader->id,
            'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'size' => $disk->size($path),
        ];
    }

    /**
     * @return BelongsTo<Intervention, $this>
     */
    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, self::IMAGE_TYPES, true);
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    /**
     * Images and PDFs are shown in the page; the other files can only be downloaded.
     */
    public function isPreviewable(): bool
    {
        return $this->isImage() || $this->isPdf();
    }

    protected static function booted(): void
    {
        self::deleted(function (Document $document): void {
            Storage::disk('local')->delete($document->file_path);
        });
    }

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }
}
