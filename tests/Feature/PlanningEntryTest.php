<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Filament\Resources\PlanningEntries\Pages\CreatePlanningEntry;
use App\Filament\Resources\PlanningEntries\Pages\EditPlanningEntry;
use App\Filament\Resources\PlanningEntries\Pages\ListPlanningEntries;
use App\Filament\Resources\PlanningEntries\Pages\ViewPlanningEntry;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Models\Absence;
use App\Models\Building;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\Place;
use App\Models\PlanningEntry;
use App\Models\Street;
use App\Models\Team;
use App\Models\User;
use App\Models\Village;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->team = Team::factory()->create(['name' => 'Espaces verts', 'default_eligible' => true]);
    $this->otherTeam = Team::factory()->create(['name' => 'Voirie', 'default_eligible' => false]);
    $this->e1 = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);
    $this->e2 = Employee::factory()->create(['last_name' => 'Martin', 'first_name' => 'Bruno']);
    $this->e3 = Employee::factory()->create(['last_name' => 'Zeller', 'first_name' => 'Chris']);
    $this->team->employees()->attach([$this->e1->id, $this->e2->id]);

    $this->planner = User::factory()->planning()->create();
    actingAs($this->planner);
});

/**
 * @param  list<Employee>  $employees
 */
function existingEntry(string $date, array $employees, DayPeriod $period, array $attributes = []): PlanningEntry
{
    $entry = PlanningEntry::factory()->create([
        'user_id' => test()->planner->id,
        'date' => $date,
        'period' => $period,
        ...$attributes,
    ]);

    $entry->employees()->attach(collect($employees)->pluck('id'));

    return $entry;
}

function planningFormData(array $overrides = []): array
{
    $test = test();

    return [
        'team_id' => $test->team->id,
        'is_eligible' => true,
        'description' => 'Tonte du terrain de football',
        'location' => ['Rue du Parc 12'],
        'date' => '2026-04-15',
        'period' => DayPeriod::Morning->value,
        'employees' => [$test->e1->id],
        ...$overrides,
    ];
}

function createPlanning(array $overrides = []): Livewire\Features\SupportTesting\Testable
{
    return livewire(CreatePlanningEntry::class)
        ->fillForm(planningFormData($overrides))
        ->call('create');
}

