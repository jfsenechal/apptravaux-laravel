<?php

declare(strict_types=1);

use App\Filament\Resources\Buildings\BuildingResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Domains\DomainResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Filament\Resources\Employees\RelationManagers\AbsencesRelationManager;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Filament\Resources\PlanningCategories\Pages\ManagePlanningCategories;
use App\Filament\Resources\PlanningCategories\PlanningCategoryResource;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Filament\Resources\Priorities\PriorityResource;
use App\Filament\Resources\Services\ServiceResource;
use App\Filament\Resources\Statuses\Pages\ManageStatuses;
use App\Filament\Resources\Statuses\StatusResource;
use App\Filament\Resources\Teams\Pages\ManageTeams;
use App\Filament\Resources\Teams\TeamResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Villages\Pages\ManageVillages;
use App\Filament\Resources\Villages\VillageResource;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\PlanningCategory;
use App\Models\PlanningEntry;
use App\Models\Status;
use App\Models\Team;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

it('forbids reference data and users to non-admins', function (string $url) {
    actingAs(User::factory()->redacteur()->create());

    $this->get($url)->assertForbidden();
})->with([
    'statuses' => fn () => StatusResource::getUrl('index'),
    'planning categories' => fn () => PlanningCategoryResource::getUrl('index'),
    'users' => fn () => UserResource::getUrl('index'),
]);

it('lets planning users browse teams and villages without managing them', function (string $page, string $resource) {
    actingAs(User::factory()->planning()->create());

    $this->get($resource::getUrl('index'))->assertOk();

    livewire($page)->assertActionHidden(CreateAction::class);
})->with([
    'teams' => [ManageTeams::class, TeamResource::class],
    'villages' => [ManageVillages::class, VillageResource::class],
]);

it('creates a status', function () {
    livewire(ManageStatuses::class)
        ->callAction(CreateAction::class, data: ['name' => 'En attente', 'position' => 4, 'is_initial' => false])
        ->assertHasNoFormErrors();

    expect(Status::query()->where('name', 'En attente')->sole()->position)->toBe(4);
});

it('requires a unique status name', function () {
    $status = Status::factory()->create(['name' => 'Nouveau']);

    livewire(ManageStatuses::class)
        ->callAction(CreateAction::class, data: ['name' => 'Nouveau', 'position' => 1])
        ->assertHasFormErrors(['name' => 'unique']);

    livewire(ManageStatuses::class)
        ->loadTable()
        ->callAction(TestAction::make(EditAction::class)->table($status), data: ['name' => 'Nouveau', 'position' => 2])
        ->assertHasNoFormErrors();

    expect($status->refresh()->position)->toBe(2);
});

it('refuses to delete a status in use', function () {
    $status = Status::factory()->create();
    Intervention::factory()->create(['status_id' => $status->id]);

    livewire(ManageStatuses::class)
        ->loadTable()
        ->callAction(TestAction::make(DeleteAction::class)->table($status))
        ->assertNotified('Impossible de supprimer : élément utilisé.');

    $this->assertModelExists($status);
});

it('deletes an unused status', function () {
    $status = Status::factory()->create();

    livewire(ManageStatuses::class)
        ->loadTable()
        ->callAction(TestAction::make(DeleteAction::class)->table($status));

    $this->assertModelMissing($status);
});

describe('planning categories', function () {
    it('creates, renames and deletes a planning category', function () {
        livewire(ManagePlanningCategories::class)
            ->callAction(CreateAction::class, data: ['name' => 'Cimetières'])
            ->assertHasNoFormErrors();

        $category = PlanningCategory::query()->where('name', 'Cimetières')->sole();

        livewire(ManagePlanningCategories::class)
            ->loadTable()
            ->callAction(TestAction::make(EditAction::class)->table($category), data: ['name' => 'Cimetières et ossuaires'])
            ->assertHasNoFormErrors();

        expect($category->refresh()->name)->toBe('Cimetières et ossuaires');

        livewire(ManagePlanningCategories::class)
            ->loadTable()
            ->callAction(TestAction::make(DeleteAction::class)->table($category));

        $this->assertModelMissing($category);
    });

    it('requires a unique name', function () {
        PlanningCategory::factory()->create(['name' => 'Ouvriers']);

        livewire(ManagePlanningCategories::class)
            ->callAction(CreateAction::class, data: ['name' => 'Ouvriers'])
            ->assertHasFormErrors(['name' => 'unique']);
    });

    it('refuses to delete a category used by the planning', function () {
        $category = PlanningCategory::factory()->create();
        PlanningEntry::factory()->create(['planning_category_id' => $category->id]);

        livewire(ManagePlanningCategories::class)
            ->loadTable()
            ->callAction(TestAction::make(DeleteAction::class)->table($category))
            ->assertNotified('Impossible de supprimer : élément utilisé.');

        $this->assertModelExists($category);
    });
});

