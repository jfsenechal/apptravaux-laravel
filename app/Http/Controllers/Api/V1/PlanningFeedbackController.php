<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlanningFeedbackRequest;
use App\Http\Resources\PlanningEntryResource;
use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\User;
use App\Services\Planning\PlanningWorkloadService;

/**
 * Workers' feedback on an eligible task: its real duration, the day it was carried out and an optional comment.
 */
final class PlanningFeedbackController extends Controller
{
    public function update(PlanningFeedbackRequest $request, PlanningEntry $planningEntry, PlanningWorkloadService $workload): PlanningEntryResource
    {
        /** @var User|Employee $sender */
        $sender = $request->user();

        $planningEntry->update([
            'date' => $request->validated('date'),
            'duration_minutes' => $request->integer('duration_minutes'),
            'feedback_comment' => $request->validated('feedback_comment'),
            'feedback_employee_id' => $sender instanceof Employee ? $sender->id : null,
        ]);

        $resource = new PlanningEntryResource($planningEntry);

        // The warnings give the reason of the absences: they are not for the workers.
        return $sender instanceof User
            ? $resource->additional(['warnings' => $workload->warningsFor($planningEntry)])
            : $resource;
    }
}
