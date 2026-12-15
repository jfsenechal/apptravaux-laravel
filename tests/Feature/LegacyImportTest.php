<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\PlanningCategory;
use App\Models\PlanningEntry;
use App\Models\Team;
use App\Models\User;
use App\Models\Village;
use App\Services\LegacyImportService;
use Database\Seeders\TeamSeeder;
use Database\Seeders\VillageSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;

/**
 * Builds a minimal copy of the legacy Symfony schema on an in-memory SQLite "legacy" connection.
 */
function createLegacySchema(): void
{
    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('legacy');
    $schema = Schema::connection('legacy');

    foreach (['etat', 'priorite', 'categorie', 'domaine', 'service'] as $table) {
        $schema->create($table, function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('intitule');
        });
    }
    $schema->create('batiment', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->string('intitule');
        $table->string('color')->nullable();
    });
    $schema->create('village', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->string('nom');
    });
    $schema->create('category_planning', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->string('name');
    });
    $schema->create('horaire', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->string('nom');
    });
    $schema->create('users', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->string('username');
        $table->string('email');
        $table->string('password');
        $table->text('roles');
        $table->string('nom');
        $table->string('prenom');
        $table->boolean('notification');
    });
    $schema->create('fos_group', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->text('roles');
    });
    $schema->create('fos_user_group', function (Blueprint $table): void {
        $table->integer('user_id');
        $table->integer('group_id');
    });
    $schema->create('intervention', function (Blueprint $table): void {
        $table->integer('id')->primary();
        foreach (['etat_id', 'priorite_id', 'categorie_id'] as $column) {
            $table->integer($column);
        }
        foreach (['domaine_id', 'batiment_id', 'service_id'] as $column) {
            $table->integer($column)->nullable();
        }
        $table->string('intitule');
        $table->boolean('transmis')->default(false);
        $table->date('date_introduction');
        foreach (['date_rappel', 'soumis_le', 'date_solution', 'date_validation', 'date_execution'] as $column) {
            $table->date($column)->nullable();
        }
        foreach (['descriptif', 'affectation', 'solution'] as $column) {
            $table->text($column)->nullable();
        }
        $table->boolean('archive')->default(false);
        $table->double('cout_main')->nullable();
        $table->double('cout_materiel')->nullable();
        $table->string('user_add');
        $table->string('current_place')->nullable();
        $table->boolean('affecte_prive')->default(false);
        $table->boolean('need_visit')->default(false);
        $table->dateTime('created_at')->nullable();
        $table->dateTime('updated_at')->nullable();
    });
    $schema->create('suivis', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->integer('intervention_id');
        $table->text('descriptif');
        $table->string('user_add');
        $table->dateTime('created_at')->nullable();
        $table->dateTime('updated_at')->nullable();
    });
    $schema->create('document', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->integer('intervention_id');
        $table->string('file_name');
        $table->string('mime');
        $table->dateTime('created_at')->nullable();
        $table->dateTime('updated_at')->nullable();
    });
    $schema->create('employe', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->string('nom');
        $table->string('prenom');
    });
    $schema->create('employe_category_planning', function (Blueprint $table): void {
        $table->integer('employe_id');
        $table->integer('category_planning_id');
    });
    $schema->create('absence', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->integer('employe_id');
        $table->string('raison');
        $table->date('date_begin');
        $table->date('date_end');
    });
    $schema->create('intervention_planning', function (Blueprint $table): void {
        $table->integer('id')->primary();
        $table->integer('category_id');
        $table->integer('horaire_id')->nullable();
        $table->text('description');
        $table->string('user_add');
        $table->string('lieu');
        $table->text('dates');
        $table->dateTime('created_at')->nullable();
        $table->dateTime('updated_at')->nullable();
    });
    $schema->create('intervention_planning_employe', function (Blueprint $table): void {
        $table->integer('intervention_planning_id');
        $table->integer('employe_id');
    });
}

