<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Models\Building;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

it('returns 401 without a token', function () {
    get('/api/v1/interventions')->assertUnauthorized();
});

it('refuses the workers signed in with the shared code', function () {
    $intervention = Intervention::factory()->create();
    Sanctum::actingAs(Employee::factory()->create());

    getJson('/api/v1/interventions')->assertForbidden();
    getJson("/api/v1/interventions/{$intervention->id}")->assertForbidden();
    getJson('/api/v1/intervention-options')->assertForbidden();
});

it('refuses the users without an intervention role', function () {
    Sanctum::actingAs(User::factory()->taskManager()->create());

    getJson('/api/v1/interventions')->assertForbidden();
    getJson('/api/v1/intervention-options')->assertForbidden();
});

it('only lists the interventions the user can see', function () {
    $contributor = User::factory()->contributeur()->create();
    $own = Intervention::factory()->inState(WorkflowState::AuteurChecking)->create(['user_id' => $contributor->id]);
    $other = Intervention::factory()->create();
    Sanctum::actingAs($contributor);

    expect(getJson('/api/v1/interventions?workflow_state=')->assertOk()->json('data.*.id'))->toBe([$own->id]);
    getJson("/api/v1/interventions/{$other->id}")->assertForbidden();
    getJson("/api/v1/interventions/{$own->id}")->assertOk()->assertJsonPath('data.workflow_state', 'auteur_checking');
});

it('sorts by priority, then by introduction date, by default', function () {
    $high = Priority::factory()->create(['level' => 3]);
    $low = Priority::factory()->create(['level' => 1]);
    $lowOld = Intervention::factory()->create(['priority_id' => $low->id, 'introduced_on' => '2026-01-01']);
    $highRecent = Intervention::factory()->create(['priority_id' => $high->id, 'introduced_on' => '2026-06-01']);
    $lowRecent = Intervention::factory()->create(['priority_id' => $low->id, 'introduced_on' => '2026-06-01']);
    Sanctum::actingAs(User::factory()->admin()->create());

    expect(getJson('/api/v1/interventions?is_archived=0')->json('data.*.id'))->toBe([$highRecent->id, $lowOld->id, $lowRecent->id])
        ->and(getJson('/api/v1/interventions?is_archived=0&sort=-id')->json('data.*.id'))->toBe([$lowRecent->id, $highRecent->id, $lowOld->id]);
});

it('applies the default filters of the panel when none is sent', function () {
    $category = Category::query()->firstOrCreate(['name' => Category::DEFAULT_NAME]);
    $default = Intervention::factory()->for($category)->create();
    Intervention::factory()->for($category)->inState(WorkflowState::AdminChecking)->create();
    Intervention::factory()->for($category)->create(['is_archived' => true]);
    Intervention::factory()->for($category)->create(['is_assigned_to_private' => true]);
    Intervention::factory()->for($category)->create(['execution_on' => now()->addWeek()->toDateString()]);
    $otherCategory = Intervention::factory()->create();
    Sanctum::actingAs(User::factory()->admin()->create());

    expect(getJson('/api/v1/interventions')->assertOk()->json('data.*.id'))->toBe([$default->id])
        ->and(getJson('/api/v1/interventions?sort=id&per_page=10')->json('data.*.id'))->toBe([$default->id])
        ->and(getJson('/api/v1/interventions?keyword=')->json('meta.total'))->toBe(6)
        ->and(getJson("/api/v1/interventions?category={$otherCategory->category_id}")->json('data.*.id'))->toBe([$otherCategory->id]);
});

