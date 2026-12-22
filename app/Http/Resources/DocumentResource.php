<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Document
 */
final class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'is_image' => $this->isImage(),
            'is_pdf' => $this->isPdf(),
            'file_url' => route('api.v1.interventions.documents.file', [$this->intervention_id, $this->id]),
            'uploader' => $this->uploader?->only(['id', 'name']),
            'created_at' => $this->created_at?->toIso8601String(),
            'can_delete' => Gate::forUser($request->user())->allows('delete', $this->resource),
        ];
    }
}
