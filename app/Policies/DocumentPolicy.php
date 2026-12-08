<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Document;
use App\Models\Intervention;
use App\Models\User;

final class DocumentPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(User $user, Document $document): bool
    {
        return $user->can('view', $document->intervention);
    }

    public function create(User $user, ?Intervention $intervention = null): bool
    {
        return $intervention instanceof Intervention
            && $user->canCreateInterventions()
            && $user->can('view', $intervention);
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->isAdmin()
            || $document->user_id === $user->id
            || $user->can('update', $document->intervention);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
