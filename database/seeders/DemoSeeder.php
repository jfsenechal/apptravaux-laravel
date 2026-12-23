<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DayPeriod;
use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Models\Building;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\Street;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Fictitious data to film or show the application, planned around the current day.
 * Run it with `app:reset-demo`, on the separate demo database.
 */
final class DemoSeeder extends Seeder
{
    public const string USERNAME = 'demo';

    public const string PASSWORD = 'demo-travaux';

    /** Fixed public holidays (month-day): nothing is planned on them. */
    private const array HOLIDAYS = ['01-01', '05-01', '07-21', '08-15', '11-01', '11-11', '12-25'];

    /**
     * @var array<string, array{category: string, eligible: bool, workers: list<array{string, string}>}>
     */
    private const array TEAMS = [
        'Voirie' => [
            'category' => 'Voirie',
            'eligible' => true,
            'workers' => [['DELCOURT', 'Marc'], ['FONTAINE', 'Julien'], ['RENSON', 'Karim'], ['WILMART', 'Sophie']],
        ],
        'Bâtiments' => [
            'category' => 'Bâtiment - Patrimoine',
            'eligible' => true,
            'workers' => [['BAUDOUX', 'Éric'], ['COLLARD', 'Nadia'], ['HUBERTY', 'Thomas']],
        ],
        'Espaces verts' => [
            'category' => 'Cadre de vie / Parc et Jardin',
            'eligible' => false,
            'workers' => [['GOFFIN', 'Laura'], ['JADOT', 'Pierre'], ['SERVAIS', 'Denis']],
        ],
    ];

    /**
     * Description, location, period and eligibility of the usual tasks of each team.
     *
     * @var array<string, list<array{string, string, DayPeriod, bool}>>
     */
    private const array USUAL_TASKS = [
        'Voirie' => [
            ['Remplacement de bordures abîmées', 'Rue du Moulin (Aye) 14', DayPeriod::FullDay, true],
            ['Réfection du trottoir', 'Rue des Tilleuls (Marloie) 3', DayPeriod::Morning, true],
            ['Nettoyage des avaloirs', 'Marloie', DayPeriod::Afternoon, false],
            ['Pose de pavés devant l’école', 'Ecole de Waha', DayPeriod::FullDay, true],
            ['Rebouchage de nids-de-poule', 'Rue de la Fontaine (Humain)', DayPeriod::Morning, true],
            ['Livraison de barrières', 'Marche-en-Famenne', DayPeriod::Afternoon, false],
        ],
        'Bâtiments' => [
            ['Peinture du local des accueillantes', 'Crèche de Marloie', DayPeriod::FullDay, true],
            ['Remplacement de deux châssis', 'Ecole de Aye', DayPeriod::Morning, true],
            ['Réparation de la toiture du préau', 'Ecole de Hargimont', DayPeriod::FullDay, true],
            ['Remplacement de robinets', 'Halte accueil', DayPeriod::Afternoon, true],
            ['Montage de cloisons', 'Salles de village', DayPeriod::FullDay, true],
        ],
        'Espaces verts' => [
            ['Taille des haies', 'cimetières', DayPeriod::Morning, false],
            ['Entretien des parterres', 'Marche-en-Famenne', DayPeriod::FullDay, false],
            ['Ramassage des feuilles', 'Waha', DayPeriod::Afternoon, false],
            ['Contrôle de la plaine de jeux', 'Rue des Tilleuls (Marloie)', DayPeriod::Morning, false],
        ],
    ];

    /** @var list<string> */
    private const array COMMENTS = [
        'Travail terminé.',
        'Terminé, chantier nettoyé.',
        'Il reste un raccord à faire au printemps.',
        'Matériel manquant le matin, fini dans les temps.',
    ];

    private User $planner;

    private CarbonImmutable $today;

    private CarbonImmutable $nextWorkday;

    /** @var array<string, Team> */
    private array $teams = [];

    /** @var array<string, TaskCategory> */
    private array $categories = [];

    /** @var array<string, Employee> */
    private array $workers = [];

    /**
     * The day left free for the Voirie team, to film the creation of a task.
     */
    public static function freeDay(CarbonImmutable $today): CarbonImmutable
    {
        return self::workdayAfter(self::workdayAfter($today));
    }

    public static function workdayAfter(CarbonImmutable $date): CarbonImmutable
    {
        do {
            $date = $date->addDay();
        } while (! self::isWorkday($date));

        return $date;
    }

