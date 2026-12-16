<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Employees are the workers signed in to the mobile app: they read their own tasks and report
 * on the eligible ones. Planning itself is reserved to users.
 */
final class PlanningEntryPolicy
{
    public function viewAny(User|Employee $user): bool
    {
        return $user instanceof Employee || $user->canUsePlanning();
    }

    public function view(User|Employee $user, PlanningEntry $planningEntry): bool|Response
    {
        if ($user instanceof Employee) {
            return $this->isAssigned($user, $planningEntry) ?: Response::denyAsNotFound();
        }

        return $user->canUsePlanning();
    }

    public function create(User|Employee $user): bool
    {
        return $user instanceof User && $user->canUsePlanning();
    }

    public function update(User|Employee $user, PlanningEntry $planningEntry): bool
    {
        return $user instanceof User
            && ($user->isAdmin() || ($user->canUsePlanning() && $planningEntry->user_id === $user->id));
    }

    public function delete(User|Employee $user, PlanningEntry $planningEntry): bool
    {
        return $this->update($user, $planningEntry);
    }

    public function deleteAny(User|Employee $user): bool
    {
        return $user instanceof User && $user->canUsePlanning();
    }

    public function giveFeedback(User|Employee $user, PlanningEntry $planningEntry): bool|Response
    {
        if ($user instanceof Employee && ! $this->isAssigned($user, $planningEntry)) {
            return Response::denyAsNotFound();
        }

        if ($user instanceof User && ! $this->update($user, $planningEntry)) {
            return false;
        }

        return $planningEntry->is_eligible ?: Response::deny('Seules les tâches éligibles attendent un retour.');
    }

    private function isAssigned(Employee $employee, PlanningEntry $planningEntry): bool
    {
        return $planningEntry->employees->contains($employee);
    }
}
