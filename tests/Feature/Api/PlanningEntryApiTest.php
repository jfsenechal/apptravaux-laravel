<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Models\Absence;
use App\Models\Employee;
use App\Models\PlanningEntry;
use App\Models\Team;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertModelExists;
use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function taskFor(Employee $worker, array $attributes = []): PlanningEntry
{
    return PlanningEntry::factory()->hasAttached($worker, relationship: 'employees')->create($attributes);
}

function taskPayload(Employee $worker, array $overrides = []): array
{
    return [
        'date' => '2026-04-15',
        'period' => 'morning',
        'is_eligible' => true,
        'description' => 'Tonte du terrain de football',
        'locations' => ['Rue du Parc 12', 'Dépôt'],
        'employee_ids' => [$worker->id],
        ...$overrides,
    ];
}

it('returns 401 without a token, even when JSON is not requested', function () {
    get('/api/v1/planning-entries')->assertUnauthorized()->assertJsonStructure(['message']);
});

describe('workers', function () {
    it('lists only their own tasks of the period, in order', function () {
        $worker = Employee::factory()->create();
        $afternoon = taskFor($worker, ['date' => '2026-04-15', 'period' => DayPeriod::Afternoon]);
        $morning = taskFor($worker, ['date' => '2026-04-15', 'period' => DayPeriod::Morning]);
        taskFor($worker, ['date' => '2026-04-20']);
        taskFor(Employee::factory()->create(), ['date' => '2026-04-15']);
        Sanctum::actingAs($worker);

        $response = getJson('/api/v1/planning-entries?from=2026-04-13&to=2026-04-19')->assertOk();

        expect($response->json('data.*.id'))->toBe([$morning->id, $afternoon->id]);
    });

    it('lists the tasks that are not eligible too, but only lets them report on the eligible ones', function () {
        $worker = Employee::factory()->create();
        $notEligible = taskFor($worker, ['date' => '2026-04-14', 'is_eligible' => false]);
        $eligible = taskFor($worker, ['date' => '2026-04-15', 'is_eligible' => true]);
        Sanctum::actingAs($worker);

        $response = getJson('/api/v1/planning-entries?from=2026-04-13&to=2026-04-19')->assertOk();

        expect($response->json('data.*.id'))->toBe([$notEligible->id, $eligible->id])
            ->and($response->json('data.*.can.give_feedback'))->toBe([false, true]);
    });

    it('lists the tasks awaiting feedback without a period', function () {
        $this->travelTo('2026-04-15 10:00');
        $worker = Employee::factory()->create();
        $awaiting = taskFor($worker, ['date' => '2026-04-15']);
        taskFor($worker, ['date' => '2026-04-16']);
        taskFor($worker, ['date' => '2026-04-14', 'duration_minutes' => 60]);
        taskFor($worker, ['date' => '2026-04-14', 'is_eligible' => false]);
        Sanctum::actingAs($worker);

        $response = getJson('/api/v1/planning-entries?awaiting_feedback=1')->assertOk();

        expect($response->json('data.*.id'))->toBe([$awaiting->id]);
    });

    it('requires a period otherwise', function () {
        Sanctum::actingAs(Employee::factory()->create());

        getJson('/api/v1/planning-entries')->assertJsonValidationErrors(['from', 'to']);
    });

    it('shows an own task but returns 404 for the task of somebody else', function () {
        $worker = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);
        $own = taskFor($worker, ['location' => 'Rue du Parc 12 ; Dépôt']);
        $other = taskFor(Employee::factory()->create());
        Sanctum::actingAs($worker);

        getJson("/api/v1/planning-entries/{$own->id}")
            ->assertOk()
            ->assertJsonPath('data.locations', ['Rue du Parc 12', 'Dépôt'])
            ->assertJsonPath('data.employees', [['id' => $worker->id, 'name' => 'Dupont Alain']])
            ->assertJsonPath('data.can', ['update' => false, 'delete' => false, 'give_feedback' => true]);
        getJson("/api/v1/planning-entries/{$other->id}")->assertNotFound();
    });

    it('saves the feedback on an eligible task without exposing the absences', function () {
        $worker = Employee::factory()->create();
        $entry = taskFor($worker, ['date' => '2026-04-15']);
        Absence::factory()->for($worker)->create(['starts_on' => '2026-04-16', 'ends_on' => '2026-04-16']);
        Sanctum::actingAs($worker);

        putJson("/api/v1/planning-entries/{$entry->id}/feedback", ['date' => '2026-04-16', 'duration_minutes' => 135, 'feedback_comment' => 'Haie plus longue que prévu'])
            ->assertOk()
            ->assertJsonPath('data.has_feedback', true)
            ->assertJsonPath('data.feedback_comment', 'Haie plus longue que prévu')
            ->assertJsonPath('data.feedback_by.id', $worker->id)
            ->assertJsonMissingPath('warnings');

        expect($entry->refresh())
            ->duration_minutes->toBe(135)
            ->feedback_employee_id->toBe($worker->id)
            ->feedback_comment->toBe('Haie plus longue que prévu')
            ->date->toDateString()->toBe('2026-04-16');
    });

    it('refuses the feedback on a task that is not eligible or not theirs', function () {
        $worker = Employee::factory()->create();
        $notEligible = taskFor($worker, ['is_eligible' => false]);
        $notTheirs = taskFor(Employee::factory()->create());
        Sanctum::actingAs($worker);
        $feedback = ['date' => '2026-04-15', 'duration_minutes' => 60];

        putJson("/api/v1/planning-entries/{$notEligible->id}/feedback", $feedback)
            ->assertForbidden()
            ->assertJsonPath('message', 'Seules les tâches éligibles attendent un retour.');
        putJson("/api/v1/planning-entries/{$notTheirs->id}/feedback", $feedback)->assertNotFound();

        expect([$notEligible->refresh()->duration_minutes, $notTheirs->refresh()->duration_minutes])->toBe([null, null]);
    });

    it('rejects an invalid duration', function (mixed $duration) {
        $worker = Employee::factory()->create();
        $entry = taskFor($worker);
        Sanctum::actingAs($worker);

        putJson("/api/v1/planning-entries/{$entry->id}/feedback", ['date' => '2026-04-15', 'duration_minutes' => $duration])
            ->assertJsonValidationErrors('duration_minutes');
    })->with([0, 1441, null]);

    it('rejects a comment longer than 2000 characters', function () {
        $worker = Employee::factory()->create();
        $entry = taskFor($worker);
        Sanctum::actingAs($worker);

        putJson("/api/v1/planning-entries/{$entry->id}/feedback", ['date' => '2026-04-15', 'duration_minutes' => 60, 'feedback_comment' => str_repeat('a', 2001)])
            ->assertJsonValidationErrors('feedback_comment');
    });

    it('returns 403 when they try to manage the planning', function () {
        $worker = Employee::factory()->create();
        $entry = taskFor($worker);
        Sanctum::actingAs($worker);

        postJson('/api/v1/planning-entries', taskPayload($worker))->assertForbidden();
        putJson("/api/v1/planning-entries/{$entry->id}", taskPayload($worker))->assertForbidden();
        deleteJson("/api/v1/planning-entries/{$entry->id}")->assertForbidden();
        getJson('/api/v1/planning-options')->assertForbidden();

        assertModelExists($entry);
        assertDatabaseCount('planning_entries', 1);
    });
});