it('adds and removes workers of a team', function () {
    [$kept, $removed, $added] = Employee::factory()->count(3)->create();

    livewire(ManageTeams::class)
        ->callAction(CreateAction::class, data: ['name' => 'Voirie', 'default_eligible' => true, 'employees' => [$kept->id, $removed->id]])
        ->assertHasNoFormErrors();

    $team = Team::query()->where('name', 'Voirie')->sole();
    expect($team->employees()->pluck('employees.id')->sort()->values()->all())->toBe([$kept->id, $removed->id]);

    livewire(ManageTeams::class)
        ->loadTable()
        ->callAction(TestAction::make(EditAction::class)->table($team), data: ['employees' => [$kept->id, $added->id]])
        ->assertHasNoFormErrors();

    expect($team->employees()->pluck('employees.id')->sort()->values()->all())->toBe([$kept->id, $added->id])
        ->and($removed->exists())->toBeTrue();
});

it('shows a team with its workers', function () {
    $team = Team::factory()->create(['name' => 'Equipe Voirie']);
    $team->employees()->attach([
        Employee::factory()->create(['last_name' => 'PETIT', 'first_name' => 'Stany'])->id,
        Employee::factory()->create(['last_name' => 'MALCORPS', 'first_name' => 'Fabrice'])->id,
    ]);

    livewire(ManageTeams::class)
        ->loadTable()
        ->mountAction(TestAction::make(ViewAction::class)->table($team))
        ->assertMountedActionModalSee(['Equipe Voirie', 'MALCORPS Fabrice', 'PETIT Stany']);
});

it('shows a worker with their teams and absences', function () {
    $employee = Employee::factory()->create(['last_name' => 'MALCORPS']);
    $employee->teams()->attach(Team::factory()->create(['name' => 'Equipe Voirie']));
    $employee->absences()->create(['reason' => 'Congé annuel', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-05']);

    livewire(ViewEmployee::class, ['record' => $employee->id])
        ->assertOk()
        ->assertSee(['MALCORPS', 'Equipe Voirie']);

    livewire(AbsencesRelationManager::class, ['ownerRecord' => $employee, 'pageClass' => ViewEmployee::class])
        ->loadTable()
        ->assertSee('Congé annuel');
});

it('refuses to delete a team used by the planning', function () {
    $team = Team::factory()->create();
    PlanningEntry::factory()->create(['team_id' => $team->id]);

    livewire(ManageTeams::class)
        ->loadTable()
        ->callAction(TestAction::make(DeleteAction::class)->table($team))
        ->assertNotified('Impossible de supprimer : élément utilisé.');

    $this->assertModelExists($team);
});

it('renders every resource page for an admin', function (string $url) {
    $this->get($url)->assertOk();
})->with([
    'interventions' => fn () => InterventionResource::getUrl('index'),
    'intervention create' => fn () => InterventionResource::getUrl('create'),
    'intervention view' => fn () => InterventionResource::getUrl('view', ['record' => Intervention::factory()->create()]),
    'planning' => fn () => PlanningEntryResource::getUrl('index'),
    'planning view' => fn () => PlanningEntryResource::getUrl('view', ['record' => PlanningEntry::factory()->create()]),
    'employees' => fn () => EmployeeResource::getUrl('index'),
    'employee create' => fn () => EmployeeResource::getUrl('create'),
    'employee edit' => fn () => EmployeeResource::getUrl('edit', ['record' => Employee::factory()->create()]),
    'employee view' => fn () => EmployeeResource::getUrl('view', ['record' => Employee::factory()->create()]),
    'priorities' => fn () => PriorityResource::getUrl('index'),
    'categories' => fn () => CategoryResource::getUrl('index'),
    'domains' => fn () => DomainResource::getUrl('index'),
    'services' => fn () => ServiceResource::getUrl('index'),
    'buildings' => fn () => BuildingResource::getUrl('index'),
    'villages' => fn () => VillageResource::getUrl('index'),
    'teams' => fn () => TeamResource::getUrl('index'),
    'dashboard' => fn () => route('filament.admin.pages.dashboard'),
]);

it('manages employee absences', function () {
    $employee = Employee::factory()->create();

    $manager = fn () => livewire(AbsencesRelationManager::class, [
        'ownerRecord' => $employee,
        'pageClass' => EditEmployee::class,
    ]);

    $manager()
        ->callAction(TestAction::make(CreateAction::class)->table(), data: [
            'reason' => 'Maladie',
            'starts_on' => '2026-04-10',
            'ends_on' => '2026-04-09',
        ])
        ->assertHasFormErrors(['ends_on']);

    $manager()
        ->callAction(TestAction::make(CreateAction::class)->table(), data: [
            'reason' => 'Maladie',
            'starts_on' => '2026-04-10',
            'ends_on' => '2026-04-12',
        ])
        ->assertHasNoFormErrors();

    expect($employee->absences()->sole()->reason)->toBe('Maladie');
});
