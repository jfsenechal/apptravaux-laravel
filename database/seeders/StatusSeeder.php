<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Status;
use Illuminate\Database\Seeder;

final class StatusSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['name' => 'Nouveau', 'position' => 1, 'is_initial' => true],
            ['name' => 'En cours', 'position' => 2, 'is_initial' => false],
            ['name' => 'En attente', 'position' => 3, 'is_initial' => false],
            ['name' => 'Clôturé', 'position' => 4, 'is_initial' => false],
        ];

        foreach ($rows as $row) {
            Status::query()->updateOrCreate(['name' => $row['name']], $row);
        }
    }
}
