<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

final class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Enseignement',
            'Espace Parents Enfants',
            'Crèches',
            'Coccinelles',
            'Ecole des devoirs',
        ];

        foreach ($names as $name) {
            Service::query()->updateOrCreate(['name' => $name]);
        }
    }
}
