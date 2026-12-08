<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WorkflowState;
use App\Models\Category;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Intervention>
 */
final class InterventionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => Category::factory(),
            'status_id' => Status::factory(),
            'priority_id' => Priority::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'workflow_state' => WorkflowState::Published,
            'introduced_on' => now()->toDateString(),
            'is_archived' => false,
            'is_assigned_to_private' => false,
        ];
    }

    public function inState(WorkflowState $workflowState): static
    {
        return $this->state(fn (): array => ['workflow_state' => $workflowState]);
    }
}
