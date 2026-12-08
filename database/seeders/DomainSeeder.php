<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Domain;
use Illuminate\Database\Seeder;

final class DomainSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Bâtiment',
            'Voirie',
            'Cadre de vie',
            'Parc et jardin',
            'Maintenance',
            'Festivités',
            'Travaux Cimetières',
            'Forêt',
            'Divers',
            'Electricien',
            'Menuisier/ardoisier',
            'chauffage/sanitaire',
            'Marquages routiers',
            'Mobilité/signalisation',
            'peinture',
            'Petites Réparations',
            'aires de jeux',
            'maçon',
        ];

        foreach ($names as $name) {
            Domain::query()->updateOrCreate(['name' => $name]);
        }
    }
}
