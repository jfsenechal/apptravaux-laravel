<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\Role;
use App\Models\Intervention;
use App\Models\Status;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Same rules as the panel's InterventionForm. An update replaces the whole intervention.
 */
final class SaveInterventionRequest extends FormRequest
{
    private const array BOOLEANS = ['is_transmitted', 'is_assigned_to_private', 'needs_visit'];

    public function authorize(): bool
    {
        $intervention = $this->intervention();

        return $intervention instanceof Intervention
            ? Gate::allows('update', $intervention)
            : Gate::allows('create', Intervention::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:255'],
            'description' => ['required', 'string'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'priority_id' => ['required', 'integer', 'exists:priorities,id'],
            'status_id' => ['required', 'integer', 'exists:statuses,id', $this->allowedStatusRule()],
            'domain_id' => ['nullable', 'integer', 'exists:domains,id'],
            'building_id' => ['nullable', 'integer', 'exists:buildings,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'introduced_on' => ['required', 'date_format:Y-m-d'],
            'reminder_on' => ['nullable', 'date_format:Y-m-d'],
            'assignment' => ['nullable', 'string'],
            'execution_on' => ['nullable', 'date_format:Y-m-d'],
            'submitted_on' => ['nullable', 'date_format:Y-m-d'],
            'is_transmitted' => ['sometimes', 'boolean'],
            'is_assigned_to_private' => ['sometimes', 'boolean'],
            'needs_visit' => ['sometimes', 'boolean'],
            'solution' => ['nullable', 'string'],
            'solved_on' => ['nullable', 'date_format:Y-m-d'],
            'labour_cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'material_cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
        ];
    }

    /**
     * The attributes to write. A field left out is cleared, a yes/no left out is false.
     *
     * @return array<string, mixed>
     */
    public function interventionAttributes(): array
    {
        $attributes = array_fill_keys(array_keys($this->rules()), null);

        foreach (self::BOOLEANS as $key) {
            $attributes[$key] = $this->boolean($key);
        }

        return [...$attributes, ...$this->safe()->except(self::BOOLEANS)];
    }

    /**
     * Admin and Redacteur may pick any status; the others only an initial one or the current one.
     */
    private function allowedStatusRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            /** @var User $user */
            $user = $this->user();

            if ($user->hasAnyRole(Role::Admin, Role::Redacteur)) {
                return;
            }

            $allowed = Status::query()->where('is_initial', true)->pluck('id')
                ->push($this->intervention()?->status_id)
                ->filter()
                ->map(fn (mixed $id): int => (int) $id);

            if (! $allowed->contains((int) $value)) {
                $fail("Vous ne pouvez choisir que l'état initial.");
            }
        };
    }

    private function intervention(): ?Intervention
    {
        $intervention = $this->route('intervention');

        return $intervention instanceof Intervention ? $intervention : null;
    }
}
