<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Intervention;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Intervention
 */
final class InterventionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'assignment' => $this->assignment,
            'solution' => $this->solution,
            'priority' => $this->priority?->only(['id', 'name', 'level']),
            'status' => $this->status?->only(['id', 'name']),
            'workflow_state' => $this->workflow_state->value,
            'workflow_state_label' => $this->workflow_state->getLabel(),
            'domain' => $this->domain?->only(['id', 'name']),
            'category' => $this->category?->only(['id', 'name']),
            'building' => $this->building?->only(['id', 'name']),
            'service' => $this->service?->only(['id', 'name']),
            'creator' => $this->creator?->only(['id', 'name']),
            'introduced_on' => $this->introduced_on->toDateString(),
            'execution_on' => $this->execution_on?->toDateString(),
            'solved_on' => $this->solved_on?->toDateString(),
            'is_transmitted' => $this->is_transmitted,
            'is_assigned_to_private' => $this->is_assigned_to_private,
            'needs_visit' => $this->needs_visit,
            'is_archived' => $this->is_archived,
        ];
    }
}
