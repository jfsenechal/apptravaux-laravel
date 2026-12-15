<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DayPeriod;
use App\Enums\Role;
use App\Enums\WorkflowState;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

/**
 * Copies the legacy Symfony "apptravaux" database into the new schema.
 *
 * Reads only from the `legacy` connection and writes with the query builder, so no model
 * events, notifications or form validation run. Legacy ids are kept for interventions,
 * follow-ups, documents, employees, absences and planning entries; users are matched by
 * username and lookup rows by name.
 */
final class LegacyImportService
{
    public const string LEGACY_CONNECTION = 'legacy';

    public const string DEFAULT_VILLAGE = 'Marche-en-Famenne';

    /** Teams are named after the legacy planning categories with this prefix (see TeamSeeder). */
    public const string TEAM_NAME_PREFIX = 'Equipe ';

    public const string DEFAULT_STARTS_AT = '07:00:00';

    public const string DEFAULT_ENDS_AT = '16:00:00';

    /**
     * Legacy Symfony roles (from fos_group.roles and users.roles) mapped to the new roles.
     *
     * @var array<string, Role>
     */
    private const array ROLE_MAP = [
        'ROLE_TRAVAUX_ADMIN' => Role::Admin,
        'ROLE_TRAVAUX_REDACTEUR' => Role::Redacteur,
        'ROLE_TRAVAUX_AUTEUR' => Role::Auteur,
        'ROLE_TRAVAUX_CONTRIBUTEUR' => Role::Contributeur,
        'ROLE_TRAVAUX_LECTEUR' => Role::Lecteur,
        'ROLE_TRAVAUX_PLANNING' => Role::Planning,
    ];

    /**
     * Tables emptied by purge(), children first.
     *
     * @var list<string>
     */
    private const array IMPORTED_TABLES = [
        'employee_planning_entry',
        'planning_entries',
        'documents',
        'follow_ups',
        'interventions',
        'absences',
        'employee_team',
        'employees',
    ];

    private const int CHUNK = 500;

    /** @var array<string, int> legacy username (lower case) => new user id */
    private array $userIds = [];

    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<string> */
    private array $warnings = [];

    /**
     * Parses a legacy "horaire" label such as "7h00-9h00" or "06h00 - 12h00".
     *
     * @return array{0: string, 1: string}|null
     */
    public static function parseTimeRange(?string $label): ?array
    {
        if ($label === null || preg_match('/(\d{1,2})\s*h\s*(\d{2})?\s*-\s*(\d{1,2})\s*h\s*(\d{2})?/i', $label, $matches) !== 1) {
            return null;
        }

        $startsAt = sprintf('%02d:%02d:00', (int) $matches[1], (int) ($matches[2] ?: 0));
        $endsAt = sprintf('%02d:%02d:00', (int) $matches[3], (int) (($matches[4] ?? '') ?: 0));

        return $startsAt < $endsAt ? [$startsAt, $endsAt] : null;
    }

    /**
     * Finds the village named in a free-text legacy location ("Marloie (dépôt)" → Marloie).
     * The earliest mention wins; "Marche" alone means Marche-en-Famenne.
     *
     * @param  array<string, int>  $villages  village name => id
     */
    public static function guessVillage(string $location, array $villages): ?int
    {
        $haystack = Str::lower(Str::ascii($location));
        $best = null;
        $bestPosition = PHP_INT_MAX;

        $candidates = $villages;
        if (isset($villages[self::DEFAULT_VILLAGE])) {
            $candidates['Marche'] = $villages[self::DEFAULT_VILLAGE];
        }

        foreach ($candidates as $name => $id) {
            if (mb_strlen($name) <= 2) {
                // Short names such as "On" are only trusted with their capital letter.
                $found = preg_match('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/u', $location, $matches, PREG_OFFSET_CAPTURE);
            } else {
                $needle = Str::lower(Str::ascii($name));
                $found = preg_match('/(?<![a-z0-9])'.preg_quote($needle, '/').'(?![a-z0-9])/', $haystack, $matches, PREG_OFFSET_CAPTURE);
            }

            if ($found !== 1) {
                continue;
            }

            $position = $matches[0][1];
            if ($position < $bestPosition || ($position === $bestPosition && $best !== null && mb_strlen($name) > mb_strlen($best[0]))) {
                $best = [$name, $id];
                $bestPosition = $position;
            }
        }

        return $best[1] ?? null;
    }

