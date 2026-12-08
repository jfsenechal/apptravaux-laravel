<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Exceptions\InvalidWorkflowTransition;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;
use App\Notifications\Interventions\FollowUpAdded;
use App\Notifications\Interventions\InterventionArchived;
use App\Notifications\Interventions\InterventionCreated;
use App\Notifications\Interventions\InterventionDecided;
use App\Notifications\Interventions\InterventionInformationRequested;
use App\Notifications\Interventions\InterventionValidationRequested;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/**
 * Validation workflow of interventions. Every operation authorizes first, then writes, then mails.
 */
final readonly class InterventionWorkflowService
{
    public function __construct(private InterventionRecipientsService $recipients) {}

    public function initialStateFor(User $creator): WorkflowState
    {
        return match ($creator->workflowRole()) {
            Role::Admin => WorkflowState::Published,
            Role::Redacteur, Role::Auteur => WorkflowState::AdminChecking,
            default => WorkflowState::AuteurChecking,
        };
    }

    public function afterCreated(Intervention $intervention, User $creator): void
    {
        match ($creator->workflowRole()) {
            Role::Admin => Notification::send(
                $this->recipients->withRoles(Role::Admin, Role::Redacteur),
                new InterventionCreated($intervention, $creator),
            ),
            Role::Redacteur, Role::Auteur => Notification::send(
                $this->recipients->withRoles(Role::Admin),
                new InterventionValidationRequested($intervention, $creator),
            ),
            Role::Contributeur => Notification::send(
                $this->recipients->withRoles(Role::Auteur),
                new InterventionValidationRequested($intervention, $creator),
            ),
            default => null,
        };
    }

    public function accept(Intervention $intervention, User $actor, ?string $message = null): void
    {
        Gate::forUser($actor)->authorize('accept', $intervention);

        $fromState = $intervention->workflow_state;

        DB::transaction(function () use ($intervention, $actor, $message): void {
            if ($actor->isAdmin()) {
                $this->assertState($intervention, WorkflowState::AuteurChecking, WorkflowState::AdminChecking);
                $intervention->workflow_state = WorkflowState::Published;
                $intervention->validated_on = today();
            } else {
                $this->assertState($intervention, WorkflowState::AuteurChecking);
                $intervention->workflow_state = WorkflowState::AdminChecking;
            }

            $intervention->save();
            $this->recordMessage($intervention, $actor, $message);
        });

        Notification::send(
            $this->recipients->forAcceptance($intervention, $actor),
            new InterventionDecided($intervention, $actor, InterventionDecided::ACCEPTED, $message),
        );

        if (! $actor->isAdmin() && $fromState === WorkflowState::AuteurChecking) {
            Notification::send(
                $this->recipients->withRoles(Role::Admin),
                new InterventionValidationRequested($intervention, $actor),
            );
        }
    }

    public function refuse(Intervention $intervention, User $actor, ?string $message = null): void
    {
        Gate::forUser($actor)->authorize('refuse', $intervention);

        DB::transaction(function () use ($intervention, $actor, $message): void {
            $this->assertState($intervention, WorkflowState::AuteurChecking, WorkflowState::AdminChecking);
            $intervention->workflow_state = WorkflowState::Refused;
            $intervention->save();
            $this->recordMessage($intervention, $actor, $message);
        });

        Notification::send(
            $this->recipients->forRefusal($intervention, $actor),
            new InterventionDecided($intervention, $actor, InterventionDecided::REFUSED, $message),
        );
    }

    public function requestInformation(Intervention $intervention, User $actor, string $message): void
    {
        Gate::forUser($actor)->authorize('requestInformation', $intervention);

        DB::transaction(function () use ($intervention, $actor, $message): void {
            $this->assertState($intervention, WorkflowState::AdminChecking);

            if (in_array($this->recipients->creatorRole($intervention), [Role::Contributeur, Role::Auteur], true)) {
                $intervention->workflow_state = WorkflowState::AuteurChecking;
                $intervention->save();
            }

            $this->recordMessage($intervention, $actor, $message);
        });

        Notification::send(
            $this->recipients->forInformationRequest($intervention),
            new InterventionInformationRequested($intervention, $actor, $message),
        );
    }

    public function postpone(Intervention $intervention, User $actor, CarbonInterface $executionOn, ?string $message = null): void
    {
        Gate::forUser($actor)->authorize('postpone', $intervention);

        DB::transaction(function () use ($intervention, $actor, $executionOn, $message): void {
            $this->assertState($intervention, WorkflowState::AuteurChecking, WorkflowState::AdminChecking);
            $intervention->workflow_state = WorkflowState::Published;
            $intervention->validated_on = today();
            $intervention->execution_on = CarbonImmutable::instance($executionOn)->startOfDay();
            $intervention->save();
            $this->recordMessage($intervention, $actor, $message);
        });

        Notification::send(
            $this->recipients->forAcceptance($intervention, $actor),
            new InterventionDecided($intervention, $actor, InterventionDecided::POSTPONED, $message, $executionOn),
        );
    }

    public function archive(Intervention $intervention, User $actor): void
    {
        Gate::forUser($actor)->authorize('archive', $intervention);

        $intervention->is_archived = true;
        $intervention->workflow_state = WorkflowState::Published;
        $intervention->save();

        Notification::send(
            $this->recipients->withRoles(Role::Admin, Role::Redacteur),
            new InterventionArchived($intervention, $actor),
        );
    }

    public function unarchive(Intervention $intervention, User $actor): void
    {
        Gate::forUser($actor)->authorize('unarchive', $intervention);

        $intervention->is_archived = false;
        $intervention->save();
    }

    public function addFollowUp(Intervention $intervention, User $actor, string $content): FollowUp
    {
        Gate::forUser($actor)->authorize('create', [FollowUp::class, $intervention]);

        $followUp = DB::transaction(function () use ($intervention, $actor, $content): FollowUp {
            $followUp = $intervention->followUps()->create([
                'user_id' => $actor->id,
                'content' => $content,
            ]);

            $intervention->touch();

            return $followUp;
        });

        Notification::send(
            $this->recipients->withRoles(Role::Admin, Role::Redacteur),
            new FollowUpAdded($intervention, $actor),
        );

        return $followUp;
    }

    private function assertState(Intervention $intervention, WorkflowState ...$allowed): void
    {
        if (! in_array($intervention->workflow_state, $allowed, true)) {
            throw new InvalidWorkflowTransition(sprintf(
                'Transition impossible depuis « %s ».',
                $intervention->workflow_state->getLabel(),
            ));
        }
    }

    private function recordMessage(Intervention $intervention, User $actor, ?string $message): void
    {
        $message = mb_trim((string) $message);

        if ($message === '') {
            return;
        }

        $intervention->followUps()->create([
            'user_id' => $actor->id,
            'content' => $message,
        ]);
    }
}
