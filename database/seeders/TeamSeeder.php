<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Team;
use Illuminate\Database\Seeder;

final class TeamSeeder extends Seeder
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
            Team::query()->updateOrCreate(['name' => $name]);
        }
    }
}
