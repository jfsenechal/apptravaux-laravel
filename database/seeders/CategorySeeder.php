<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

final class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Intervention',
            'Prévention',
        ];

        foreach ($names as $name) {
            Category::query()->updateOrCreate(['name' => $name]);
        }
    }
}
