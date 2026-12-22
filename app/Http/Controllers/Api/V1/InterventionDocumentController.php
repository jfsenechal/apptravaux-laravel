<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\Intervention;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The documents of an intervention, newest first, as in the panel.
 */
final class InterventionDocumentController extends Controller
{
    public function index(Intervention $intervention): AnonymousResourceCollection
    {
        Gate::authorize('view', $intervention);

        return DocumentResource::collection(
            $intervention->documents()->with('uploader')->latest()->latest('id')->get(),
        );
    }

    public function store(StoreDocumentRequest $request, Intervention $intervention): DocumentResource
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $path = $file->store('interventions/'.$intervention->id, 'local');
        $originalName = mb_substr(basename($file->getClientOriginalName()), 0, 255);

        $document = $intervention->documents()->create(Document::attributesForStoredFile((string) $path, $originalName, $user));

        return new DocumentResource($document->load('uploader'));
    }

    /**
     * Images and PDFs are sent inline, to show them in the app; the other files as a download.
     */
    public function file(Intervention $intervention, Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        $disk = Storage::disk('local');
        $headers = ['Content-Type' => $document->mime_type, 'X-Content-Type-Options' => 'nosniff'];

        return $document->isPreviewable()
            ? $disk->response($document->file_path, $document->original_name, $headers)
            : $disk->download($document->file_path, $document->original_name, $headers);
    }

    public function destroy(Intervention $intervention, Document $document): Response
    {
        Gate::authorize('view', $intervention);
        Gate::authorize('delete', $document);

        $document->delete();

        return response()->noContent();
    }
}
