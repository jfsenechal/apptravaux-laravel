<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Building;
use Illuminate\Database\Seeder;

final class BuildingSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['name' => 'Ecoles', 'color' => '#ff8000'],
            ['name' => 'Administratif', 'color' => '#ffff80'],
            ['name' => 'Crêches', 'color' => '#ff80c0'],
            ['name' => 'Sports', 'color' => '#800000'],
            ['name' => 'Eglises', 'color' => '#00ff40'],
            ['name' => 'Divers', 'color' => null],
            ['name' => 'Ecole de On', 'color' => '#ff8000'],
            ['name' => 'Ecole de Hargimont', 'color' => '#ff8000'],
            ['name' => 'Ecole de Waha', 'color' => '#ff8000'],
            ['name' => 'Ecole de Hollogne', 'color' => '#ff8000'],
            ['name' => 'Ecole de Aye', 'color' => '#ff8000'],
            ['name' => 'Ecole de Humain', 'color' => '#ff8000'],
            ['name' => 'Crèche des Zoulous', 'color' => '#ff80c0'],
            ['name' => 'Crèche de Marloie', 'color' => '#ff80c0'],
            ['name' => 'Crèche de Aye', 'color' => '#ff80c0'],
            ['name' => 'Halte accueil', 'color' => '#ff80c0'],
            ['name' => 'Complexe Saint-François', 'color' => '#ffff00'],
            ['name' => 'Co-accueil de On', 'color' => '#ff80c0'],
            ['name' => 'Crèche la marm\'Aye', 'color' => '#ff80c0'],
            ['name' => 'voiries', 'color' => '#408080'],
            ['name' => 'cimetières', 'color' => '#808080'],
            ['name' => 'sécurité routière', 'color' => '#8000ff'],
            ['name' => 'Salles de village', 'color' => '#3a1a74'],
        ];

        foreach ($rows as $row) {
            Building::query()->updateOrCreate(['name' => $row['name']], $row);
        }
    }
}
