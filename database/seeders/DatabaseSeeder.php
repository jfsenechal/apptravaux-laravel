<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => config('app.default_user.name'),
                'email' => config('app.default_user.email'),
                'password' => bcrypt(config('app.default_user.password')),
                'roles' => [Role::Admin],
            ],
        );

        $this->call([
            StatusSeeder::class,
            PrioritySeeder::class,
            CategorySeeder::class,
            DomainSeeder::class,
            ServiceSeeder::class,
            BuildingSeeder::class,
            VillageSeeder::class,
            TeamSeeder::class,
            PlanningCategorySeeder::class,
        ]);
    }
}
