<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\PlanningCategory;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class PlanningExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->canUsePlanning();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:planning_categories,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'mode' => ['required', 'in:day,month,year'],
            'date' => ['required_if:mode,day', 'nullable', 'date_format:Y-m-d'],
            'month' => ['required_if:mode,month', 'nullable', 'date_format:Y-m'],
            'year' => ['required_if:mode,year', 'nullable', 'integer', 'between:2000,2100'],
        ];
    }

    public function category(): PlanningCategory
    {
        return PlanningCategory::query()->findOrFail($this->integer('category_id'));
    }

    public function team(): ?Team
    {
        return $this->filled('team_id') ? Team::query()->findOrFail($this->integer('team_id')) : null;
    }

    /**
     * What is exported: "Voirie", or "Voirie — Equipe Leroy - Rob" when limited to a team.
     */
    public function subject(): string
    {
        return collect([$this->category()->name, $this->team()?->name])->filter()->implode(' — ');
    }

    public function mode(): string
    {
        return $this->string('mode')->toString();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(): array
    {
        return match ($this->mode()) {
            'day' => [
                CarbonImmutable::createFromFormat('Y-m-d', $this->string('date')->toString())->startOfDay(),
                CarbonImmutable::createFromFormat('Y-m-d', $this->string('date')->toString())->startOfDay(),
            ],
            'month' => [
                CarbonImmutable::createFromFormat('!Y-m', $this->string('month')->toString())->startOfMonth(),
                CarbonImmutable::createFromFormat('!Y-m', $this->string('month')->toString())->endOfMonth()->startOfDay(),
            ],
            default => [
                CarbonImmutable::create($this->integer('year'))->startOfYear(),
                CarbonImmutable::create($this->integer('year'))->endOfYear()->startOfDay(),
            ],
        };
    }

    /**
     * Period suffix used in file names: 2026-04-15, 2026-04 or 2026.
     */
    public function periodLabel(): string
    {
        return match ($this->mode()) {
            'day' => $this->string('date')->toString(),
            'month' => $this->string('month')->toString(),
            default => (string) $this->integer('year'),
        };
    }

    /**
     * Human-readable period: 15/04/2026, 04/2026 or 2026.
     */
    public function periodTitle(): string
    {
        [$from] = $this->period();

        return match ($this->mode()) {
            'day' => $from->format('d/m/Y'),
            'month' => $from->format('m/Y'),
            default => $from->format('Y'),
        };
    }
}
