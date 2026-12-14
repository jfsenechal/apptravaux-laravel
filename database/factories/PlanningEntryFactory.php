<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DayPeriod;
use App\Models\PlanningCategory;
use App\Models\PlanningEntry;
use App\Models\Team;
use App\Models\User;
use App\Models\Village;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlanningEntry>
 */
final class PlanningEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'planning_category_id' => PlanningCategory::factory(),
            'user_id' => User::factory(),
            'village_id' => Village::factory(),
            'location_detail' => 'Rue du Parc 12',
            'description' => 'Taille des haies',
            'date' => now()->toDateString(),
            'period' => DayPeriod::Morning,
            'is_eligible' => true,
        ];
    }
}
