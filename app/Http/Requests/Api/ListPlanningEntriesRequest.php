<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Models\PlanningEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ListPlanningEntriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', PlanningEntry::class);
    }

    /**
     * The period may only be left out to list the tasks awaiting feedback.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $periodRequired = Rule::requiredIf(! $this->boolean('awaiting_feedback'));

        return [
            'from' => [$periodRequired, 'nullable', 'date_format:Y-m-d'],
            'to' => [$periodRequired, 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'awaiting_feedback' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
