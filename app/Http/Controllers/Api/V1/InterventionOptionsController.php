<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\WorkflowState;
use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Choices offered by the filters of the interventions list.
 */
final class InterventionOptionsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', Intervention::class);

        return response()->json(['data' => [
            'statuses' => Status::query()->orderBy('position')->orderBy('name')->get(['id', 'name']),
            'priorities' => Priority::query()->orderByDesc('level')->get(['id', 'name', 'level']),
            'workflow_states' => array_map(fn (WorkflowState $state): array => [
                'value' => $state->value,
                'label' => $state->getLabel(),
            ], WorkflowState::cases()),
            'domains' => Domain::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'buildings' => Building::query()->orderBy('name')->get(['id', 'name']),
            'creators' => User::query()->orderBy('name')->get(['id', 'name']),
        ]]);
    }
}
