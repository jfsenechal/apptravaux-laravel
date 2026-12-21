<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Services\Planning\PlanningLocationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin PlanningEntry
 */
final class PlanningEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'period' => $this->period->value,
            'period_label' => $this->period->getLabel(),
            'description' => $this->description,
            'locations' => app(PlanningLocationService::class)->split($this->location)->all(),
            'team' => $this->team?->only(['id', 'name']),
            'category' => $this->category?->only(['id', 'name']),
            'employees' => $this->employees
                ->sortBy('full_name')
                ->map(fn (Employee $employee): array => ['id' => $employee->id, 'name' => $employee->full_name])
                ->values(),
            'is_eligible' => $this->is_eligible,
            'duration_minutes' => $this->duration_minutes,
            'feedback_comment' => $this->feedback_comment,
            'has_feedback' => $this->hasFeedback(),
            'feedback_by' => $this->feedbackEmployee === null ? null : [
                'id' => $this->feedbackEmployee->id,
                'name' => $this->feedbackEmployee->full_name,
            ],
            'can' => [
                'update' => Gate::allows('update', $this->resource),
                'delete' => Gate::allows('delete', $this->resource),
                'give_feedback' => Gate::allows('giveFeedback', $this->resource),
            ],
        ];
    }
}
