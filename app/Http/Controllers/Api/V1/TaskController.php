<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListTasksRequest;
use App\Http\Requests\Api\SaveTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Services\Tasks\TaskService;
use App\Services\Tasks\TaskWorkloadService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class TaskController extends Controller
{
    public function __construct(
        private readonly TaskService $entries,
        private readonly TaskWorkloadService $workload,
    ) {}

    public function index(ListTasksRequest $request): AnonymousResourceCollection
    {
        $entries = Task::query()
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

        return TaskResource::collection($entries);
    }

    public function show(Task $task): TaskResource
    {
        Gate::authorize('view', $task);

        return new TaskResource($task);
    }

    public function store(SaveTaskRequest $request): TaskResource
    {
        $entry = $this->entries->save(
            new Task(['user_id' => $request->user()->id]),
            $request->entryAttributes(),
            $request->employeeIds(),
        );

        return $this->withWarnings($entry);
    }

    public function update(SaveTaskRequest $request, Task $task): TaskResource
    {
        return $this->withWarnings(
            $this->entries->save($task, $request->entryAttributes(), $request->employeeIds()),
        );
    }

    public function destroy(Task $task): Response
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return response()->noContent();
    }

    private function withWarnings(Task $entry): TaskResource
    {
        return (new TaskResource($entry))->additional(['warnings' => $this->workload->warningsFor($entry)]);
    }
}
