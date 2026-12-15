<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\LegacyImportService;
use Database\Seeders\TeamSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('app:import-legacy
    {--files= : Dossier des documents de l\'ancienne application (public/files/interventions)}
    {--purge : Supprime d\'abord interventions, suivis, documents, employés, absences et planning}
    {--force : Ne demande pas de confirmation avant --purge}')]
#[Description('Importe les données de l\'ancienne application (connexion « legacy »)')]
final class ImportLegacyCommand extends Command
{
    public function handle(LegacyImportService $importer): int
    {
        $filesOption = $this->option('files');
        $filesPath = is_string($filesOption) && $filesOption !== '' ? $filesOption : null;

        if ($this->option('purge')) {
            if (! $this->option('force') && ! $this->confirm('Supprimer les interventions, documents, employés et le planning existants ?')) {
                $this->components->warn('Import annulé.');

                return self::FAILURE;
            }

            $importer->purge();
            $this->components->info('Données existantes supprimées.');
        }

        try {
            $this->components->info('Import en cours');
            $result = $importer->run($filesPath);
            // The fixed crews need the imported employees.
            $this->callSilently('db:seed', ['--class' => TeamSeeder::class, '--force' => true]);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Élément', 'Nombre'], collect($result['counts'])
            ->map(fn (int $count, string $label): array => [$label, $count])
            ->values()
            ->all());

        foreach ($result['warnings'] as $warning) {
            $this->components->warn($warning);
        }

        return self::SUCCESS;
    }
}
