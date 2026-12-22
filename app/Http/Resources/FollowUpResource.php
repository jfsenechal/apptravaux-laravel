<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FollowUp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin FollowUp
 */
final class FollowUpResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'author' => $this->author?->only(['id', 'name']),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'can_update' => Gate::forUser($request->user())->allows('update', $this->resource),
            'can_delete' => Gate::forUser($request->user())->allows('delete', $this->resource),
        ];
    }
}
