<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Village;
use Illuminate\Database\Seeder;

final class VillageSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Aye',
            'Champlon',
            'Grimbiémont',
            'Hargimont',
            'Hollogne',
            'Humain',
            'Lignières',
            'Marche-en-Famenne',
            'Marloie',
            'On',
            'Roy',
            'Verdenne',
            'Waha',
        ];

        foreach ($names as $name) {
            Village::query()->updateOrCreate(['name' => $name]);
        }
    }
}
