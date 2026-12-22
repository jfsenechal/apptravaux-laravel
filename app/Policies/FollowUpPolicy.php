<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Employee;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;

final class FollowUpPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User|Employee $user, FollowUp $followUp): bool
    {
        return $user instanceof User && $user->can('view', $followUp->intervention);
    }

    public function create(User|Employee $user, ?Intervention $intervention = null): bool
    {
        return $user instanceof User
            && $intervention instanceof Intervention
            && $user->canCreateInterventions()
            && $user->can('view', $intervention);
    }

    public function update(User|Employee $user, FollowUp $followUp): bool
    {
        return $user instanceof User && ($user->isAdmin() || $followUp->user_id === $user->id);
    }

    public function delete(User|Employee $user, FollowUp $followUp): bool
    {
        return $this->update($user, $followUp);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
