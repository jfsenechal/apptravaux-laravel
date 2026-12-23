<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:reset-demo')]
#[Description('Vide la base de démo et la remplit de données fictives (APP_ENV=demo)')]
final class ResetDemoCommand extends Command
{
    /**
     * Without .env.demo, Laravel falls back on .env and its real database: both the environment
     * and the database are checked before anything is deleted.
     */
    public function handle(): int
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        if (! app()->environment('demo') || $connection->getDriverName() !== 'sqlite' || basename($database) !== 'demo.sqlite') {
            $this->components->error("Refusé : « {$database} » n’est pas la base de démo. Lancez APP_ENV=demo php artisan app:reset-demo, avec un fichier .env.demo.");

            return self::FAILURE;
        }

        if (! file_exists($database)) {
            touch($database);
        }

        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        $today = CarbonImmutable::today();

        $this->table(['Pour le tournage', 'Valeur'], [
            ['Compte web', DemoSeeder::USERNAME.' / '.DemoSeeder::PASSWORD],
            ['Code des ouvriers (Android)', (string) config('app.worker_access_code')],
            ['Ouvrier à choisir sur Android', 'DELCOURT Marc'],
            ['Jour libre pour créer la tâche', DemoSeeder::freeDay($today)->format('d/m/Y')],
            ['Jour du chevauchement et de l’absence', DemoSeeder::workdayAfter($today)->format('d/m/Y')],
        ]);

        return self::SUCCESS;
    }
}
