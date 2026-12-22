<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListInterventionsRequest;
use App\Http\Requests\Api\SaveInterventionRequest;
use App\Http\Resources\InterventionResource;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The interventions, for the users signed in with their password. Creating follows the same
 * validation workflow as the panel; accepting, refusing and archiving stay in the panel.
 */
final class InterventionController extends Controller
{
    private const array RELATIONS = ['priority', 'status', 'domain', 'category', 'building', 'service', 'creator'];

    public function __construct(private readonly InterventionWorkflowService $workflow) {}

    public function index(ListInterventionsRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $query = Intervention::query()->visibleTo($user)->with(self::RELATIONS);

        $this->applyFilters($query, $request, $user);
        $this->applySort($query, $request->validated('sort'));

        return InterventionResource::collection(
            $query->paginate($request->integer('per_page', 50))->withQueryString(),
        );
    }

    public function show(Intervention $intervention): InterventionResource
    {
        Gate::authorize('view', $intervention);

        return new InterventionResource($intervention->load(self::RELATIONS));
    }

    public function store(SaveInterventionRequest $request): InterventionResource
    {
        /** @var User $user */
        $user = $request->user();

        $intervention = Intervention::query()->create([
            ...$request->interventionAttributes(),
            'user_id' => $user->id,
            'workflow_state' => $this->workflow->initialStateFor($user),
        ]);

        $this->workflow->afterCreated($intervention, $user);

        return new InterventionResource($intervention->load(self::RELATIONS));
    }

    public function update(SaveInterventionRequest $request, Intervention $intervention): InterventionResource
    {
        $intervention->update($request->interventionAttributes());

        return new InterventionResource($intervention->load(self::RELATIONS));
    }

    public function destroy(Intervention $intervention): Response
    {
        Gate::authorize('delete', $intervention);

        $intervention->delete();

        return response()->noContent();
    }

    /**
     * Same filters as the table of the panel. Its default values are filled in by the request when no filter is sent.
     *
     * @param  Builder<Intervention>  $query
     */
    private function applyFilters(Builder $query, ListInterventionsRequest $request, User $user): void
    {
        $query
            ->when($request->validated('id'), fn (Builder $query, int|string $id): Builder => $query->whereKey($id))
            ->when($request->validated('keyword'), fn (Builder $query, string $keyword): Builder => $query->whereAny(
                ['title', 'description', 'assignment'],
                'like',
                "%{$keyword}%",
            ))
            ->when($request->validated('status'), fn (Builder $query, array $ids): Builder => $query->whereIn('status_id', $ids))
            ->when($request->validated('priority'), fn (Builder $query, int|string $id): Builder => $query->where('priority_id', $id))
            ->when($request->validated('domain'), fn (Builder $query, int|string $id): Builder => $query->where('domain_id', $id))
            ->when($request->validated('creator'), fn (Builder $query, int|string $id): Builder => $query->where('user_id', $id))
            ->when($request->validated('building'), fn (Builder $query, int|string $id): Builder => $query->where('building_id', $id))
            ->when($request->validated('category'), fn (Builder $query, int|string $id): Builder => $query->where('category_id', $id))
            ->when($request->validated('workflow_state'), fn (Builder $query, string $state): Builder => $query->where('workflow_state', $state))
            ->when($request->validated('introduced_from'), fn (Builder $query, string $date): Builder => $query->whereDate('introduced_on', '>=', $date))
            ->when($request->validated('introduced_until'), fn (Builder $query, string $date): Builder => $query->whereDate('introduced_on', '<=', $date));

        $isAssignedToPrivate = $request->ternary('is_assigned_to_private');
        $query->when($isAssignedToPrivate !== null, fn (Builder $query): Builder => $query->where('is_assigned_to_private', $isAssignedToPrivate));

        $isArchived = $request->ternary('is_archived');
        $query->when($isArchived !== null, fn (Builder $query): Builder => $query->where('is_archived', $isArchived));

        match ($request->ternary('postponed')) {
            true => $query->scopes('postponed'),
            false => $query->scopes('notPostponed'),
            null => $query,
        };

        $query->when(
            $request->ternary('awaiting_validation'),
            fn (Builder $query): Builder => $query->scopes(['awaitingValidationBy' => [$user]]),
        );
    }

    /**
     * By default, as in the panel: the highest priority first, then the oldest.
     *
     * @param  Builder<Intervention>  $query
     */
    private function applySort(Builder $query, ?string $sort): void
    {
        $priorityLevel = Priority::query()->select('level')->whereColumn('priorities.id', 'interventions.priority_id');

        if ($sort === null) {
            $query->orderByDesc($priorityLevel)->orderBy('introduced_on')->orderBy('id');

            return;
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = mb_ltrim($sort, '-');

        $query->orderBy($column === 'priority' ? $priorityLevel : $column, $direction)->orderBy('id');
    }
}
