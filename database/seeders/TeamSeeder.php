<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Team;
use Illuminate\Database\Seeder;

final class TeamSeeder extends Seeder
{
    /**
     * Workers who are regularly planned together (planning of June to December 2026).
     *
     * @var array<string, list<array{last_name: string, first_name: string}>>
     */
    private const array CREWS = [
        'Equipe Malcorps - Petit' => [
            ['last_name' => 'MALCORPS', 'first_name' => 'Fabrice'],
            ['last_name' => 'PETIT', 'first_name' => 'Stany'],
        ],
        'Equipe Deveen - Marchal' => [
            ['last_name' => 'DEVEEN', 'first_name' => 'Stéphane'],
            ['last_name' => 'MARCHAL', 'first_name' => 'Sylvain'],
        ],
        'Equipe Lobet - Vangysel' => [
            ['last_name' => 'LOBET', 'first_name' => 'Victor'],
            ['last_name' => 'VANGYSEL', 'first_name' => 'Sébastien'],
        ],
        'Equipe Leroy - Rob' => [
            ['last_name' => 'LEROY', 'first_name' => 'Gilles'],
            ['last_name' => 'ROB', 'first_name' => 'Steve'],
        ],
        'Equipe Heymans - Ludwig' => [
            ['last_name' => 'HEYMANS', 'first_name' => 'François'],
            ['last_name' => 'LUDWIG', 'first_name' => 'Benoit'],
        ],
        'Equipe Demelenne - Dubart - Huet' => [
            ['last_name' => 'DEMELENNE', 'first_name' => 'Fabrice'],
            ['last_name' => 'DUBART', 'first_name' => 'Michael'],
            ['last_name' => 'HUET', 'first_name' => 'Sébastien'],
        ],
        'Equipe Lamote - Quintin' => [
            ['last_name' => 'LAMOTE', 'first_name' => 'Raphaël'],
            ['last_name' => 'QUINTIN', 'first_name' => 'Sébastien'],
        ],
        'Equipe Antoine - Trembloy - Gillard - Wegnez' => [
            ['last_name' => 'ANTOINE', 'first_name' => 'Thomas'],
            ['last_name' => 'TREMBLOY', 'first_name' => 'Hervé'],
            ['last_name' => 'GILLARD', 'first_name' => 'Henri'],
            ['last_name' => 'WEGNEZ', 'first_name' => 'Nicolas'],
        ],
        'Equipe Melon - Nutal' => [
            ['last_name' => 'MELON', 'first_name' => 'Corantin'],
            ['last_name' => 'NUTAL', 'first_name' => 'Mehdi'],
        ],
        'Equipe Piras - Mouton' => [
            ['last_name' => 'PIRAS', 'first_name' => 'Matteo'],
            ['last_name' => 'MOUTON', 'first_name' => 'Daniel'],
        ],
        'Equipe Develter - Diet - Moerenhout' => [
            ['last_name' => 'DEVELTER', 'first_name' => 'Philippe'],
            ['last_name' => 'DIET', 'first_name' => 'Jean-Francois'],
            ['last_name' => 'MOERENHOUT', 'first_name' => 'David'],
        ],
    ];

    public function run(): void
    {
        $names = [
            'Equipe Cadre de vie / Parc et Jardin',
            'Equipe Ouvriers',
            'Equipe Bâtiment - Patrimoine',
            'Equipe Voirie',
            'Equipe Cimetières',
            'Equipe Ateliers (dépôt)',
        ];

        foreach ($names as $name) {
            Team::query()->updateOrCreate(['name' => $name]);
        }

        foreach (self::CREWS as $name => $members) {
            $this->seedCrew($name, $members);
        }
    }

    /**
     * Employees come from the legacy import, so a crew stays empty until they exist.
     * A crew that already has members is left as the users set it up.
     *
     * @param  list<array{last_name: string, first_name: string}>  $members
     */
    private function seedCrew(string $name, array $members): void
    {
        $team = Team::query()->firstOrCreate(['name' => $name]);

        if ($team->employees()->exists()) {
            return;
        }

        foreach ($members as $member) {
            $team->employees()->attach(Employee::query()->where($member)->pluck('id'));
        }
    }
}