it('applies the filters of the panel table', function (Closure $matching, Closure $other, string $query) {
    $expected = Intervention::factory()->create($matching());
    Intervention::factory()->create($other());
    Sanctum::actingAs(User::factory()->admin()->create());
    $query = strtr($query, ['{id}' => $expected->id, '{building_id}' => $expected->building_id]);

    expect(getJson("/api/v1/interventions?{$query}")->assertOk()->json('data.*.id'))->toBe([$expected->id]);
})->with([
    'keyword in the description' => [
        fn (): array => ['description' => 'Fuite au toit'],
        fn (): array => ['description' => 'Porte cassée'],
        'keyword=toit',
    ],
    'number' => [
        fn (): array => [],
        fn (): array => [],
        'id={id}',
    ],
    'building' => [
        fn (): array => ['building_id' => Building::factory()->create(['name' => 'Hôtel de ville'])->id],
        fn (): array => [],
        'building={building_id}',
    ],
    'introduction period' => [
        fn (): array => ['introduced_on' => '2026-03-10'],
        fn (): array => ['introduced_on' => '2026-05-10'],
        'introduced_from=2026-03-01&introduced_until=2026-03-31',
    ],
    'not archived' => [
        fn (): array => ['is_archived' => false],
        fn (): array => ['is_archived' => true],
        'is_archived=0',
    ],
    'assigned to a private company' => [
        fn (): array => ['is_assigned_to_private' => true],
        fn (): array => ['is_assigned_to_private' => false],
        'is_assigned_to_private=1',
    ],
    'workflow state' => [
        fn (): array => ['workflow_state' => WorkflowState::Refused],
        fn (): array => ['workflow_state' => WorkflowState::Published],
        'workflow_state=refused',
    ],
    'postponed only' => [
        fn (): array => ['execution_on' => now()->addWeek()->toDateString()],
        fn (): array => ['execution_on' => null],
        'postponed=1',
    ],
    'without the postponed ones' => [
        fn (): array => ['execution_on' => null],
        fn (): array => ['execution_on' => now()->addWeek()->toDateString()],
        'postponed=0',
    ],
    'awaiting the validation of the admin' => [
        fn (): array => ['workflow_state' => WorkflowState::AdminChecking],
        fn (): array => ['workflow_state' => WorkflowState::AuteurChecking],
        'awaiting_validation=1',
    ],
]);

it('filters on several statuses', function () {
    [$open, $running, $closed] = Status::factory()->count(3)->sequence(['name' => 'A'], ['name' => 'B'], ['name' => 'C'])->create();
    $first = Intervention::factory()->create(['status_id' => $open->id, 'introduced_on' => '2026-01-01']);
    $second = Intervention::factory()->create(['status_id' => $running->id, 'introduced_on' => '2026-01-02']);
    Intervention::factory()->create(['status_id' => $closed->id]);
    Sanctum::actingAs(User::factory()->admin()->create());

    $response = getJson("/api/v1/interventions?status[]={$open->id}&status[]={$running->id}&sort=introduced_on");

    expect($response->json('data.*.id'))->toBe([$first->id, $second->id]);
});

it('keeps the filters in the pagination links', function () {
    Intervention::factory()->count(2)->create(['is_archived' => false]);
    Sanctum::actingAs(User::factory()->admin()->create());

    getJson('/api/v1/interventions?is_archived=0&per_page=1')
        ->assertOk()
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('links.next', fn (string $next): bool => str_contains($next, 'is_archived=0'));
});

it('rejects an unknown sort', function () {
    Sanctum::actingAs(User::factory()->lecteur()->create());

    getJson('/api/v1/interventions?sort=description')->assertJsonValidationErrors('sort');
});

it('gives the choices of the filters', function () {
    Sanctum::actingAs(User::factory()->lecteur()->create());

    getJson('/api/v1/intervention-options')
        ->assertOk()
        ->assertJsonStructure(['data' => ['statuses', 'priorities', 'workflow_states', 'domains', 'categories', 'buildings', 'creators']])
        ->assertJsonPath('data.workflow_states.0', ['value' => 'auteur_checking', 'label' => 'En attente de validation par un auteur']);
});

it('tells the app whether the user may pick any status', function () {
    Sanctum::actingAs(User::factory()->auteur()->create());
    getJson('/api/v1/intervention-options')->assertJsonPath('data.can_pick_any_status', false);

    Sanctum::actingAs(User::factory()->redacteur()->create());
    getJson('/api/v1/intervention-options')->assertJsonPath('data.can_pick_any_status', true);
});
