<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SaveFollowUpRequest;
use App\Http\Resources\FollowUpResource;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;
use App\Services\InterventionWorkflowService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The follow-ups of an intervention, newest first, as in the panel.
 */
final class InterventionFollowUpController extends Controller
{
    public function __construct(private readonly InterventionWorkflowService $workflow) {}

    public function index(Intervention $intervention): AnonymousResourceCollection
    {
        Gate::authorize('view', $intervention);

        return FollowUpResource::collection(
            $intervention->followUps()->with('author')->latest()->latest('id')->get(),
        );
    }

    /**
     * Goes through the workflow, like the panel: the intervention is touched and admins and redacteurs get a mail.
     */
    public function store(SaveFollowUpRequest $request, Intervention $intervention): FollowUpResource
    {
        /** @var User $user */
        $user = $request->user();

        $followUp = $this->workflow->addFollowUp($intervention, $user, $request->string('content')->toString());

        return new FollowUpResource($followUp->load('author'));
    }

    public function update(SaveFollowUpRequest $request, Intervention $intervention, FollowUp $followUp): FollowUpResource
    {
        $followUp->update(['content' => $request->string('content')->toString()]);

        return new FollowUpResource($followUp->load('author'));
    }

    public function destroy(Intervention $intervention, FollowUp $followUp): Response
    {
        Gate::authorize('view', $intervention);
        Gate::authorize('delete', $followUp);

        $followUp->delete();

        return response()->noContent();
    }
}