    /**
     * @return array{counts: array<string, int>, warnings: list<string>}
     */
    public function run(?string $filesPath): array
    {
        $this->userIds = [];
        $this->counts = [];
        $this->warnings = [];

        if ($this->hasImportedData()) {
            throw new RuntimeException('Des interventions, employés ou tâches de planning existent déjà : relancez avec --purge pour les remplacer.');
        }

        if ($filesPath !== null && ! is_dir($filesPath)) {
            throw new RuntimeException("Dossier des documents introuvable : {$filesPath}");
        }

        DB::transaction(function () use ($filesPath): void {
            $this->importUsers();

            $statuses = $this->lookup('etat', 'statuses', fn (stdClass $row, int $index): array => ['position' => $index + 1, 'is_initial' => false]);
            $priorities = $this->lookup('priorite', 'priorities', fn (stdClass $row, int $index): array => ['level' => $index + 1]);
            $categories = $this->lookup('categorie', 'categories');
            $domains = $this->lookup('domaine', 'domains');
            $services = $this->lookup('service', 'services');
            $buildings = $this->lookup('batiment', 'buildings', fn (stdClass $row): array => ['color' => $this->color($row->color ?? null)]);
            $teams = $this->lookup('category_planning', 'teams', fn (): array => ['default_eligible' => false], 'name', self::TEAM_NAME_PREFIX);
            $this->lookup('village', 'villages', nameColumn: 'nom');

            $this->importInterventions($statuses, $priorities, $categories, $domains, $buildings, $services);
            $this->importFollowUps();
            $this->importDocuments($filesPath);
            $this->importEmployees($teams);
            $this->importPlanning($teams);
        });

        return ['counts' => $this->counts, 'warnings' => $this->warnings];
    }

    public function hasImportedData(): bool
    {
        return DB::table('interventions')->exists()
            || DB::table('employees')->exists()
            || DB::table('planning_entries')->exists();
    }

    /**
     * Empties every table the import fills (users and lookup lists are kept) and the stored documents.
     */
    public function purge(): void
    {
        DB::transaction(function (): void {
            foreach (self::IMPORTED_TABLES as $table) {
                DB::table($table)->delete();
            }
        });

        Storage::disk('local')->deleteDirectory('interventions');
    }

    private function legacy(): ConnectionInterface
    {
        return DB::connection(self::LEGACY_CONNECTION);
    }

