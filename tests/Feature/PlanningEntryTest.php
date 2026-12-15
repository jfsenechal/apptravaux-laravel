<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Filament\Resources\PlanningEntries\Pages\CreatePlanningEntry;
use App\Filament\Resources\PlanningEntries\Pages\EditPlanningEntry;
use App\Filament\Resources\PlanningEntries\Pages\ListPlanningEntries;
use App\Filament\Resources\PlanningEntries\Pages\ViewPlanningEntry;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Models\Absence;
use App\Models\Employee;
use App\Models\PlanningCategory;
use App\Models\PlanningEntry;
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
    $this->village = Village::factory()->create(['name' => 'Aye']);
    $this->category = PlanningCategory::factory()->create(['name' => 'Ouvriers']);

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
        'planning_category_id' => $test->category->id,
        'is_eligible' => true,
        'description' => 'Tonte du terrain de football',
        'village_id' => $test->village->id,
        'location_detail' => 'Rue du Parc 12',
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

it('stores the category', function () {
    $category = PlanningCategory::factory()->create(['name' => 'Cimetières']);

    createPlanning(['planning_category_id' => $category->id])->assertHasNoFormErrors();

    expect(PlanningEntry::query()->sole()->planning_category_id)->toBe($category->id);
});

it('requires a category', function () {
    createPlanning(['planning_category_id' => null])->assertHasFormErrors(['planning_category_id' => 'required']);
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

it('rejects generic locations', function (string $location) {
    createPlanning(['location_detail' => $location])->assertHasFormErrors(['location_detail']);
})->with([
    'Marche',
    ' marche-en-famenne ',
    'Villages',
    'Commune de Marche ( R-L_G-H )',
    'ensemble de la commune',
    'Divers',
]);

it('accepts precise locations', function (string $location) {
    createPlanning(['location_detail' => $location])->assertHasNoFormErrors();
})->with(['Rue du Parc 12', 'Église de Marloie']);

it('normalizes the location whitespace', function () {
    createPlanning(['location_detail' => '  Rue   du  Parc  '])->assertHasNoFormErrors();

    expect(PlanningEntry::query()->sole()->location_detail)->toBe('Rue du Parc');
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

    it('filters by category', function () {
        $category = PlanningCategory::factory()->create();
        $withCategory = existingEntry('2026-04-10', [$this->e1], DayPeriod::Morning, ['planning_category_id' => $category->id]);
        $withoutCategory = existingEntry('2026-04-10', [$this->e2], DayPeriod::Morning);

        livewire(ListPlanningEntries::class)
            ->loadTable()
            ->filterTable('month', ['month' => null])
            ->filterTable('category', $category->id)
            ->assertCanSeeTableRecords([$withCategory])
            ->assertCanNotSeeTableRecords([$withoutCategory]);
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
        'planning_category_id' => $this->category->id,
        'village_id' => $this->village->id,
        'location_detail' => 'Rue du Parc 12',
        'description' => 'Tonte du terrain de football',
    ]);

    $this->get(PlanningEntryResource::getUrl('view', ['record' => $entry]))
        ->assertOk()
        ->assertSeeInOrder(["Tâche {$entry->id} — mercredi 15 avril 2026", 'Tonte du terrain de football'])
        ->assertSeeInOrder(['Lieu', 'Aye', 'Rue du Parc 12'])
        ->assertSeeInOrder(['Équipe et ouvriers', 'Espaces verts', 'Dupont Alain', 'Martin Bruno'])
        ->assertSeeInOrder(['Planification', 'Après-midi', 'Ouvriers', 'Encodé par']);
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
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Retour enregistré.');

        $this->entry->refresh();

        expect($this->entry->duration_minutes)->toBe(210)
            ->and($this->entry->date->toDateString())->toBe('2026-04-16')
            ->and($this->entry->effective_minutes)->toBe(210);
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