    public function run(): void
    {
        if (Employee::query()->exists() || Task::query()->exists() || Intervention::query()->exists()) {
            throw new RuntimeException('Les données de démo ne s’installent que sur une base vide.');
        }

        $this->today = CarbonImmutable::today();
        $this->nextWorkday = $this->workdayAfter($this->today);

        // TeamSeeder is left out on purpose: it holds the names of real workers.
        $this->call([
            StatusSeeder::class,
            PrioritySeeder::class,
            CategorySeeder::class,
            DomainSeeder::class,
            ServiceSeeder::class,
            BuildingSeeder::class,
            VillageSeeder::class,
            TaskCategorySeeder::class,
        ]);

        $this->planner = User::query()->create([
            'username' => self::USERNAME,
            'name' => 'Camille Dumont',
            'email' => 'demo@example.com',
            'password' => self::PASSWORD,
            'roles' => [Role::Admin],
        ]);

        $this->seedStreets();
        $this->seedTeams();
        $this->seedAbsences();
        $interventions = $this->seedInterventions();
        $this->seedUsualTasks();
        $this->seedScenarioTasks($interventions);
    }

    private static function isWorkday(CarbonImmutable $date): bool
    {
        return $date->isWeekday() && ! in_array($date->format('m-d'), self::HOLIDAYS, true);
    }

    private function seedStreets(): void
    {
        $streets = [
            ['Rue du Moulin', 'Aye'],
            ['Rue des Tilleuls', 'Marloie'],
            ['Rue de la Fontaine', 'Humain'],
            ['Rue du Vieux Pont', 'Hargimont'],
        ];

        foreach ($streets as $index => [$name, $village]) {
            Street::query()->create(['icar_id' => $index + 1, 'name' => $name, 'village' => $village]);
        }
    }

    private function seedTeams(): void
    {
        foreach (self::TEAMS as $name => $definition) {
            $team = Team::query()->create(['name' => $name, 'default_eligible' => $definition['eligible']]);

            foreach ($definition['workers'] as [$lastName, $firstName]) {
                $this->workers[$lastName] = $team->employees()->create([
                    'last_name' => $lastName,
                    'first_name' => $firstName,
                ]);
            }

            $this->teams[$name] = $team->load('employees');
            $this->categories[$name] = TaskCategory::query()->where('name', $definition['category'])->firstOrFail();
        }
    }

    private function seedAbsences(): void
    {
        $this->workers['JADOT']->absences()->create([
            'reason' => 'Congé',
            'starts_on' => $this->nextWorkday,
            'ends_on' => $this->nextWorkday->addDays(6),
        ]);

        $training = $this->today->subMonth()->startOfMonth()->addDays(9);

        $this->workers['COLLARD']->absences()->create([
            'reason' => 'Formation',
            'starts_on' => $training,
            'ends_on' => $training->addDays(2),
        ]);
    }

    /**
     * @return Collection<int, Intervention>
     */
    private function seedInterventions(): Collection
    {
        $rows = [
            ['Nids-de-poule rue du Moulin', 'Plusieurs trous se sont formés à hauteur du n° 20.', 'Voirie', 'voiries', 'Haute'],
            ['Fuite au plafond de la classe de 3e', 'De l’eau coule près de la fenêtre quand il pleut.', 'Bâtiment', 'Ecole de Hargimont', 'Haute'],
            ['Porte d’entrée qui ferme mal', 'La porte frotte sur le sol et reste ouverte.', 'Menuisier/ardoisier', 'Crèche de Marloie', 'Normal'],
            ['Banc cassé à la plaine de jeux', 'Une latte est cassée, risque de blessure.', 'aires de jeux', 'Divers', 'Normal'],
            ['Trottoir affaissé rue des Tilleuls', 'Le trottoir s’est affaissé devant le n° 3.', 'Voirie', 'voiries', 'Normal'],
            ['Haie trop haute au cimetière', 'La haie cache la vue à la sortie du parking.', 'Travaux Cimetières', 'cimetières', 'Basse'],
        ];

        $categoryId = Category::query()->where('name', 'Intervention')->value('id');
        $statusId = Status::query()->where('name', 'En cours')->value('id');

        return collect($rows)->map(fn (array $row, int $index): Intervention => Intervention::query()->create([
            'user_id' => $this->planner->id,
            'category_id' => $categoryId,
            'status_id' => $statusId,
            'priority_id' => Priority::query()->where('name', $row[4])->value('id'),
            'domain_id' => Domain::query()->where('name', $row[2])->value('id'),
            'building_id' => Building::query()->where('name', $row[3])->value('id'),
            'title' => $row[0],
            'description' => $row[1],
            'workflow_state' => WorkflowState::Published,
            'introduced_on' => $this->today->subDays(20 - $index * 3),
        ]));
    }

