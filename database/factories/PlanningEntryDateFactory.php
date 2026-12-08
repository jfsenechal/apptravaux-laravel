<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PlanningEntry;
use App\Models\PlanningEntryDate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlanningEntryDate>
 */
final class PlanningEntryDateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'planning_entry_id' => PlanningEntry::factory(),
            'date' => now()->toDateString(),
        ];
    }
}
