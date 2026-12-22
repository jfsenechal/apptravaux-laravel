<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Employee;
use App\Models\Intervention;
use App\Models\Task;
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
     * @return array{type: string, id: int, name: string, can_manage_tasks: bool, can_view_interventions: bool, can_create_interventions: bool}
     */
    public function toArray(Request $request): array
    {
        $isWorker = $this->resource instanceof Employee;

        return [
            'type' => $isWorker ? 'worker' : 'user',
            'id' => $this->resource->id,
            'name' => $isWorker ? $this->resource->full_name : $this->resource->name,
            'can_manage_tasks' => Gate::forUser($this->resource)->allows('create', Task::class),
            'can_view_interventions' => Gate::forUser($this->resource)->allows('viewAny', Intervention::class),
            'can_create_interventions' => Gate::forUser($this->resource)->allows('create', Intervention::class),
        ];
    }
}
