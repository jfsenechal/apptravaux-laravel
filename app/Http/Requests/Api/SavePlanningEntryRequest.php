<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\DayPeriod;
use App\Models\PlanningEntry;
use App\Services\Planning\PlanningConflictService;
use App\Services\Planning\PlanningLocationService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Same rules as the panel's PlanningEntryForm. An update replaces the whole task.
 */
final class SavePlanningEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $entry = $this->entry();

        return $entry instanceof PlanningEntry
            ? Gate::allows('update', $entry)
            : Gate::allows('create', PlanningEntry::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'period' => ['required', Rule::enum(DayPeriod::class)],
            'is_eligible' => ['required', 'boolean'],
            'description' => ['required', 'string', 'min:5'],
            'locations' => ['nullable', 'array'],
            'locations.*' => ['string', 'max:255'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'employee_ids' => ['required', 'array', 'list'],
            'employee_ids.*' => ['integer', 'distinct', 'exists:employees,id'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $conflictService = app(PlanningConflictService::class);
                $conflicts = $conflictService->find(
                    $this->input('date'),
                    $this->employeeIds(),
                    $this->string('period')->toString(),
                    $this->entry()?->id,
                );

                if ($conflicts->isNotEmpty()) {
                    $validator->errors()->add('period', $conflictService->describe($conflicts));
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function entryAttributes(): array
    {
        return [
            ...$this->safe()->only(['date', 'period', 'description']),
            'is_eligible' => $this->boolean('is_eligible'),
            'team_id' => $this->validated('team_id'),
            'location' => app(PlanningLocationService::class)->canonicalize($this->validated('locations') ?? []),
        ];
    }

    /**
     * @return list<int>
     */
    public function employeeIds(): array
    {
        return array_map(intval(...), array_values((array) $this->input('employee_ids')));
    }

    private function entry(): ?PlanningEntry
    {
        $entry = $this->route('planning_entry');

        return $entry instanceof PlanningEntry ? $entry : null;
    }
}
