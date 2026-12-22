<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves an image or a PDF inline, to show it in the page. Other files can only be downloaded.
 */
final class DocumentPreviewController extends Controller
{
    public function __invoke(Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        abort_unless($document->isPreviewable(), 404);
        abort_if(Storage::disk('local')->missing($document->file_path), 404);

        return Storage::disk('local')->response($document->file_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
