<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * Who is signed in to the mobile app: a worker (shared code or PIN) or a user (password).
 *
 * @property User|Employee $resource
 */
final class AccountResource extends JsonResource
{
    /**
     * @return array{type: string, id: int, name: string, can_manage_planning: bool}
     */
    public function toArray(Request $request): array
    {
        $isWorker = $this->resource instanceof Employee;

        return [
            'type' => $isWorker ? 'worker' : 'user',
            'id' => $this->resource->id,
            'name' => $isWorker ? $this->resource->full_name : $this->resource->name,
            'can_manage_planning' => Gate::forUser($this->resource)->allows('create', PlanningEntry::class),
        ];
    }
}
