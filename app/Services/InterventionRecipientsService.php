<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Models\Intervention;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Resolves mail recipients for intervention workflow events (legacy Mailer rules).
 */
final class InterventionRecipientsService
{
    /**
     * @return Collection<int, User>
     */
    public function withRoles(Role ...$roles): Collection
    {
        return collect($roles)
            ->flatMap(fn (Role $role): Collection => User::query()->withRole($role)->notifiable()->get())
            ->unique('id')
            ->values();
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    public function withCreator(Collection $users, Intervention $intervention): Collection
    {
        $creator = $intervention->creator;

        if ($creator instanceof User && $creator->notify_by_email) {
            $users = $users->push($creator);
        }

        return $users->unique('id')->values();
    }

    public function creatorRole(Intervention $intervention): ?Role
    {
        return $intervention->creator?->workflowRole();
    }

    /**
     * @return Collection<int, User>
     */
    public function forAcceptance(Intervention $intervention, WorkflowState $fromState): Collection
    {
        if ($fromState === WorkflowState::AdminChecking) {
            $roles = [Role::Admin, Role::Redacteur];

            if ($this->creatorRole($intervention) === Role::Contributeur) {
                $roles[] = Role::Auteur;
            }

            return $this->withCreator($this->withRoles(...$roles), $intervention);
        }

        return $this->withCreator($this->withRoles(Role::Auteur), $intervention);
    }

    /**
     * @return Collection<int, User>
     */
    public function forRefusal(Intervention $intervention, WorkflowState $fromState): Collection
    {
        if ($fromState === WorkflowState::AdminChecking) {
            $roles = [Role::Admin, Role::Auteur];

            if ($this->creatorRole($intervention) !== Role::Contributeur) {
                $roles[] = Role::Redacteur;
            }

            return $this->withCreator($this->withRoles(...$roles), $intervention);
        }

        return $this->withCreator($this->withRoles(Role::Auteur), $intervention);
    }

    /**
     * @return Collection<int, User>
     */
    public function forInformationRequest(Intervention $intervention): Collection
    {
        $roles = in_array($this->creatorRole($intervention), [Role::Contributeur, Role::Auteur], true) ? [Role::Auteur] : [];

        return $this->withCreator($this->withRoles(...$roles), $intervention);
    }
}
