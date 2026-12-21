<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TaskFeedbackRequest;
use App\Http\Resources\TaskResource;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskWorkloadService;

/**
 * Workers' feedback on an eligible task: its real duration, the day it was carried out and an optional comment.
 */
final class TaskFeedbackController extends Controller
{
    public function update(TaskFeedbackRequest $request, Task $task, TaskWorkloadService $workload): TaskResource
    {
        /** @var User|Employee $sender */
        $sender = $request->user();

        $task->update([
            'date' => $request->validated('date'),
            'duration_minutes' => $request->integer('duration_minutes'),
            'feedback_comment' => $request->validated('feedback_comment'),
            'feedback_employee_id' => $sender instanceof Employee ? $sender->id : null,
        ]);

        $resource = new TaskResource($task);

        // The warnings give the reason of the absences: they are not for the workers.
        return $sender instanceof User
            ? $resource->additional(['warnings' => $workload->warningsFor($task)])
            : $resource;
    }
}
