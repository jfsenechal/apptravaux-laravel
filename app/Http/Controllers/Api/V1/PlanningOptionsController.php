<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\DayPeriod;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\Team;
use App\Services\Planning\PlanningLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Choices offered to the planners by the task form.
 */
final class PlanningOptionsController extends Controller
{
    public function __invoke(PlanningLocationService $locations): JsonResponse
    {
        Gate::authorize('create', PlanningEntry::class);

        return response()->json(['data' => [
            'periods' => array_map(fn (DayPeriod $period): array => [
                'value' => $period->value,
                'label' => $period->getLabel(),
            ], DayPeriod::cases()),
            'teams' => Team::query()->with('employees')->orderBy('name')->get()->map(fn (Team $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'default_eligible' => $team->default_eligible,
                'employee_ids' => $team->employees->modelKeys(),
            ]),
            'employees' => Employee::query()->orderBy('last_name')->orderBy('first_name')->get()->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'name' => $employee->full_name,
            ]),
            'locations' => $locations->suggestions(),
        ]]);
    }
}
