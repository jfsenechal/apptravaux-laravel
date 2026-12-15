<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Filament\Pages\PlanningCalendar;
use App\Filament\Resources\PlanningEntries\Pages\CreatePlanningEntry;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Models\Absence;
use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\User;
use App\Services\Planning\PlanningCalendarService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;
use function Pest\Livewire\livewire;

/**
 * @return array<string, array{entries: list<string>, absentees: list<string>}>
 */
function calendarDays(string $month): array
{
    return collect(app(PlanningCalendarService::class)->daysFor(CarbonImmutable::parse($month)))
        ->mapWithKeys(fn (array $day): array => [$day['date']->toDateString() => [
            'entries' => array_column($day['entries'], 'workers'),
            'absentees' => $day['absentees'],
        ]])
        ->all();
}

it('labels each task with its workers, morning first', function () {
    $dupont = Employee::factory()->create(['last_name' => 'Dupont']);
    $martin = Employee::factory()->create(['last_name' => 'Martin']);
    PlanningEntry::factory()->hasAttached($martin)->create(['date' => '2026-04-15', 'period' => DayPeriod::Afternoon]);
    PlanningEntry::factory()->hasAttached([$martin, $dupont])->create(['date' => '2026-04-15', 'period' => DayPeriod::Morning]);

    $days = calendarDays('2026-04-01');

    expect($days['2026-04-15']['entries'])->toBe(['Dupont, Martin', 'Martin'])
        ->and($days['2026-04-16']['entries'])->toBe([]);
});

it('lists each absent worker once, from the first to the last day of absence', function () {
    $dupont = Employee::factory()->create(['last_name' => 'Dupont']);
    Absence::factory()->for($dupont)->create(['starts_on' => '2026-04-14', 'ends_on' => '2026-04-15']);
    Absence::factory()->for($dupont)->create(['starts_on' => '2026-04-15', 'ends_on' => '2026-04-15']);

    $days = calendarDays('2026-04-01');

    expect($days['2026-04-13']['absentees'])->toBe([])
        ->and($days['2026-04-14']['absentees'])->toBe(['Dupont'])
        ->and($days['2026-04-15']['absentees'])->toBe(['Dupont'])
        ->and($days['2026-04-16']['absentees'])->toBe([]);
});

it('adds an initial only to workers sharing a last name', function () {
    $workers = [
        Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']),
        Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Bruno']),
        Employee::factory()->create(['last_name' => 'Martin', 'first_name' => 'Chris']),
    ];
    PlanningEntry::factory()->hasAttached($workers)->create(['date' => '2026-04-15']);

    expect(calendarDays('2026-04-01')['2026-04-15']['entries'])->toBe(['Dupont A., Dupont B., Martin']);
});

it('covers full weeks around the month', function () {
    $dates = array_keys(calendarDays('2026-04-01'));

    expect($dates)->toHaveCount(35)
        ->and($dates[0])->toBe('2026-03-30')
        ->and($dates[34])->toBe('2026-05-03');
});

it('shows tasks, absentees and a dated add button', function () {
    travelTo('2026-04-10');
    actingAs(User::factory()->planning()->create());
    $entry = PlanningEntry::factory()
        ->hasAttached(Employee::factory()->create(['last_name' => 'Dupont']))
        ->create(['date' => '2026-04-15']);
    Absence::factory()
        ->for(Employee::factory()->create(['last_name' => 'Zeller']))
        ->create(['starts_on' => '2026-04-15', 'ends_on' => '2026-04-15']);

    get(PlanningCalendar::getUrl())
        ->assertOk()
        ->assertSeeText('Avril 2026')
        ->assertSeeTextInOrder(['Dupont', 'Absents :', 'Zeller'])
        ->assertSee(PlanningEntryResource::getUrl('view', ['record' => $entry]))
        ->assertSee(PlanningEntryResource::getUrl('create', ['date' => '2026-04-15']));
});

it('navigates between months', function () {
    travelTo('2026-01-31');
    actingAs(User::factory()->planning()->create());

    livewire(PlanningCalendar::class)
        ->callAction('nextMonth')
        ->assertSeeText('Février 2026')
        ->callAction('currentMonth')
        ->assertSeeText('Janvier 2026')
        ->callAction('previousMonth')
        ->assertSeeText('Décembre 2025');
});

it('falls back to the current month when the requested one is invalid', function () {
    travelTo('2026-04-10');
    actingAs(User::factory()->planning()->create());

    get(PlanningCalendar::getUrl(['mois' => 'invalide']))
        ->assertOk()
        ->assertSeeText('Avril 2026');
});

it('is forbidden to users without planning access', function () {
    actingAs(User::factory()->lecteur()->create());

    get(PlanningCalendar::getUrl())->assertForbidden();
});

it('preselects the calendar day in the create form', function (string $date, ?string $expected) {
    actingAs(User::factory()->planning()->create());

    Livewire::withQueryParams(['date' => $date])
        ->test(CreatePlanningEntry::class)
        ->assertSchemaStateSet(['date' => $expected]);
})->with([
    'valid day' => ['2026-04-15', '2026-04-15'],
    'invalid day' => ['invalide', null],
]);
