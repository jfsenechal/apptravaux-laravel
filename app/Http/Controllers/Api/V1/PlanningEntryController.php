<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListPlanningEntriesRequest;
use App\Http\Requests\Api\SavePlanningEntryRequest;
use App\Http\Resources\PlanningEntryResource;
use App\Models\PlanningEntry;
use App\Services\Planning\PlanningEntryService;
use App\Services\Planning\PlanningWorkloadService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class PlanningEntryController extends Controller
{
    public function __construct(
        private readonly PlanningEntryService $entries,
        private readonly PlanningWorkloadService $workload,
    ) {}

    public function index(ListPlanningEntriesRequest $request): AnonymousResourceCollection
    {
        $entries = PlanningEntry::query()
            ->visibleTo($request->user())
            ->when($request->validated('from'), fn (Builder $query, string $from): Builder => $query->where('date', '>=', $from))
            ->when($request->validated('to'), fn (Builder $query, string $to): Builder => $query->where('date', '<=', $to))
            ->when($request->boolean('awaiting_feedback'), fn (Builder $query): Builder => $query->awaitingFeedback())
            ->with(['team', 'category', 'employees', 'feedbackEmployee'])
            ->orderBy('date')
            ->orderByRaw("case when period = 'afternoon' then 2 else 1 end")
            ->orderBy('id')
            ->paginate($request->integer('per_page', 50))
            ->withQueryString();

        return PlanningEntryResource::collection($entries);
    }

    public function show(PlanningEntry $planningEntry): PlanningEntryResource
    {
        Gate::authorize('view', $planningEntry);

        return new PlanningEntryResource($planningEntry);
    }

    public function store(SavePlanningEntryRequest $request): PlanningEntryResource
    {
        $entry = $this->entries->save(
            new PlanningEntry(['user_id' => $request->user()->id]),
            $request->entryAttributes(),
            $request->employeeIds(),
        );

        return $this->withWarnings($entry);
    }

    public function update(SavePlanningEntryRequest $request, PlanningEntry $planningEntry): PlanningEntryResource
    {
        return $this->withWarnings(
            $this->entries->save($planningEntry, $request->entryAttributes(), $request->employeeIds()),
        );
    }

    public function destroy(PlanningEntry $planningEntry): Response
    {
        Gate::authorize('delete', $planningEntry);

        $planningEntry->delete();

        return response()->noContent();
    }

    private function withWarnings(PlanningEntry $entry): PlanningEntryResource
    {
        return (new PlanningEntryResource($entry))->additional(['warnings' => $this->workload->warningsFor($entry)]);
    }
}
