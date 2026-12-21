<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\TaskCategory;
use Illuminate\Database\Seeder;

final class TaskCategorySeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Cadre de vie / Parc et Jardin',
            'Ouvriers',
            'Bâtiment - Patrimoine',
            'Voirie',
            'Cimetières',
            'Ateliers (dépôt)',
        ];

        foreach ($names as $name) {
            TaskCategory::query()->updateOrCreate(['name' => $name]);
        }
    }
}