describe('overlap rule', function () {
    beforeEach(function () {
        $this->x = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning);
    });

    it('allows the afternoon when the morning is taken', function () {
        createPlanning(['period' => DayPeriod::Afternoon->value])->assertHasNoFormErrors();

        assertDatabaseCount('planning_entries', 2);
    });

    it('rejects an overlapping period and writes nothing', function (DayPeriod $period) {
        createPlanning(['period' => $period->value])
            ->assertHasFormErrors(['period'])
            ->assertSee("Dupont Alain avec la tâche n°{$this->x->id} (Matin)");

        assertDatabaseCount('planning_entries', 1);
    })->with([DayPeriod::Morning, DayPeriod::FullDay]);

    it('allows the same period for another employee or another date', function (array $overrides) {
        createPlanning($overrides)->assertHasNoFormErrors();
    })->with([
        'other employee' => fn () => ['employees' => [$this->e2->id]],
        'other date' => [['date' => '2026-04-16']],
    ]);

    it('rejects any period when the full day is taken', function () {
        existingEntry('2026-04-16', [$this->e1], DayPeriod::FullDay);

        createPlanning(['date' => '2026-04-16', 'period' => DayPeriod::Afternoon->value])->assertHasFormErrors(['period']);
    });

    it('ignores the edited entry itself', function () {
        livewire(EditPlanningEntry::class, ['record' => $this->x->id])
            ->call('save')
            ->assertHasNoFormErrors();
    });

    it('rejects an edit that creates a conflict until the employee is removed', function () {
        existingEntry('2026-04-15', [$this->e1], DayPeriod::Afternoon);

        livewire(EditPlanningEntry::class, ['record' => $this->x->id])
            ->fillForm(['period' => DayPeriod::FullDay->value])
            ->call('save')
            ->assertHasFormErrors(['period']);

        livewire(EditPlanningEntry::class, ['record' => $this->x->id])
            ->fillForm(['period' => DayPeriod::FullDay->value, 'employees' => [$this->e2->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($this->x->refresh()->period)->toBe(DayPeriod::FullDay);
    });
});

it('stores the entry with its date, period, employees and creator', function () {
    createPlanning([
        'period' => DayPeriod::FullDay->value,
        'employees' => [$this->e1->id, $this->e3->id],
    ])->assertHasNoFormErrors();

    $entry = PlanningEntry::query()->sole();

    expect($entry->user_id)->toBe($this->planner->id)
        ->and($entry->date->toDateString())->toBe('2026-04-15')
        ->and($entry->period)->toBe(DayPeriod::FullDay)
        ->and($entry->duration_minutes)->toBeNull()
        ->and($entry->employees->pluck('id')->sort()->values()->all())->toBe([$this->e1->id, $this->e3->id]);
});

it('creates an entry without asking for a category', function () {
    createPlanning()->assertHasNoFormErrors();

    expect(PlanningEntry::query()->sole()->planning_category_id)->toBeNull();
});

describe('eligibility', function () {
    it('defaults from the selected team on create', function () {
        livewire(CreatePlanningEntry::class)
            ->fillForm(['team_id' => $this->team->id])
            ->assertSchemaStateSet(['is_eligible' => true])
            ->fillForm(['team_id' => $this->otherTeam->id])
            ->assertSchemaStateSet(['is_eligible' => false])
            ->fillForm(['team_id' => $this->team->id])
            ->assertSchemaStateSet(['is_eligible' => true]);
    });

    it('keeps the value chosen by the user', function () {
        livewire(CreatePlanningEntry::class)
            ->fillForm(planningFormData())
            ->fillForm(['is_eligible' => 0])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(PlanningEntry::query()->sole()->is_eligible)->toBeFalse();
    });

    it('is not changed by a team change on edit', function () {
        $entry = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning, ['team_id' => $this->team->id, 'is_eligible' => true]);

        livewire(EditPlanningEntry::class, ['record' => $entry->id])
            ->fillForm(['team_id' => $this->otherTeam->id])
            ->assertSchemaStateSet(['is_eligible' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($entry->refresh()->is_eligible)->toBeTrue();
    });

    it('is required', function () {
        livewire(CreatePlanningEntry::class)
            ->fillForm(planningFormData())
            ->fillForm(['is_eligible' => null])
            ->call('create')
            ->assertHasFormErrors(['is_eligible' => 'required']);
    });
});

describe('location', function () {
    beforeEach(function () {
        Street::factory()->create(['name' => 'Rue du Parc', 'village' => 'Aye']);
    });

    it('accepts generic locations, even for an eligible entry', function () {
        createPlanning(['is_eligible' => true, 'location' => ['Ensemble de la commune']])->assertHasNoFormErrors();

        expect(PlanningEntry::query()->sole()->location)->toBe('Ensemble de la commune');
    });

    it('keeps the house number of a known street without adding a place', function (string $location) {
        createPlanning(['location' => [$location]])->assertHasNoFormErrors();

        expect(PlanningEntry::query()->sole()->location)->toBe($location);
        assertDatabaseCount('places', 0);
    })->with(['Rue du Parc 12', 'rue du parc, n°12 A', 'Rue du Parc 12-14', 'Rue du Parc (Aye) 12', 'Rue du Parc 12 (Aye)']);

    it('adds numbered locations that are not a known street', function () {
        createPlanning(['location' => ['Atelier 2']])->assertHasNoFormErrors();

        expect(Place::query()->pluck('name')->all())->toBe(['Atelier 2']);
    });

    it('stores several locations once each and adds the unknown ones to the places', function () {
        Village::factory()->create(['name' => 'Marloie']);

        createPlanning(['location' => ['marloie', 'Dépôt', 'Vieille cense; depot', 'Rue du Parc 12']])->assertHasNoFormErrors();

        $entry = PlanningEntry::query()->sole();
        expect($entry->location)->toBe('Marloie ; Dépôt ; Vieille cense ; Rue du Parc 12')
            ->and(Place::query()->pluck('name')->all())->toBe(['Dépôt', 'Vieille cense']);

        livewire(EditPlanningEntry::class, ['record' => $entry->id])
            ->assertSchemaStateSet(['location' => ['Marloie', 'Dépôt', 'Vieille cense', 'Rue du Parc 12']]);
    });

    it('is optional', function () {
        createPlanning(['location' => []])->assertHasNoFormErrors();

        expect(PlanningEntry::query()->sole()->location)->toBeNull();
        assertDatabaseCount('places', 0);
    });

    it('adds an unknown location to the places once', function () {
        createPlanning(['location' => ['  Vieille   cense ']])->assertHasNoFormErrors();
        createPlanning(['location' => ['vieille cense'], 'date' => '2026-04-16'])->assertHasNoFormErrors();

        expect(PlanningEntry::query()->pluck('location')->all())->toBe(['Vieille cense', 'Vieille cense'])
            ->and(Place::query()->pluck('name')->all())->toBe(['Vieille cense']);
    });

    it('uses the known spelling of a village, building or street without adding a place', function (string $typed, string $stored) {
        Village::factory()->create(['name' => 'Grimbiémont']);
        Building::factory()->create(['name' => 'Crèche de Aye']);

        createPlanning(['location' => [$typed]])->assertHasNoFormErrors();

        expect(PlanningEntry::query()->sole()->location)->toBe($stored);
        assertDatabaseCount('places', 0);
    })->with([
        'village' => ['grimbiemont', 'Grimbiémont'],
        'building' => ['creche de aye', 'Crèche de Aye'],
        'street' => ['rue du parc (aye)', 'Rue du Parc (Aye)'],
        'street without its village' => ['rue du parc', 'Rue du Parc (Aye)'],
    ]);

    it('does not choose the village of a street crossing two villages', function () {
        Street::factory()->count(2)->sequence(['village' => 'Marloie'], ['village' => 'Waha'])->create(['name' => 'Rue de la Station']);

        createPlanning(['location' => ['rue de la station']])->assertHasNoFormErrors();

        expect(PlanningEntry::query()->sole()->location)->toBe('Rue de la Station');
        assertDatabaseCount('places', 0);
    });

    it('suggests villages, buildings, places and streets', function () {
        Village::factory()->create(['name' => 'Marloie']);
        Building::factory()->create(['name' => 'Ecole de On']);
        Place::factory()->create(['name' => 'Dépôt']);

        livewire(CreatePlanningEntry::class)->assertSeeHtml([
            '<option value="Marloie" />',
            '<option value="Ecole de On" />',
            '<option value="Dépôt" />',
            '<option value="Rue du Parc (Aye)" />',
        ]);
    });

    it('adds only the new locations to the places on edit', function () {
        $entry = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning, ['location' => 'Marloie ( dépôt)', 'is_eligible' => false]);

        livewire(EditPlanningEntry::class, ['record' => $entry->id])
            ->assertSchemaStateSet(['location' => ['Marloie ( dépôt)']])
            ->fillForm(['description' => 'Rangement du dépôt'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($entry->refresh()->location)->toBe('Marloie ( dépôt)');
        assertDatabaseCount('places', 0);

        livewire(EditPlanningEntry::class, ['record' => $entry->id])
            ->fillForm(['location' => ['Marloie ( dépôt)', 'Dépôt']])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($entry->refresh()->location)->toBe('Marloie ( dépôt) ; Dépôt')
            ->and(Place::query()->pluck('name')->all())->toBe(['Dépôt']);
    });

    it('filters the list by a village named anywhere in the location', function () {
        $village = Village::factory()->create(['name' => 'On']);
        $named = existingEntry(now()->toDateString(), [], DayPeriod::Morning, ['location' => 'Humain - On - Hargimont']);
        $other = existingEntry(now()->toDateString(), [], DayPeriod::Morning, ['location' => 'Rue de la Station']);

        livewire(ListPlanningEntries::class)
            ->loadTable()
            ->filterTable('village', $village->id)
            ->assertCanSeeTableRecords([$named])
            ->assertCanNotSeeTableRecords([$other]);
    });
});

it('requires a date and a period', function () {
    createPlanning(['date' => null, 'period' => null])->assertHasFormErrors(['date' => 'required', 'period' => 'required']);
});

it('warns after save when an employee exceeds nine hours', function () {
    existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning, ['duration_minutes' => 330]);

    createPlanning(['period' => DayPeriod::Afternoon->value])
        ->assertHasNoFormErrors()
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title('Points d’attention')
                ->body('Dupont Alain : 9h30 de travail le 15/04/2026 (plus de 9 h)')
                ->persistent(),
        );
});

it('warns after save when an employee is absent', function () {
    Absence::factory()->for($this->e2)->create([
        'reason' => 'Congé',
        'starts_on' => '2026-04-14',
        'ends_on' => '2026-04-16',
    ]);

    createPlanning(['employees' => [$this->e2->id]])
        ->assertHasNoFormErrors()
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title('Points d’attention')
                ->body('Martin Bruno est absent le 15/04/2026 (Congé)')
                ->persistent(),
        );
});

it('fills the workers of the selected team and keeps those added by hand when it changes', function () {
    $this->otherTeam->employees()->attach($this->e2);

    livewire(CreatePlanningEntry::class)
        ->fillForm(['team_id' => $this->team->id])
        ->assertSchemaStateSet(['employees' => [$this->e1->id, $this->e2->id]])
        ->fillForm(['employees' => [$this->e1->id, $this->e3->id]])
        ->fillForm(['team_id' => $this->otherTeam->id])
        ->assertSchemaStateSet(['employees' => [$this->e3->id, $this->e2->id]]);
});

it('does not change the workers when the team changes on edit', function () {
    $entry = existingEntry('2026-04-15', [$this->e3], DayPeriod::Morning, ['team_id' => null]);

    livewire(EditPlanningEntry::class, ['record' => $entry->id])
        ->fillForm(['team_id' => $this->team->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($entry->employees()->pluck('employees.id')->all())->toBe([$this->e3->id]);
});

it('does not require a team', function () {
    createPlanning(['team_id' => null])->assertHasNoFormErrors();

    expect(PlanningEntry::query()->sole()->team_id)->toBeNull();
});

it('adds the whole team without dropping already selected employees', function () {
    livewire(CreatePlanningEntry::class)
        ->fillForm(['team_id' => $this->team->id, 'employees' => [$this->e3->id]])
        ->callAction(TestAction::make('addTeam')->schemaComponent('employees'))
        ->assertSchemaStateSet(['employees' => [$this->e3->id, $this->e1->id, $this->e2->id]]);
});

describe('authorization', function () {
    it('lets planning users create', function () {
        $this->get(PlanningEntryResource::getUrl('create'))->assertOk();
    });

    it('forbids editing entries of other users except for admins', function () {
        $entry = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning, ['user_id' => User::factory()->planning()->create()->id]);

        $this->get(PlanningEntryResource::getUrl('edit', ['record' => $entry]))->assertForbidden();

        actingAs(User::factory()->admin()->create());
        $this->get(PlanningEntryResource::getUrl('edit', ['record' => $entry]))->assertOk();
    });

    it('forbids users without the planning role', function () {
        actingAs(User::factory()->contributeur()->create());

        $this->get(PlanningEntryResource::getUrl('index'))->assertForbidden();
    });
});

describe('filters', function () {
    it('filters by month', function () {
        $march = existingEntry('2026-03-31', [$this->e1], DayPeriod::Morning);
        $april = existingEntry('2026-04-10', [$this->e1], DayPeriod::Morning);
        $may = existingEntry('2026-05-01', [$this->e1], DayPeriod::Morning);

        livewire(ListPlanningEntries::class)
            ->loadTable()
            ->filterTable('month', ['month' => '2026-04-01'])
            ->assertCanSeeTableRecords([$april])
            ->assertCanNotSeeTableRecords([$march, $may]);
    });

    it('filters by employee', function () {
        $withE3 = existingEntry('2026-04-10', [$this->e3], DayPeriod::Morning);
        $withoutE3 = existingEntry('2026-04-10', [$this->e1], DayPeriod::Morning);

        livewire(ListPlanningEntries::class)
            ->loadTable()
            ->filterTable('month', ['month' => null])
            ->filterTable('employee', $this->e3->id)
            ->assertCanSeeTableRecords([$withE3])
            ->assertCanNotSeeTableRecords([$withoutE3]);
    });
});

it('shows the description under the title with the location, team, workers and planning details', function () {
    $entry = existingEntry('2026-04-15', [$this->e1, $this->e2], DayPeriod::Afternoon, [
        'team_id' => $this->team->id,
        'location' => 'Rue du Parc 12',
        'description' => 'Tonte du terrain de football',
    ]);

    $this->get(PlanningEntryResource::getUrl('view', ['record' => $entry]))
        ->assertOk()
        ->assertSeeInOrder(["Tâche {$entry->id} — mercredi 15 avril 2026", 'Tonte du terrain de football'])
        ->assertSeeInOrder(['Lieux', 'Rue du Parc 12'])
        ->assertSeeInOrder(['Équipe et ouvriers', 'Espaces verts', 'Dupont Alain', 'Martin Bruno'])
        ->assertSeeInOrder(['Planification', 'Après-midi', 'Encodé par']);
});

describe('interventions', function () {
    beforeEach(function () {
        $this->planner = User::factory()->withRoles(Role::Redacteur, Role::Planning)->create();
        actingAs($this->planner);

        $this->published = Intervention::factory()->create(['title' => 'Fuite au préau']);
        $this->hidden = Intervention::factory()->inState(WorkflowState::AdminChecking)->create(['title' => 'Fuite confidentielle']);
    });

    it('attaches several interventions', function () {
        $other = Intervention::factory()->create();

        createPlanning(['interventions' => [$this->published->id, $other->id]])->assertHasNoFormErrors();

        expect(PlanningEntry::query()->sole()->interventions()->pluck('interventions.id')->all())
            ->toEqualCanonicalizing([$this->published->id, $other->id]);
    });

    it('is optional', function () {
        createPlanning()->assertHasNoFormErrors();

        assertDatabaseCount('intervention_planning_entry', 0);
    });

    it('rejects an intervention the user may not see', function () {
        createPlanning(['interventions' => [$this->hidden->id]])->assertHasFormErrors(['interventions.0']);

        assertDatabaseCount('planning_entries', 0);
    });

    it('searches the visible, unarchived interventions by number or title', function () {
        Intervention::factory()->create(['title' => 'Fuite ancienne', 'is_archived' => true]);

        $select = livewire(CreatePlanningEntry::class)->instance()->getSchema('form')->getComponent('interventions');
        $expected = [$this->published->id => "N°{$this->published->id} — Fuite au préau"];

        expect($select->getSearchResults('fuite'))->toBe($expected)
            ->and($select->getSearchResults((string) $this->published->id))->toBe($expected);
    });

    it('keeps the attached interventions that are archived or hidden from the user on edit', function () {
        $archived = Intervention::factory()->create(['is_archived' => true]);
        $entry = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning);
        $entry->interventions()->attach([$this->published->id, $archived->id, $this->hidden->id]);

        livewire(EditPlanningEntry::class, ['record' => $entry->id])
            ->fillForm(['interventions' => [$archived->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($entry->interventions()->pluck('interventions.id')->all())
            ->toEqualCanonicalizing([$archived->id, $this->hidden->id]);
    });

    it('links to the visible interventions on the view page', function () {
        $entry = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning);
        $entry->interventions()->attach([$this->published->id, $this->hidden->id]);

        $this->get(PlanningEntryResource::getUrl('view', ['record' => $entry]))
            ->assertOk()
            ->assertSee('Fuite au préau')
            ->assertSee(InterventionResource::getUrl('view', ['record' => $this->published]))
            ->assertDontSee('Fuite confidentielle');
    });

    it('is not offered to users without access to the interventions', function () {
        actingAs(User::factory()->planning()->create());

        livewire(CreatePlanningEntry::class)->assertFormFieldHidden('interventions');
    });
});

describe('workers feedback', function () {
    beforeEach(function () {
        $this->entry = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning);
    });

    it('records the duration and the actual date of the work', function () {
        livewire(ListPlanningEntries::class)
            ->filterTable('month', ['month' => '2026-04-01'])
            ->callAction(TestAction::make('feedback')->table($this->entry), [
                'date' => '2026-04-16',
                'duration_minutes' => 210,
                'feedback_comment' => 'Terrain détrempé',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Retour enregistré.');

        $this->entry->refresh();

        expect($this->entry->duration_minutes)->toBe(210)
            ->and($this->entry->date->toDateString())->toBe('2026-04-16')
            ->and($this->entry->effective_minutes)->toBe(210)
            ->and($this->entry->feedback_comment)->toBe('Terrain détrempé');
    });

    it('prefills the planned date and validates the duration', function (mixed $duration, string $rule) {
        livewire(ViewPlanningEntry::class, ['record' => $this->entry->id])
            ->mountAction('feedback')
            ->assertSchemaStateSet(['date' => '2026-04-15'])
            ->fillForm(['duration_minutes' => $duration])
            ->callMountedAction()
            ->assertHasFormErrors(['duration_minutes' => $rule]);

        expect($this->entry->refresh()->duration_minutes)->toBeNull();
    })->with([
        'missing' => [null, 'required'],
        'zero' => [0, 'min'],
        'more than a day' => [24 * 60 + 1, 'max'],
    ]);

    it('is hidden for entries that need no feedback', function () {
        $this->entry->update(['is_eligible' => false]);

        livewire(ViewPlanningEntry::class, ['record' => $this->entry->id])
            ->assertActionHidden('feedback');
    });

    it('is forbidden on entries of other users', function () {
        $this->entry->update(['user_id' => User::factory()->planning()->create()->id]);

        livewire(ViewPlanningEntry::class, ['record' => $this->entry->id])
            ->assertActionHidden('feedback');
    });
});

it('shows who sent the feedback until a planner corrects it from the panel', function () {
    $entry = existingEntry('2026-04-15', [$this->e1], DayPeriod::Morning, [
        'duration_minutes' => 60,
        'feedback_employee_id' => $this->e1->id,
    ]);

    livewire(ViewPlanningEntry::class, ['record' => $entry->id])
        ->assertSee('Retour envoyé par')
        ->callAction('feedback', ['date' => '2026-04-15', 'duration_minutes' => 90])
        ->assertHasNoFormErrors()
        ->assertDontSee('Retour envoyé par');

    expect($entry->refresh())
        ->duration_minutes->toBe(90)
        ->feedback_employee_id->toBeNull();
});
