<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FollowUp>
 */
final class FollowUpFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'intervention_id' => Intervention::factory(),
            'user_id' => User::factory(),
            'content' => fake()->sentence(),
        ];
    }
}
