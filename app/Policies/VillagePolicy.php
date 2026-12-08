<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class VillagePolicy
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
        return $user->isAdmin();
    }

    public function update(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
