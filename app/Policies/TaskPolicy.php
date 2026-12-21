<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Employees are the workers signed in to the mobile app: they read their own tasks and report
 * on the eligible ones. Managing tasks is reserved to users.
 */
final class TaskPolicy
{
    public function viewAny(User|Employee $user): bool
    {
        return $user instanceof Employee || $user->canUseTasks();
    }

    public function view(User|Employee $user, Task $task): bool|Response
    {
        if ($user instanceof Employee) {
            return $this->isAssigned($user, $task) ?: Response::denyAsNotFound();
        }

        return $user->canUseTasks();
    }

    public function create(User|Employee $user): bool
    {
        return $user instanceof User && $user->canUseTasks();
    }

    public function update(User|Employee $user, Task $task): bool
    {
        return $user instanceof User
            && ($user->isAdmin() || ($user->canUseTasks() && $task->user_id === $user->id));
    }

    public function delete(User|Employee $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    public function deleteAny(User|Employee $user): bool
    {
        return $user instanceof User && $user->canUseTasks();
    }

    public function giveFeedback(User|Employee $user, Task $task): bool|Response
    {
        if ($user instanceof Employee && ! $this->isAssigned($user, $task)) {
            return Response::denyAsNotFound();
        }

        if ($user instanceof User && ! $this->update($user, $task)) {
            return false;
        }

        return $task->is_eligible ?: Response::deny('Seules les tâches éligibles attendent un retour.');
    }

    private function isAssigned(Employee $employee, Task $task): bool
    {
        return $task->employees->contains($employee);
    }
}
