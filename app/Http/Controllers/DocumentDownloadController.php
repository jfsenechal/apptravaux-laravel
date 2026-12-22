<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentDownloadController extends Controller
{
    public function __invoke(Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        abort_if(Storage::disk('local')->missing($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }
}
