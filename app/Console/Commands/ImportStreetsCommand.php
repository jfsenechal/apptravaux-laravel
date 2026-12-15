<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\IcarStreetImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use RuntimeException;

#[Signature('app:import-streets')]
#[Description('Vide la table des rues et la remplit depuis ICAR (Service public de Wallonie)')]
final class ImportStreetsCommand extends Command
{
    public function handle(IcarStreetImportService $importer): int
    {
        try {
            $count = $importer->run();
        } catch (HttpClientException|RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$count} rues importées.");

        return self::SUCCESS;
    }
}
