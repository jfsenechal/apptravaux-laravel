<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;

final class FollowUpPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User $user, FollowUp $followUp): bool
    {
        return $user->can('view', $followUp->intervention);
    }

    public function create(User $user, ?Intervention $intervention = null): bool
    {
        return $intervention instanceof Intervention
            && $user->canCreateInterventions()
            && $user->can('view', $intervention);
    }

    public function update(User $user, FollowUp $followUp): bool
    {
        return $user->isAdmin() || $followUp->user_id === $user->id;
    }

    public function delete(User $user, FollowUp $followUp): bool
    {
        return $this->update($user, $followUp);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