function seedLegacyData(): void
{
    $legacy = DB::connection('legacy');

    $legacy->table('etat')->insert([['id' => 1, 'intitule' => 'Nouveau'], ['id' => 4, 'intitule' => 'Clôturé']]);
    $legacy->table('priorite')->insert([['id' => 1, 'intitule' => 'Normal']]);
    $legacy->table('categorie')->insert([['id' => 3, 'intitule' => 'Intervention']]);
    $legacy->table('domaine')->insert([['id' => 4, 'intitule' => 'Bâtiment']]);
    $legacy->table('service')->insert([['id' => 1, 'intitule' => 'Enseignement']]);
    $legacy->table('batiment')->insert([['id' => 3, 'intitule' => 'Ecoles', 'color' => '#ff8000']]);
    $legacy->table('village')->insert([['id' => 19, 'nom' => 'Marloie']]);
    $legacy->table('category_planning')->insert([['id' => 6, 'name' => 'Voirie']]);
    $legacy->table('horaire')->insert([['id' => 1, 'nom' => '7h00-9h00'], ['id' => 33, 'nom' => '06h00 - 12h00']]);

    $legacy->table('fos_group')->insert([
        ['id' => 100, 'roles' => serialize(['ROLE_TRAVAUX_REDACTEUR', 'ROLE_TRAVAUX', 'ROLE_TRAVAUX_ADD', 'ROLE_TRAVAUX_PLANNING'])],
        ['id' => 103, 'roles' => serialize(['ROLE_TRAVAUX_AVALOIR'])],
    ]);
    $legacy->table('users')->insert([
        ['id' => 3, 'username' => 'vroquet', 'email' => 'vroquet@example.test', 'password' => '$2y$13$abcdefghijklmnopqrstuuJz1D0qPUkFL7l4Q0sZ7fEtnmgu3yJXi', 'roles' => 'a:0:{}', 'nom' => 'Roquet', 'prenom' => 'Vincent', 'notification' => 0],
        ['id' => 4, 'username' => 'argon', 'email' => 'argon@example.test', 'password' => '$argon2id$v=19$m=65536,t=4,p=1$xyz', 'roles' => 'a:0:{}', 'nom' => 'Argon', 'prenom' => 'Ada', 'notification' => 1],
    ]);
    $legacy->table('fos_user_group')->insert([['user_id' => 3, 'group_id' => 100], ['user_id' => 4, 'group_id' => 103]]);

    $legacy->table('intervention')->insert([
        ['id' => 3380, 'etat_id' => 4, 'priorite_id' => 1, 'categorie_id' => 3, 'domaine_id' => 4, 'batiment_id' => 3, 'service_id' => 1, 'intitule' => 'Entretien jardin', 'date_introduction' => '2017-06-14', 'descriptif' => 'Tondre la pelouse', 'archive' => 1, 'cout_main' => 12.5, 'user_add' => 'vroquet', 'current_place' => 'published', 'created_at' => '2016-04-20 12:01:27', 'updated_at' => '2025-04-09 11:37:20'],
        ['id' => 7000, 'etat_id' => 1, 'priorite_id' => 1, 'categorie_id' => 3, 'domaine_id' => null, 'batiment_id' => null, 'service_id' => null, 'intitule' => 'Fuite', 'date_introduction' => '2025-01-10', 'descriptif' => null, 'archive' => 0, 'cout_main' => null, 'user_add' => 'jfoulon', 'current_place' => 'auteur_checking', 'created_at' => null, 'updated_at' => null],
    ]);
    $legacy->table('suivis')->insert([
        ['id' => 583, 'intervention_id' => 3380, 'descriptif' => 'Accepté', 'user_add' => 'vroquet', 'created_at' => '2016-04-22 15:04:01', 'updated_at' => '2016-04-22 15:04:01'],
    ]);
    $legacy->table('document')->insert([
        ['id' => 203, 'intervention_id' => 3380, 'file_name' => '572252a644ece_arbre.JPG', 'mime' => 'image/jpeg', 'created_at' => null, 'updated_at' => '2016-04-28 20:12:54'],
        ['id' => 204, 'intervention_id' => 3380, 'file_name' => '572252a644ecf_absent.pdf', 'mime' => 'application/pdf', 'created_at' => null, 'updated_at' => '2016-04-28 20:12:54'],
    ]);

    $legacy->table('employe')->insert([['id' => 2, 'nom' => 'ANTOINE', 'prenom' => 'Thomas']]);
    $legacy->table('employe_category_planning')->insert([['employe_id' => 2, 'category_planning_id' => 6]]);
    $legacy->table('absence')->insert([['id' => 9, 'employe_id' => 2, 'raison' => 'maladie', 'date_begin' => '2024-02-14', 'date_end' => '2024-02-16']]);

    $legacy->table('intervention_planning')->insert([
        ['id' => 2, 'category_id' => 6, 'horaire_id' => 33, 'description' => 'Taille des arbustes', 'user_add' => 'vroquet', 'lieu' => 'Place de la Fraternité à Marloie', 'dates' => '["2023-03-30","2023-03-29","2023-03-29"]', 'created_at' => '2023-03-30 07:53:18', 'updated_at' => null],
        ['id' => 3, 'category_id' => 6, 'horaire_id' => null, 'description' => 'Désherbage', 'user_add' => 'vroquet', 'lieu' => 'ensemble de la commune', 'dates' => '["2023-03-29"]', 'created_at' => null, 'updated_at' => null],
        ['id' => 4, 'category_id' => 6, 'horaire_id' => 1, 'description' => 'Sans date', 'user_add' => 'vroquet', 'lieu' => 'Aye', 'dates' => '[]', 'created_at' => null, 'updated_at' => null],
    ]);
    $legacy->table('intervention_planning_employe')->insert([['intervention_planning_id' => 2, 'employe_id' => 2]]);
}