    private function count(string $key, int $by = 1): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $by;
    }

    private function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    private function importUsers(): void
    {
        $groupRoles = $this->legacy()->table('fos_group')->pluck('roles', 'id')
            ->map(fn (string $roles): array => $this->unserializeRoles($roles));

        $userGroups = $this->legacy()->table('fos_user_group')->get()->groupBy('user_id');

        $existing = DB::table('users')->get(['id', 'username', 'email']);
        $idsByUsername = $existing->mapWithKeys(fn (stdClass $user): array => [Str::lower($user->username) => (int) $user->id])->all();
        $takenEmails = $existing->mapWithKeys(fn (stdClass $user): array => [Str::lower($user->email) => true])->all();

        foreach ($this->legacy()->table('users')->orderBy('id')->get() as $legacyUser) {
            $key = Str::lower($legacyUser->username);

            if (isset($idsByUsername[$key])) {
                $this->userIds[$key] = $idsByUsername[$key];
                $this->count('Utilisateurs déjà présents');

                continue;
            }

            $legacyRoles = $this->unserializeRoles($legacyUser->roles);
            foreach ($userGroups->get($legacyUser->id, collect()) as $membership) {
                $legacyRoles = [...$legacyRoles, ...$groupRoles->get($membership->group_id, [])];
            }

            $email = Str::lower(mb_trim((string) $legacyUser->email));
            if ($email === '' || isset($takenEmails[$email])) {
                $email = $this->placeholderEmail($legacyUser->username);
            }
            $takenEmails[$email] = true;

            $hash = (string) $legacyUser->password;
            $isBcrypt = preg_match('/^\$2[aby]\$/', $hash) === 1;
            if (! $isBcrypt) {
                $this->warn("Utilisateur {$legacyUser->username} : mot de passe non bcrypt ignoré (connexion par l'annuaire ou nouveau mot de passe).");
            }

            $this->userIds[$key] = DB::table('users')->insertGetId([
                'username' => $legacyUser->username,
                'name' => mb_trim("{$legacyUser->prenom} {$legacyUser->nom}") ?: $legacyUser->username,
                'email' => $email,
                'roles' => json_encode($this->mapRoles($legacyRoles), JSON_THROW_ON_ERROR),
                'notify_by_email' => (bool) $legacyUser->notification,
                'password' => $isBcrypt ? $hash : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->count('Utilisateurs importés');
        }
    }

    /**
     * Resolves a legacy "user_add" username, creating a role-less account (no panel access)
     * for authors who are no longer in the legacy users table.
     */
    private function userId(string $username): int
    {
        $username = mb_trim($username) ?: 'inconnu';
        $key = Str::lower($username);

        if (isset($this->userIds[$key])) {
            return $this->userIds[$key];
        }

        $existingId = DB::table('users')->whereRaw('lower(username) = ?', [$key])->value('id');
        if ($existingId !== null) {
            return $this->userIds[$key] = (int) $existingId;
        }

        $this->count('Auteurs historiques créés (sans accès)');

        return $this->userIds[$key] = DB::table('users')->insertGetId([
            'username' => $username,
            'name' => $username,
            'email' => $this->placeholderEmail($username),
            'roles' => '[]',
            'notify_by_email' => false,
            'password' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function placeholderEmail(string $username): string
    {
        $email = Str::slug($username, '.').'@legacy.invalid';
        $suffix = 1;

        while (DB::table('users')->where('email', $email)->exists()) {
            $email = Str::slug($username, '.').'.'.++$suffix.'@legacy.invalid';
        }

        return $email;
    }

    /**
     * @return list<string>
     */
    private function unserializeRoles(?string $serialized): array
    {
        if ($serialized === null || $serialized === '') {
            return [];
        }

        $roles = @unserialize($serialized, ['allowed_classes' => false]);

        return is_array($roles) ? array_values(array_filter($roles, is_string(...))) : [];
    }

    /**
     * @param  list<string>  $legacyRoles
     * @return list<string>
     */
    private function mapRoles(array $legacyRoles): array
    {
        return collect($legacyRoles)
            ->map(fn (string $role): ?Role => self::ROLE_MAP[$role] ?? null)
            ->filter()
            ->unique()
            ->sortBy(fn (Role $role): int|false => array_search($role, Role::cases(), true))
            ->map(fn (Role $role): string => $role->value)
            ->values()
            ->all();
    }

    /**
     * Maps a legacy lookup table to the new one by name, creating rows that do not exist yet.
     *
     * @param  (callable(stdClass, int): array<string, mixed>)|null  $defaults
     * @return array<int, int> legacy id => new id
     */
    private function lookup(string $legacyTable, string $table, ?callable $defaults = null, string $nameColumn = 'intitule', string $namePrefix = ''): array
    {
        $existing = DB::table($table)->pluck('id', 'name')
            ->mapWithKeys(fn (mixed $id, string $name): array => [Str::lower($name) => (int) $id]);

        $map = [];
        foreach ($this->legacy()->table($legacyTable)->orderBy('id')->get()->values() as $index => $row) {
            $name = $namePrefix.mb_trim((string) $row->{$nameColumn});
            $id = $existing->get(Str::lower($name));

            if ($id === null) {
                $id = DB::table($table)->insertGetId([
                    'name' => $name,
                    ...($defaults === null ? [] : $defaults($row, $index)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $existing->put(Str::lower($name), $id);
                $this->warn("Paramètre ajouté dans {$table} : « {$name} ».");
            }

            $map[(int) $row->id] = (int) $id;
        }

        return $map;
    }

    private function color(?string $color): ?string
    {
        return $color !== null && preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? $color : null;
    }

    /**
     * @param  array<int, int>  $statuses
     * @param  array<int, int>  $priorities
     * @param  array<int, int>  $categories
     * @param  array<int, int>  $domains
     * @param  array<int, int>  $buildings
     * @param  array<int, int>  $services
     */
    private function importInterventions(array $statuses, array $priorities, array $categories, array $domains, array $buildings, array $services): void
    {
        $states = array_map(fn (WorkflowState $state): string => $state->value, WorkflowState::cases());

        $this->legacy()->table('intervention')->orderBy('id')->chunk(self::CHUNK, function (Collection $rows) use ($states, $statuses, $priorities, $categories, $domains, $buildings, $services): void {
            DB::table('interventions')->insert($rows->map(fn (stdClass $row): array => [
                'id' => $row->id,
                'user_id' => $this->userId($row->user_add),
                'category_id' => $categories[$row->categorie_id],
                'status_id' => $statuses[$row->etat_id],
                'priority_id' => $priorities[$row->priorite_id],
                'domain_id' => $domains[$row->domaine_id] ?? null,
                'building_id' => $buildings[$row->batiment_id] ?? null,
                'service_id' => $services[$row->service_id] ?? null,
                'title' => Str::limit(mb_trim($row->intitule), 252),
                'description' => (string) $row->descriptif,
                'assignment' => $row->affectation,
                'solution' => $row->solution,
                'workflow_state' => in_array($row->current_place, $states, true) ? $row->current_place : WorkflowState::Published->value,
                'introduced_on' => $row->date_introduction,
                'reminder_on' => $row->date_rappel,
                'submitted_on' => $row->soumis_le,
                'solved_on' => $row->date_solution,
                'validated_on' => $row->date_validation,
                'execution_on' => $row->date_execution,
                'labour_cost' => $row->cout_main,
                'material_cost' => $row->cout_materiel,
                'is_transmitted' => (bool) $row->transmis,
                'is_assigned_to_private' => (bool) $row->affecte_prive,
                'needs_visit' => (bool) $row->need_visit,
                'is_archived' => (bool) $row->archive,
                'created_at' => $row->created_at ?? $row->date_introduction,
                'updated_at' => $row->updated_at ?? $row->created_at ?? $row->date_introduction,
            ])->all());

            $this->count('Interventions', $rows->count());
        });
    }

    private function importFollowUps(): void
    {
        $this->legacy()->table('suivis')->orderBy('id')->chunk(self::CHUNK, function (Collection $rows): void {
            DB::table('follow_ups')->insert($rows->map(fn (stdClass $row): array => [
                'id' => $row->id,
                'intervention_id' => $row->intervention_id,
                'user_id' => $this->userId($row->user_add),
                'content' => $row->descriptif,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at ?? $row->created_at,
            ])->all());

            $this->count('Suivis', $rows->count());
        });
    }

    /**
     * Copies `{filesPath}/{intervention id}/{file}` to the local disk at `interventions/{id}/{file}`.
     */
    private function importDocuments(?string $filesPath): void
    {
        if ($filesPath === null) {
            $this->warn('Documents non importés : indiquez le dossier des fichiers avec --files.');

            return;
        }

        $disk = Storage::disk('local');
        $authors = DB::table('interventions')->pluck('user_id', 'id');
        $missing = 0;

        foreach ($this->legacy()->table('document')->orderBy('id')->cursor() as $row) {
            $source = mb_rtrim($filesPath, '/').'/'.$row->intervention_id.'/'.$row->file_name;

            if (! is_file($source)) {
                $missing++;

                continue;
            }

            $path = 'interventions/'.$row->intervention_id.'/'.$row->file_name;
            $stream = fopen($source, 'rb');
            $disk->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            DB::table('documents')->insert([
                'id' => $row->id,
                'intervention_id' => $row->intervention_id,
                'user_id' => $authors[$row->intervention_id],
                'file_path' => $path,
                'original_name' => preg_replace('/^[0-9a-f]{13}_/', '', $row->file_name) ?: $row->file_name,
                'mime_type' => $row->mime ?: 'application/octet-stream',
                'size' => (int) filesize($source),
                'created_at' => $row->created_at ?? $row->updated_at,
                'updated_at' => $row->updated_at ?? $row->created_at,
            ]);

            $this->count('Documents');
        }

        if ($missing > 0) {
            $this->warn("{$missing} document(s) ignoré(s) : fichier absent du dossier {$filesPath}.");
        }
    }

    /**
     * @param  array<int, int>  $teams
     */
    private function importEmployees(array $teams): void
    {
        foreach ($this->legacy()->table('employe')->orderBy('id')->get() as $row) {
            DB::table('employees')->insert([
                'id' => $row->id,
                'last_name' => mb_trim($row->nom),
                'first_name' => mb_trim($row->prenom),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->count('Employés');
        }

        $memberships = $this->legacy()->table('employe_category_planning')->get()
            ->map(fn (stdClass $row): array => ['employee_id' => $row->employe_id, 'team_id' => $teams[$row->category_planning_id]])
            ->all();
        DB::table('employee_team')->insert($memberships);

        $this->legacy()->table('absence')->orderBy('id')->chunk(self::CHUNK, function (Collection $rows): void {
            DB::table('absences')->insert($rows->map(fn (stdClass $row): array => [
                'id' => $row->id,
                'employee_id' => $row->employe_id,
                'reason' => $row->raison,
                'starts_on' => $row->date_begin,
                'ends_on' => max($row->date_begin, $row->date_end),
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());

            $this->count('Absences', $rows->count());
        });
    }

    /**
     * @param  array<int, int>  $teams
     */
    private function importPlanning(array $teams): void
    {
        $villages = DB::table('villages')->pluck('id', 'name')->map(fn (mixed $id): int => (int) $id)->all();
        $defaultVillageId = $villages[self::DEFAULT_VILLAGE]
            ?? throw new RuntimeException('Le village « '.self::DEFAULT_VILLAGE.' » est requis (lancez les seeders).');
        $planningCategories = $this->planningCategories();
        $eligibleByTeam = DB::table('teams')->pluck('default_eligible', 'id');
        $timeRanges = $this->legacy()->table('horaire')->pluck('nom', 'id')
            ->map(fn (string $label): ?array => self::parseTimeRange($label));

        /**
         * Legacy entries with several dates become one entry per date: the first date keeps the
         * legacy id, the others are inserted once every legacy id is taken.
         *
         * @var list<array{entry: array<string, mixed>, employee_ids: list<int>}>
         */
        $extraDays = [];

        $this->legacy()->table('intervention_planning')->orderBy('id')->chunk(self::CHUNK, function (Collection $rows) use ($teams, $planningCategories, $villages, $defaultVillageId, $eligibleByTeam, $timeRanges, &$extraDays): void {
            $employees = $this->legacy()->table('intervention_planning_employe')
                ->whereIn('intervention_planning_id', $rows->pluck('id'))
                ->get()
                ->groupBy('intervention_planning_id');

            $entries = [];
            $pivots = [];

            foreach ($rows as $row) {
                $entryDates = $this->planningDates($row->dates);
                if ($entryDates === []) {
                    $this->count('Tâches de planning ignorées (sans date)');

                    continue;
                }

                $location = mb_trim((string) $row->lieu);
                $villageId = self::guessVillage($location, $villages);
                if ($villageId === null) {
                    $villageId = $defaultVillageId;
                    $this->count('Tâches de planning au village par défaut');
                }

                $timeRange = $row->horaire_id === null ? null : $timeRanges->get($row->horaire_id);
                if ($timeRange === null) {
                    $this->count('Tâches de planning à l\'horaire par défaut');
                }

                $teamId = $teams[$row->category_id];
                $entry = [
                    'id' => $row->id,
                    'team_id' => $teamId,
                    'planning_category_id' => $planningCategories[$row->category_id] ?? null,
                    'user_id' => $this->userId($row->user_add),
                    'village_id' => $villageId,
                    'building_id' => null,
                    'location_detail' => Str::limit($location !== '' ? $location : self::DEFAULT_VILLAGE, 252),
                    'description' => $row->description,
                    'date' => $entryDates[0],
                    'period' => DayPeriod::fromTimeRange($timeRange[0] ?? self::DEFAULT_STARTS_AT, $timeRange[1] ?? self::DEFAULT_ENDS_AT)->value,
                    'is_eligible' => (bool) $eligibleByTeam[$teamId],
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at ?? $row->created_at,
                ];
                $entries[] = $entry;

                if ($entry['planning_category_id'] === null) {
                    $this->count('Tâches de planning sans catégorie');
                }

                $employeeIds = $employees->get($row->id, collect())->map(fn (object $assignment): int => (int) $assignment->employe_id)->all();
                foreach ($employeeIds as $employeeId) {
                    $pivots[] = ['planning_entry_id' => $row->id, 'employee_id' => $employeeId];
                }

                foreach (array_slice($entryDates, 1) as $date) {
                    $extraDays[] = ['entry' => [...Arr::except($entry, 'id'), 'date' => $date], 'employee_ids' => $employeeIds];
                }
            }

            DB::table('planning_entries')->insert($entries);
            foreach (array_chunk($pivots, 1000) as $chunk) {
                DB::table('employee_planning_entry')->insert($chunk);
            }

            $this->count('Tâches de planning', count($entries));
        });

        foreach ($extraDays as $extraDay) {
            $entryId = DB::table('planning_entries')->insertGetId($extraDay['entry']);
            DB::table('employee_planning_entry')->insert(array_map(
                fn (int $employeeId): array => ['planning_entry_id' => $entryId, 'employee_id' => $employeeId],
                $extraDay['employee_ids'],
            ));
        }

        $this->count('Tâches de planning (jours supplémentaires d\'une tâche à plusieurs dates)', count($extraDays));
    }

    /**
     * Legacy planning categories became teams; those that also exist as a planning category are matched by name.
     *
     * @return array<int, int> legacy category_planning id => planning category id
     */
    private function planningCategories(): array
    {
        $idsByName = DB::table('planning_categories')->pluck('id', 'name')
            ->mapWithKeys(fn (mixed $id, string $name): array => [Str::lower($name) => (int) $id]);

        return $this->legacy()->table('category_planning')->pluck('name', 'id')
            ->map(fn (string $name): ?int => $idsByName->get(Str::lower(mb_trim($name))))
            ->filter()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function planningDates(?string $json): array
    {
        $decoded = json_decode((string) $json, true);
        if (! is_array($decoded)) {
            return [];
        }

        return collect($decoded)
            ->filter(fn (mixed $date): bool => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
