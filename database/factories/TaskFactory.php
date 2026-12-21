<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DayPeriod;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
final class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'task_category_id' => TaskCategory::factory(),
            'user_id' => User::factory(),
            'location' => 'Rue du Parc 12',
            'description' => 'Taille des haies',
            'date' => now()->toDateString(),
            'period' => DayPeriod::Morning,
            'is_eligible' => true,
        ];
    }
}
