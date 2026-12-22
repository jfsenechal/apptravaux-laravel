<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\WorkflowState;
use App\Models\Intervention;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The filters of the interventions table of the panel, as query string parameters.
 */
final class ListInterventionsRequest extends FormRequest
{
    /**
     * Columns the list can be sorted by, as in the panel. Prefix with "-" for a descending order.
     *
     * @var list<string>
     */
    public const array SORTABLE = ['id', 'title', 'priority', 'introduced_on', 'execution_on'];

    /**
     * The query string parameters that filter the list, as opposed to sorting and pagination.
     *
     * @var list<string>
     */
    public const array FILTERS = [
        'id', 'keyword', 'status', 'priority', 'introduced_from', 'introduced_until', 'is_assigned_to_private',
        'domain', 'creator', 'building', 'workflow_state', 'category', 'is_archived', 'postponed', 'awaiting_validation',
    ];

    public function authorize(): bool
    {
        return Gate::allows('viewAny', Intervention::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $sorts = [...self::SORTABLE, ...array_map(fn (string $column): string => "-{$column}", self::SORTABLE)];

        return [
            'id' => ['nullable', 'integer'],
            'keyword' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'array'],
            'status.*' => ['integer'],
            'priority' => ['nullable', 'integer'],
            'introduced_from' => ['nullable', 'date_format:Y-m-d'],
            'introduced_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:introduced_from'],
            'is_assigned_to_private' => ['nullable', 'boolean'],
            'domain' => ['nullable', 'integer'],
            'creator' => ['nullable', 'integer'],
            'building' => ['nullable', 'integer'],
            'workflow_state' => ['nullable', Rule::enum(WorkflowState::class)],
            'category' => ['nullable', 'integer'],
            'is_archived' => ['nullable', 'boolean'],
            'postponed' => ['nullable', 'boolean'],
            'awaiting_validation' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in($sorts)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    /**
     * The value of a yes/no filter, or null when it is left out.
     */
    public function ternary(string $key): ?bool
    {
        return $this->filled($key) ? $this->boolean($key) : null;
    }

    /**
     * Without any filter, the list starts from the defaults of the main list of the panel, postponed ones hidden.
     * Sending any filter, even empty, turns them all off.
     */
    protected function prepareForValidation(): void
    {
        if (array_any(self::FILTERS, fn (string $filter): bool => $this->query->has($filter))) {
            return;
        }

        $this->merge(array_filter(
            [...Intervention::defaultListFilters(), 'postponed' => 0],
            fn (int|string|null $value): bool => $value !== null,
        ));
    }
}
