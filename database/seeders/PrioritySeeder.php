<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Priority;
use Illuminate\Database\Seeder;

final class PrioritySeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['name' => 'Basse', 'level' => 1],
            ['name' => 'Normal', 'level' => 2],
            ['name' => 'Haute', 'level' => 3],
        ];

        foreach ($rows as $row) {
            Priority::query()->updateOrCreate(['name' => $row['name']], $row);
        }
    }
}
