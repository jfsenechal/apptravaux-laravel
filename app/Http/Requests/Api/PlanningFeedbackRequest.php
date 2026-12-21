<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class PlanningFeedbackRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('giveFeedback', $this->route('planning_entry'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'duration_minutes' => ['required', 'integer', 'between:1,1440'],
            'feedback_comment' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
