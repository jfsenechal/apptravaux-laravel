<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Street;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Street>
 */
final class StreetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'icar_id' => fake()->unique()->numberBetween(1, 9_999_999),
            'name' => 'Rue '.fake()->unique()->lastName(),
            'village' => 'Aye',
        ];
    }
}
