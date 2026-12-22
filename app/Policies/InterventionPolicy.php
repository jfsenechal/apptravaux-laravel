<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\User;

/**
 * Workers signed in to the mobile app (employees) never see the interventions: only users do.
 */
final class InterventionPolicy
{
    public function viewAny(User|Employee $user): bool
    {
        return $user instanceof User && $user->canViewInterventions();
    }

    public function view(User|Employee $user, Intervention $intervention): bool
    {
        return $user instanceof User && Intervention::query()
            ->visibleTo($user)
            ->whereKey($intervention->getKey())
            ->exists();
    }

    public function create(User|Employee $user): bool
    {
        return $user instanceof User && $user->canCreateInterventions();
    }

    public function update(User|Employee $user, Intervention $intervention): bool
    {
        if (! $user instanceof User || ! $user->canCreateInterventions() || ! $this->view($user, $intervention)) {
            return false;
        }

        return $user->hasAnyRole(Role::Admin, Role::Redacteur) || $intervention->isCreatedBy($user);
    }

    public function delete(User|Employee $user, Intervention $intervention): bool
    {
        return $this->update($user, $intervention);
    }

    public function deleteAny(User $user): bool
    {
        return $user->canCreateInterventions();
    }

    public function accept(User $user, Intervention $intervention): bool
    {
        if ($intervention->is_archived) {
            return false;
        }

        return match ($intervention->workflow_state) {
            WorkflowState::AuteurChecking => $user->hasRole(Role::Auteur),
            WorkflowState::AdminChecking => $user->isAdmin(),
            default => false,
        };
    }

    public function refuse(User $user, Intervention $intervention): bool
    {
        return $this->accept($user, $intervention);
    }

    public function requestInformation(User $user, Intervention $intervention): bool
    {
        return $user->isAdmin()
            && ! $intervention->is_archived
            && $intervention->workflow_state === WorkflowState::AdminChecking;
    }

    public function postpone(User $user, Intervention $intervention): bool
    {
        return $user->isAdmin()
            && ! $intervention->is_archived
            && $intervention->workflow_state === WorkflowState::AdminChecking;
    }

    public function archive(User $user, Intervention $intervention): bool
    {
        return $user->hasAnyRole(Role::Admin, Role::Redacteur)
            && ! $intervention->is_archived
            && $intervention->workflow_state !== WorkflowState::Refused;
    }

    public function unarchive(User $user, Intervention $intervention): bool
    {
        return $user->hasAnyRole(Role::Admin, Role::Redacteur) && $intervention->is_archived;
    }
}
