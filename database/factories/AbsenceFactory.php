<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Absence;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Absence>
 */
final class AbsenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'reason' => 'Congé',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->toDateString(),
        ];
    }
}