    /**
     * Fills the calendar from the previous month to the end of the next one, except the days
     * kept for the scenario.
     */
    private function seedUsualTasks(): void
    {
        $lastDay = $this->today->addMonthNoOverflow()->endOfMonth()->startOfDay();
        $date = $this->today->subMonthNoOverflow()->startOfMonth();
        $freeDay = self::freeDay($this->today);
        $positions = array_fill_keys(array_keys(self::TEAMS), 0);

        for (; $date->lessThanOrEqualTo($lastDay); $date = $date->addDay()) {
            if (! self::isWorkday($date) || $date->equalTo($this->today) || $date->equalTo($this->nextWorkday)) {
                continue;
            }

            foreach (self::USUAL_TASKS as $team => $tasks) {
                if ($team === 'Voirie' && $date->equalTo($freeDay)) {
                    continue;
                }

                [$description, $location, $period, $isEligible] = $tasks[$positions[$team] % count($tasks)];
                $isReported = $isEligible && $date->lessThan($this->today) && ! $this->awaitsFeedback($team, $date);

                $this->createTask($team, $date, $period, $description, $location, $isEligible, $isReported ? [
                    'duration_minutes' => $period->plannedMinutes() - 15 * ($positions[$team] % 4),
                    'feedback_comment' => self::COMMENTS[$positions[$team] % count(self::COMMENTS)],
                ] : []);

                $positions[$team]++;
            }
        }
    }

    /**
     * Only the Bâtiments team is late, so the filmed worker has a single feedback to send.
     */
    private function awaitsFeedback(string $team, CarbonImmutable $date): bool
    {
        return $team === 'Bâtiments' && $date->greaterThanOrEqualTo($this->today->subDays(7));
    }

    /**
     * @param  Collection<int, Intervention>  $interventions
     */
    private function seedScenarioTasks(Collection $interventions): void
    {
        // The task reported from the phone.
        $this->createTask('Voirie', $this->today, DayPeriod::Morning, 'Réparation des nids-de-poule', 'Rue du Moulin (Aye) 20', true)
            ->interventions()->attach($interventions->firstOrFail());
        $this->createTask('Voirie', $this->today, DayPeriod::Afternoon, 'Rangement du dépôt', 'Marche-en-Famenne', false);
        $this->createTask('Bâtiments', $this->today, DayPeriod::FullDay, 'Réparation du plafond de la classe', 'Ecole de Hargimont', true);

        // Six hours are already reported: one more half-day goes over nine hours.
        $this->createTask('Espaces verts', $this->today, DayPeriod::Morning, 'Abattage d’un arbre dangereux', 'Waha', true, [
            'duration_minutes' => 360,
            'feedback_comment' => 'Arbre évacué, terrain nettoyé.',
        ]);

        // Busy in the morning, free in the afternoon: shows the overlap.
        $this->createTask('Bâtiments', $this->nextWorkday, DayPeriod::Morning, 'Réglage de la porte d’entrée', 'Crèche de Marloie', true);
        $this->createTask('Voirie', $this->nextWorkday, DayPeriod::FullDay, 'Réfection du trottoir', 'Rue des Tilleuls (Marloie) 3', true);
        $this->createTask('Espaces verts', $this->nextWorkday, DayPeriod::Morning, 'Taille des haies', 'cimetières', false);
    }

    /**
     * @param  array{duration_minutes?: int, feedback_comment?: string}  $feedback
     */
    private function createTask(
        string $team,
        CarbonImmutable $date,
        DayPeriod $period,
        string $description,
        string $location,
        bool $isEligible,
        array $feedback = [],
    ): Task {
        $workers = $this->teams[$team]->employees
            ->reject(fn (Employee $worker): bool => $worker->isAbsentOn($date))
            ->values();

        $task = Task::query()->create([
            'team_id' => $this->teams[$team]->id,
            'task_category_id' => $this->categories[$team]->id,
            'user_id' => $this->planner->id,
            'date' => $date,
            'period' => $period,
            'description' => $description,
            'location' => $location,
            'is_eligible' => $isEligible,
            'feedback_employee_id' => $feedback === [] ? null : $workers->firstOrFail()->id,
            'created_at' => $date->subWeek()->min(now()),
            ...$feedback,
        ]);

        $task->employees()->attach($workers);

        return $task;
    }
}