beforeEach(function () {
    $this->seed([VillageSeeder::class, TeamSeeder::class]);
    createLegacySchema();
    seedLegacyData();
    Storage::fake('local');
    Notification::fake();

    $this->filesPath = sys_get_temp_dir().'/legacy-files-'.uniqid();
    mkdir($this->filesPath.'/3380', recursive: true);
    file_put_contents($this->filesPath.'/3380/572252a644ece_arbre.JPG', 'jpeg-bytes');
});

afterEach(function () {
    @unlink($this->filesPath.'/3380/572252a644ece_arbre.JPG');
    @rmdir($this->filesPath.'/3380');
    @rmdir($this->filesPath);
});

it('imports users with their mapped roles and keeps only bcrypt passwords', function () {
    artisan('app:import-legacy', ['--files' => $this->filesPath])->assertSuccessful();

    $redacteur = User::query()->where('username', 'vroquet')->sole();
    expect($redacteur->roles->all())->toBe([Role::Redacteur, Role::Planning])
        ->and($redacteur->name)->toBe('Vincent Roquet')
        ->and($redacteur->notify_by_email)->toBeFalse()
        ->and($redacteur->getAuthPassword())->toStartWith('$2y$');

    $avaloirOnly = User::query()->where('username', 'argon')->sole();
    expect($avaloirOnly->roles)->toBeEmpty()
        ->and($avaloirOnly->getAuthPassword())->toBeNull();

    $formerAuthor = User::query()->where('username', 'jfoulon')->sole();
    expect($formerAuthor->roles)->toBeEmpty()
        ->and($formerAuthor->email)->toBe('jfoulon@legacy.invalid')
        ->and($formerAuthor->canAccessPanel(filament()->getDefaultPanel()))->toBeFalse();
});

it('imports interventions with their legacy ids, lookups, state and follow-ups', function () {
    artisan('app:import-legacy', ['--files' => $this->filesPath])->assertSuccessful();

    $archived = Intervention::query()->with(['status', 'priority', 'domain', 'building', 'service', 'creator', 'followUps.author'])->findOrFail(3380);
    expect($archived->status->name)->toBe('Clôturé')
        ->and($archived->priority->name)->toBe('Normal')
        ->and($archived->domain->name)->toBe('Bâtiment')
        ->and($archived->building->name)->toBe('Ecoles')
        ->and($archived->service->name)->toBe('Enseignement')
        ->and($archived->creator->username)->toBe('vroquet')
        ->and($archived->workflow_state)->toBe(WorkflowState::Published)
        ->and($archived->is_archived)->toBeTrue()
        ->and((float) $archived->labour_cost)->toBe(12.5)
        ->and($archived->created_at->format('Y-m-d H:i:s'))->toBe('2016-04-20 12:01:27')
        ->and($archived->followUps)->toHaveCount(1)
        ->and($archived->followUps->first()->content)->toBe('Accepté');

    $pending = Intervention::query()->findOrFail(7000);
    expect($pending->workflow_state)->toBe(WorkflowState::AuteurChecking)
        ->and($pending->description)->toBe('')
        ->and($pending->created_at->format('Y-m-d'))->toBe('2025-01-10');

    Notification::assertNothingSent();
});

it('copies existing document files and reports the missing ones', function () {
    artisan('app:import-legacy', ['--files' => $this->filesPath])
        ->expectsOutputToContain('1 document(s) ignoré(s)')
        ->assertSuccessful();

    $document = Document::query()->sole();
    expect($document->id)->toBe(203)
        ->and($document->original_name)->toBe('arbre.JPG')
        ->and($document->file_path)->toBe('interventions/3380/572252a644ece_arbre.JPG')
        ->and($document->size)->toBe(10)
        ->and($document->uploader->username)->toBe('vroquet');
    Storage::disk('local')->assertExists('interventions/3380/572252a644ece_arbre.JPG');
});

it('skips documents when no files folder is given', function () {
    artisan('app:import-legacy')
        ->expectsOutputToContain('Documents non importés')
        ->assertSuccessful();

    expect(Document::query()->count())->toBe(0)
        ->and(Intervention::query()->count())->toBe(2);
});

