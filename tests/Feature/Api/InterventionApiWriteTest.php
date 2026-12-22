<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Models\Category;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use App\Notifications\Interventions\InterventionValidationRequested;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    $this->initialStatus = Status::factory()->initial()->create(['name' => 'Nouveau']);
    $this->otherStatus = Status::factory()->create(['name' => 'En cours']);

    $this->payload = fn (array $overrides = []): array => [
        'title' => 'Fuite au toit de la salle',
        'description' => "De l'eau coule dans la salle de réunion.",
        'category_id' => Category::factory()->create()->id,
        'priority_id' => Priority::factory()->create()->id,
        'status_id' => $this->initialStatus->id,
        'introduced_on' => '2026-03-10',
        ...$overrides,
    ];
});

it('creates an intervention in the workflow state of its creator and asks for validation', function () {
    Notification::fake();
    $contributeur = User::factory()->contributeur()->create();
    $auteur = User::factory()->auteur()->create();
    Sanctum::actingAs($contributeur);

    postJson('/api/v1/interventions', ($this->payload)(['labour_cost' => 120.5, 'needs_visit' => true]))
        ->assertCreated()
        ->assertJsonPath('data.title', 'Fuite au toit de la salle')
        ->assertJsonPath('data.workflow_state', 'auteur_checking')
        ->assertJsonPath('data.creator.id', $contributeur->id)
        ->assertJsonPath('data.labour_cost', '120.50')
        ->assertJsonPath('data.is_archived', false)
        ->assertJsonPath('data.can_update', true);

    $intervention = Intervention::query()->sole();
    expect($intervention->user_id)->toBe($contributeur->id)
        ->and($intervention->workflow_state)->toBe(WorkflowState::AuteurChecking)
        ->and($intervention->needs_visit)->toBeTrue()
        ->and($intervention->is_transmitted)->toBeFalse();
    Notification::assertSentTo($auteur, InterventionValidationRequested::class);
});

it('refuses to create for a lecteur and for the workers', function (Closure $account) {
    Sanctum::actingAs($account());

    postJson('/api/v1/interventions', ($this->payload)())->assertForbidden();

    expect(Intervention::query()->count())->toBe(0);
})->with([
    'lecteur' => fn (): User => User::factory()->lecteur()->create(),
    'worker' => fn (): Employee => Employee::factory()->create(),
]);

it('requires the fields of the panel form', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    postJson('/api/v1/interventions', [])
        ->assertJsonValidationErrors(['title', 'description', 'category_id', 'priority_id', 'status_id', 'introduced_on']);
});

it('rejects invalid values', function (array $overrides, string $field) {
    Sanctum::actingAs(User::factory()->admin()->create());

    postJson('/api/v1/interventions', ($this->payload)($overrides))->assertJsonValidationErrors($field);
})->with([
    'short title' => [['title' => 'Toit'], 'title'],
    'date in another format' => [['introduced_on' => '10/03/2026'], 'introduced_on'],
    'negative cost' => [['material_cost' => -1], 'material_cost'],
    'more than two decimals' => [['labour_cost' => 10.555], 'labour_cost'],
    'unknown building' => [['building_id' => 999], 'building_id'],
]);

it('only lets admins and redacteurs pick a status other than the initial one', function () {
    Sanctum::actingAs(User::factory()->auteur()->create());

    postJson('/api/v1/interventions', ($this->payload)(['status_id' => $this->otherStatus->id]))
        ->assertJsonValidationErrors(['status_id' => "Vous ne pouvez choisir que l'état initial."]);

    Sanctum::actingAs(User::factory()->redacteur()->create());

    postJson('/api/v1/interventions', ($this->payload)(['status_id' => $this->otherStatus->id]))->assertCreated();
});

it('keeps the current status of an intervention when an auteur updates it', function () {
    $auteur = User::factory()->auteur()->create();
    $intervention = Intervention::factory()->create(['user_id' => $auteur->id, 'status_id' => $this->otherStatus->id]);
    Sanctum::actingAs($auteur);

    putJson("/api/v1/interventions/{$intervention->id}", ($this->payload)(['status_id' => $this->otherStatus->id]))->assertOk();
});

it('replaces the whole intervention on update', function () {
    $admin = User::factory()->admin()->create();
    $intervention = Intervention::factory()->create([
        'assignment' => 'Équipe toiture',
        'is_transmitted' => true,
        'workflow_state' => WorkflowState::AdminChecking,
    ]);
    Sanctum::actingAs($admin);

    putJson("/api/v1/interventions/{$intervention->id}", ($this->payload)(['title' => 'Fuite réparée au toit']))
        ->assertOk()
        ->assertJsonPath('data.title', 'Fuite réparée au toit');

    $intervention->refresh();
    expect($intervention->assignment)->toBeNull()
        ->and($intervention->is_transmitted)->toBeFalse()
        ->and($intervention->workflow_state)->toBe(WorkflowState::AdminChecking)
        ->and($intervention->user_id)->not->toBe($admin->id);
});

it('lets a contributeur change only their own interventions', function () {
    $contributeur = User::factory()->contributeur()->create();
    $own = Intervention::factory()->create(['user_id' => $contributeur->id]);
    $other = Intervention::factory()->create(['title' => 'Porte cassée du hall']);
    Sanctum::actingAs($contributeur);

    putJson("/api/v1/interventions/{$own->id}", ($this->payload)())->assertOk();
    putJson("/api/v1/interventions/{$other->id}", ($this->payload)())->assertForbidden();
    deleteJson("/api/v1/interventions/{$other->id}")->assertForbidden();

    expect($other->refresh()->title)->toBe('Porte cassée du hall');
});

it('deletes an intervention with its documents', function () {
    $intervention = Intervention::factory()->create();
    $document = Document::factory()->for($intervention)->create();
    Sanctum::actingAs(User::factory()->redacteur()->create());

    deleteJson("/api/v1/interventions/{$intervention->id}")->assertNoContent();

    assertModelMissing($intervention);
    assertModelMissing($document);
});
