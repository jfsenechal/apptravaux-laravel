<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PlanningEntry;
use App\Models\User;

final class PlanningEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canUsePlanning();
    }

    public function view(User $user): bool
    {
        return $user->canUsePlanning();
    }

    public function create(User $user): bool
    {
        return $user->canUsePlanning();
    }

    public function update(User $user, PlanningEntry $planningEntry): bool
    {
        return $user->isAdmin() || ($user->canUsePlanning() && $planningEntry->user_id === $user->id);
    }

    public function delete(User $user, PlanningEntry $planningEntry): bool
    {
        return $this->update($user, $planningEntry);
    }

    public function deleteAny(User $user): bool
    {
        return $user->canUsePlanning();
    }
}