it('imports employees, teams, absences and planning entries', function () {
    artisan('app:import-legacy')->assertSuccessful();

    $entry = PlanningEntry::query()->with(['employees', 'team', 'village'])->findOrFail(2);
    expect($entry->team->name)->toBe('Equipe Voirie')
        ->and($entry->village->name)->toBe('Marloie')
        ->and($entry->location_detail)->toBe('Place de la Fraternité à Marloie')
        ->and($entry->period)->toBe(DayPeriod::Morning)
        ->and($entry->is_eligible)->toBe((bool) $entry->team->default_eligible)
        ->and($entry->date->toDateString())->toBe('2023-03-29')
        ->and($entry->employees->pluck('last_name')->all())->toBe(['ANTOINE'])
        ->and($entry->employees->first()->teams->pluck('name')->sort()->values()->all())->toBe(['Equipe Antoine - Trembloy - Gillard - Wegnez', 'Equipe Voirie'])
        ->and($entry->employees->first()->absences()->sole()->reason)->toBe('maladie');

    expect(Team::query()->count())->toBe(17);

    $generic = PlanningEntry::query()->with('village')->findOrFail(3);
    expect($generic->village->name)->toBe(LegacyImportService::DEFAULT_VILLAGE)
        ->and($generic->period)->toBe(DayPeriod::FullDay);

    $secondDay = PlanningEntry::query()->with('employees')->where('description', 'Taille des arbustes')->whereKeyNot(2)->sole();
    expect($secondDay->id)->not->toBe(2)
        ->and($secondDay->date->toDateString())->toBe('2023-03-30')
        ->and($secondDay->period)->toBe(DayPeriod::Morning)
        ->and($secondDay->employees->pluck('last_name')->all())->toBe(['ANTOINE']);

    expect(PlanningEntry::query()->where('description', 'Sans date')->exists())->toBeFalse();
});

it('links planning entries to the planning category of the same name', function () {
    $category = PlanningCategory::factory()->create(['name' => 'Cimetières']);
    DB::connection('legacy')->table('category_planning')->insert(['id' => 7, 'name' => 'Cimetières']);
    DB::connection('legacy')->table('intervention_planning')->where('id', 2)->update(['category_id' => 7]);

    artisan('app:import-legacy')->assertSuccessful();

    expect(PlanningEntry::query()->where('description', 'Taille des arbustes')->pluck('planning_category_id')->all())->toBe([$category->id, $category->id])
        ->and(PlanningEntry::query()->findOrFail(3)->planning_category_id)->toBeNull();
});

it('fills the fixed crews once their workers are imported, also after a purge', function () {
    DB::connection('legacy')->table('employe')->insert([
        ['id' => 24, 'nom' => 'MALCORPS', 'prenom' => 'Fabrice'],
        ['id' => 86, 'nom' => 'PETIT', 'prenom' => 'Stany'],
    ]);
    $crew = Team::query()->where('name', 'Equipe Malcorps - Petit')->sole();
    expect($crew->employees()->count())->toBe(0);

    artisan('app:import-legacy')->assertSuccessful();
    expect($crew->employees()->pluck('employees.id')->sort()->values()->all())->toBe([24, 86]);

    artisan('app:import-legacy', ['--purge' => true, '--force' => true])->assertSuccessful();
    expect($crew->employees()->count())->toBe(2);
});

it('keeps the members users gave to a crew when seeding again', function () {
    $crew = Team::query()->where('name', 'Equipe Malcorps - Petit')->sole();
    Employee::factory()->create(['last_name' => 'MALCORPS', 'first_name' => 'Fabrice']);
    $other = Employee::factory()->create();
    $crew->employees()->attach($other);

    $this->seed(TeamSeeder::class);

    expect($crew->employees()->pluck('employees.id')->all())->toBe([$other->id]);
});

it('refuses to run twice unless purged', function () {
    artisan('app:import-legacy')->assertSuccessful();

    artisan('app:import-legacy')
        ->expectsOutputToContain('--purge')
        ->assertFailed();

    artisan('app:import-legacy', ['--purge' => true, '--force' => true])->assertSuccessful();

    expect(Intervention::query()->count())->toBe(2)
        ->and(User::query()->where('username', 'vroquet')->count())->toBe(1);
});

it('guesses the village named in a free-text location', function (string $location, ?string $expected) {
    $villages = Village::query()->pluck('id', 'name')->all();

    $id = LegacyImportService::guessVillage($location, $villages);

    expect($id === null ? null : array_search($id, $villages, true))->toBe($expected);
})->with([
    ['Marloie ( dépôt)', 'Marloie'],
    ['Aye - Hargimont', 'Aye'],
    ['Marche et villages', 'Marche-en-Famenne'],
    ['Grimbiemont, rue du Moulin', 'Grimbiémont'],
    ['On', 'On'],
    ['on verra sur place', null],
    ['ensemble de la commune', null],
]);

it('parses legacy time slot labels', function (?string $label, ?array $expected) {
    expect(LegacyImportService::parseTimeRange($label))->toBe($expected);
})->with([
    ['7h00-9h00', ['07:00:00', '09:00:00']],
    ['06h00 - 12h00', ['06:00:00', '12:00:00']],
    ['12h45-16h00', ['12:45:00', '16:00:00']],
    ['journée', null],
    [null, null],
]);
