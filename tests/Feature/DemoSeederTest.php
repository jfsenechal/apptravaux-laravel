<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskConflictService;
use App\Services\Tasks\TaskWorkloadService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;

use function Pest\Laravel\artisan;
use function Pest\Laravel\seed;
use function Pest\Laravel\travelTo;

function demoWorker(string $lastName): Employee
{
    return Employee::query()->where('last_name', $lastName)->sole();
}

it('prepares every situation of the filmed scenario', function (string $now) {
    travelTo(CarbonImmutable::parse($now));
    seed(DemoSeeder::class);

    $today = CarbonImmutable::today();
    $nextWorkday = DemoSeeder::workdayAfter($today);
    $conflicts = app(TaskConflictService::class);

    $awaiting = Task::query()->visibleTo(demoWorker('DELCOURT'))->awaitingFeedback()->sole();
    expect($awaiting->date->toDateString())->toBe($today->toDateString())
        ->and($awaiting->interventions)->toHaveCount(1);

    $huberty = demoWorker('HUBERTY');
    expect($conflicts->find($nextWorkday, [$huberty->id], DayPeriod::Morning))->toHaveCount(1)
        ->and($conflicts->find($nextWorkday, [$huberty->id], DayPeriod::Afternoon))->toBeEmpty()
        ->and(demoWorker('JADOT')->isAbsentOn($nextWorkday))->toBeTrue();

    $voirie = Employee::query()->whereRelation('teams', 'name', 'Voirie')->pluck('id')->all();
    expect($conflicts->find(DemoSeeder::freeDay($today), $voirie, DayPeriod::FullDay))->toBeEmpty();

    $extra = Task::factory()->create(['date' => $today, 'period' => DayPeriod::Afternoon]);
    $extra->employees()->attach(demoWorker('SERVAIS'));
    expect(app(TaskWorkloadService::class)->warningsFor($extra))->toHaveCount(1);
})->with([
    'midweek before a holiday' => '2026-12-23 10:00',
    'friday' => '2027-03-12 10:00',
    'weekend' => '2027-03-13 10:00',
    'last day of a long month' => '2027-03-31 10:00',
]);

it('never plans a worker twice at the same time', function () {
    travelTo(CarbonImmutable::parse('2026-12-23 10:00'));
    seed(DemoSeeder::class);

    $conflicts = app(TaskConflictService::class);
    $overlapping = Task::query()->with('employees')->get()->filter(
        fn (Task $task): bool => $conflicts->find($task->date, $task->employees->modelKeys(), $task->period, $task->id)->isNotEmpty(),
    );

    expect($overlapping)->toBeEmpty();
});

it('refuses a database that already holds data', function () {
    Employee::factory()->create();

    expect(fn () => seed(DemoSeeder::class))->toThrow(RuntimeException::class)
        ->and(Employee::query()->count())->toBe(1);
});

it('does not reset a database other than the demo one', function (string $environment) {
    app()->detectEnvironment(fn (): string => $environment);
    $user = User::factory()->create();

    artisan('app:reset-demo')->expectsOutputToContain('Refusé')->assertFailed();

    expect($user->fresh())->not->toBeNull();
})->with(['local', 'demo']);
