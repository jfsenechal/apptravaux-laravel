<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class EmployeePolicy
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

    public function update(User $user): bool
    {
        return $user->canUsePlanning();
    }

    public function delete(User $user): bool
    {
        return $user->canUsePlanning();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canUsePlanning();
    }
}