describe('planners', function () {
    it('creates a task and returns the warnings', function () {
        $planner = User::factory()->planning()->create();
        $worker = Employee::factory()->create();
        Absence::factory()->for($worker)->create(['starts_on' => '2026-04-15', 'ends_on' => '2026-04-15']);
        Sanctum::actingAs($planner);

        $response = postJson('/api/v1/planning-entries', taskPayload($worker))
            ->assertCreated()
            ->assertJsonPath('data.locations', ['Rue du Parc 12', 'Dépôt'])
            ->assertJsonCount(1, 'warnings');

        $entry = PlanningEntry::query()->findOrFail($response->json('data.id'));
        expect($entry->user_id)->toBe($planner->id)
            ->and($entry->period)->toBe(DayPeriod::Morning)
            ->and($entry->employees->modelKeys())->toBe([$worker->id]);
    });

    it('rejects an overlapping task and writes nothing', function () {
        $worker = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);
        $existing = taskFor($worker, ['date' => '2026-04-15', 'period' => DayPeriod::Morning]);
        Sanctum::actingAs(User::factory()->planning()->create());

        postJson('/api/v1/planning-entries', taskPayload($worker, ['period' => 'full_day']))
            ->assertJsonValidationErrors(['period' => "Chevauchement : Dupont Alain avec la tâche n°{$existing->id} (Matin)"]);

        assertDatabaseCount('planning_entries', 1);
    });

    it('requires the fields of a task', function () {
        Sanctum::actingAs(User::factory()->planning()->create());

        postJson('/api/v1/planning-entries', [])
            ->assertJsonValidationErrors(['date', 'period', 'is_eligible', 'description', 'employee_ids']);
    });

    it('updates an own task without conflicting with itself', function () {
        $planner = User::factory()->planning()->create();
        $replacement = Employee::factory()->create();
        $worker = Employee::factory()->create();
        $entry = taskFor($worker, ['user_id' => $planner->id, 'date' => '2026-04-15']);
        Sanctum::actingAs($planner);

        putJson("/api/v1/planning-entries/{$entry->id}", taskPayload($worker, [
            'period' => 'full_day',
            'employee_ids' => [$worker->id, $replacement->id],
        ]))->assertOk()->assertJsonCount(2, 'data.employees');

        expect($entry->refresh()->period)->toBe(DayPeriod::FullDay);
    });

    it('deletes an own task but returns 403 for the task of another planner', function () {
        $planner = User::factory()->planning()->create();
        $own = PlanningEntry::factory()->for($planner, 'creator')->create();
        $other = PlanningEntry::factory()->create();
        Sanctum::actingAs($planner);

        deleteJson("/api/v1/planning-entries/{$own->id}")->assertNoContent();
        deleteJson("/api/v1/planning-entries/{$other->id}")->assertForbidden();
        putJson("/api/v1/planning-entries/{$other->id}", [])->assertForbidden();

        assertModelMissing($own);
        assertModelExists($other);
    });

    it('no longer credits the worker once a planner corrects the feedback', function () {
        $planner = User::factory()->planning()->create();
        $worker = Employee::factory()->create();
        $entry = taskFor($worker, ['user_id' => $planner->id, 'duration_minutes' => 60, 'feedback_employee_id' => $worker->id]);
        Sanctum::actingAs($planner);

        putJson("/api/v1/planning-entries/{$entry->id}/feedback", ['date' => '2026-04-15', 'duration_minutes' => 90])
            ->assertOk()
            ->assertJsonPath('data.feedback_by', null);

        expect($entry->refresh())
            ->duration_minutes->toBe(90)
            ->feedback_employee_id->toBeNull();
    });

    it('lists the choices of the task form', function () {
        $worker = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);
        Team::factory()->hasAttached($worker)->create(['name' => 'Voirie']);
        Sanctum::actingAs(User::factory()->planning()->create());

        getJson('/api/v1/planning-options')
            ->assertOk()
            ->assertJsonPath('data.employees', [['id' => $worker->id, 'name' => 'Dupont Alain']])
            ->assertJsonPath('data.teams.0.employee_ids', [$worker->id])
            ->assertJsonCount(3, 'data.periods');
    });
});

it('returns 403 to a user who lost access to the planning', function () {
    Sanctum::actingAs(User::factory()->lecteur()->create());

    getJson('/api/v1/planning-entries?from=2026-04-13&to=2026-04-19')->assertForbidden();
});
