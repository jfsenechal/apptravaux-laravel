<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\Pages\CreateIntervention;
use App\Filament\Resources\Interventions\Pages\EditIntervention;
use App\Models\Category;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use App\Notifications\Interventions\InterventionCreated;
use App\Notifications\Interventions\InterventionValidationRequested;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    Notification::fake();

    $this->nouveau = Status::factory()->initial()->create(['name' => 'Nouveau', 'position' => 1]);
    $this->enCours = Status::factory()->create(['name' => 'En cours', 'position' => 2]);
    $this->cloture = Status::factory()->create(['name' => 'Clôturé', 'position' => 3]);
    $this->category = Category::factory()->create(['name' => 'Intervention']);
    $this->priority = Priority::factory()->create(['name' => 'Normal', 'level' => 2]);

    $this->formData = fn (array $overrides = []): array => [
        'title' => 'Fuite au toit de la salle',
        'description' => "De l'eau coule dans la salle de réunion.",
        'category_id' => $this->category->id,
        'priority_id' => $this->priority->id,
        'status_id' => $this->nouveau->id,
        'introduced_on' => '2026-03-10',
        ...$overrides,
    ];
});

function createInterventionAs(User $user, array $data): Livewire\Features\SupportTesting\Testable
{
    actingAs($user);

    return livewire(CreateIntervention::class)
        ->fillForm($data)
        ->call('create');
}

it('starts at the auteur check when a contributeur creates it and mails notifiable auteurs', function () {
    $contributeur = User::factory()->contributeur()->create();
    $auteur = User::factory()->auteur()->create();
    $silentAuteur = User::factory()->auteur()->create(['notify_by_email' => false]);
    $admin = User::factory()->admin()->create();

    createInterventionAs($contributeur, ($this->formData)())->assertHasNoFormErrors();

    $intervention = Intervention::query()->sole();

    expect($intervention->workflow_state)->toBe(WorkflowState::AuteurChecking)
        ->and($intervention->user_id)->toBe($contributeur->id);

    Notification::assertSentTo($auteur, InterventionValidationRequested::class);
    Notification::assertNotSentTo([$silentAuteur, $admin, $contributeur], InterventionValidationRequested::class);
});

it('starts at the admin check for auteurs and redacteurs', function (Role $role) {
    $creator = User::factory()->withRoles($role)->create();
    $admin = User::factory()->admin()->create();

    createInterventionAs($creator, ($this->formData)())->assertHasNoFormErrors();

    expect(Intervention::query()->sole()->workflow_state)->toBe(WorkflowState::AdminChecking);

    Notification::assertSentTo($admin, InterventionValidationRequested::class);
    Notification::assertNotSentTo($creator, InterventionValidationRequested::class);
})->with([Role::Auteur, Role::Redacteur]);

it('publishes directly when an admin creates it and informs admins and redacteurs', function () {
    $admin = User::factory()->admin()->create();
    $redacteur = User::factory()->redacteur()->create();
    $auteur = User::factory()->auteur()->create();

    createInterventionAs($admin, ($this->formData)())->assertHasNoFormErrors();

    expect(Intervention::query()->sole()->workflow_state)->toBe(WorkflowState::Published);

    Notification::assertSentTo([$admin, $redacteur], InterventionCreated::class);
    Notification::assertNotSentTo($auteur, InterventionCreated::class);
});

it('uses the strongest role when the user has several', function () {
    $user = User::factory()->withRoles(Role::Contributeur, Role::Admin)->create();

    createInterventionAs($user, ($this->formData)())->assertHasNoFormErrors();

    expect(Intervention::query()->sole()->workflow_state)->toBe(WorkflowState::Published);
});

it('ignores a submitted workflow state and creator', function () {
    $contributeur = User::factory()->contributeur()->create();
    $other = User::factory()->admin()->create();

    createInterventionAs($contributeur, ($this->formData)([
        'workflow_state' => WorkflowState::Published->value,
        'user_id' => $other->id,
    ]))->assertHasNoFormErrors();

    $intervention = Intervention::query()->sole();

    expect($intervention->workflow_state)->toBe(WorkflowState::AuteurChecking)
        ->and($intervention->user_id)->toBe($contributeur->id);
});

it('lets contributeurs pick only the initial status', function () {
    $contributeur = User::factory()->contributeur()->create();

    createInterventionAs($contributeur, ($this->formData)(['status_id' => $this->enCours->id]))
        ->assertHasFormErrors(['status_id']);

    expect(Intervention::query()->count())->toBe(0);

    createInterventionAs($contributeur, ($this->formData)())->assertHasNoFormErrors();
});

it('keeps the current status when a contributeur saves an item moved forward by an admin', function () {
    $contributeur = User::factory()->contributeur()->create();
    $intervention = Intervention::factory()->inState(WorkflowState::AuteurChecking)->create([
        'user_id' => $contributeur->id,
        'status_id' => $this->enCours->id,
        'category_id' => $this->category->id,
        'priority_id' => $this->priority->id,
    ]);

    actingAs($contributeur);

    livewire(EditIntervention::class, ['record' => $intervention->id])
        ->call('save')
        ->assertHasNoFormErrors();

    livewire(EditIntervention::class, ['record' => $intervention->id])
        ->fillForm(['status_id' => $this->cloture->id])
        ->call('save')
        ->assertHasFormErrors(['status_id']);
});

it('lets redacteurs pick any status', function () {
    $redacteur = User::factory()->redacteur()->create();

    createInterventionAs($redacteur, ($this->formData)(['status_id' => $this->cloture->id]))->assertHasNoFormErrors();

    expect(Intervention::query()->sole()->status_id)->toBe($this->cloture->id);
});

it('validates the form data', function (array $overrides, array $errors) {
    createInterventionAs(User::factory()->admin()->create(), ($this->formData)($overrides))
        ->assertHasFormErrors($errors);

    expect(Intervention::query()->count())->toBe(0);
})->with([
    '`title` is required' => [['title' => null], ['title' => 'required']],
    '`title` is min 5' => [['title' => 'abc'], ['title' => 'min']],
    '`title` is max 255' => [['title' => Str::random(256)], ['title' => 'max']],
    '`description` is required' => [['description' => null], ['description' => 'required']],
    '`category_id` is required' => [['category_id' => null], ['category_id' => 'required']],
    '`priority_id` is required' => [['priority_id' => null], ['priority_id' => 'required']],
    '`status_id` is required' => [['status_id' => null], ['status_id' => 'required']],
    '`introduced_on` is required' => [['introduced_on' => null], ['introduced_on' => 'required']],
    '`labour_cost` is numeric' => [['labour_cost' => 'beaucoup'], ['labour_cost' => 'numeric']],
    '`labour_cost` is min 0' => [['labour_cost' => -5], ['labour_cost' => 'min']],
]);

it('forbids lecteurs from creating', function () {
    actingAs(User::factory()->lecteur()->create());

    livewire(CreateIntervention::class)->assertForbidden();
});
