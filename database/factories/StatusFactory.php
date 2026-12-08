<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Status;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Status>
 */
final class StatusFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'position' => 0,
            'is_initial' => false,
        ];
    }

    public function initial(): static
    {
        return $this->state(fn (): array => ['is_initial' => true]);
    }
}
