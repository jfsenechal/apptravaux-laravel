<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\Pages\ListInterventions;
use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;
use App\Notifications\Interventions\InterventionArchived;
use App\Notifications\Interventions\InterventionDecided;
use App\Notifications\Interventions\InterventionInformationRequested;
use App\Notifications\Interventions\InterventionValidationRequested;
use App\Services\InterventionWorkflowService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelTo;
use function Pest\Livewire\livewire;

beforeEach(function () {
    Notification::fake();
    travelTo('2026-03-10 09:00:00');

    $this->admin = User::factory()->admin()->create();
    $this->redacteur = User::factory()->redacteur()->create();
    $this->auteur = User::factory()->auteur()->create();
    $this->contributeur = User::factory()->contributeur()->create();
});

function pendingIntervention(User $creator, WorkflowState $state): Intervention
{
    return Intervention::factory()->inState($state)->create(['user_id' => $creator->id]);
}

function viewPage(User $actor, Intervention $intervention): Livewire\Features\SupportTesting\Testable
{
    actingAs($actor);

    return livewire(ViewIntervention::class, ['record' => $intervention->id]);
}

it('moves an item to the admin check when an auteur accepts it', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AuteurChecking);

    viewPage($this->auteur, $intervention)
        ->callAction('accept', data: ['message' => 'OK chef'])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $intervention->refresh();

    expect($intervention->workflow_state)->toBe(WorkflowState::AdminChecking)
        ->and($intervention->validated_on)->toBeNull()
        ->and($intervention->followUps()->sole())
        ->user_id->toBe($this->auteur->id)
        ->content->toBe('OK chef');

    Notification::assertSentTo([$this->auteur, $this->contributeur], InterventionDecided::class);
    Notification::assertNotSentTo([$this->admin, $this->redacteur], InterventionDecided::class);
    Notification::assertSentTo($this->admin, InterventionValidationRequested::class);
});

it('publishes an item when an admin accepts it', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AdminChecking);

    livewire(ListInterventions::class, ['activeTab' => 'a_valider'])
        ->loadTable()
        ->callAction(TestAction::make('accept')->table($intervention), data: ['message' => ''])
        ->assertHasNoFormErrors();

    $intervention->refresh();

    expect($intervention->workflow_state)->toBe(WorkflowState::Published)
        ->and($intervention->validated_on->toDateString())->toBe('2026-03-10')
        ->and(FollowUp::query()->count())->toBe(0);

    Notification::assertSentTo(
        [$this->admin, $this->redacteur, $this->auteur, $this->contributeur],
        InterventionDecided::class,
        fn (InterventionDecided $notification): bool => $notification->result === InterventionDecided::ACCEPTED,
    );
});

it('does not let an auteur accept an item awaiting the admin', function () {
    $intervention = pendingIntervention($this->auteur, WorkflowState::AdminChecking);

    viewPage($this->auteur, $intervention)->assertActionHidden('accept');

    expect(fn () => app(InterventionWorkflowService::class)->accept($intervention, $this->auteur))
        ->toThrow(AuthorizationException::class);

    expect($intervention->refresh()->workflow_state)->toBe(WorkflowState::AdminChecking);
    Notification::assertNothingSent();
});

it('refuses an item of a contributeur without informing redacteurs', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AdminChecking);

    viewPage($this->admin, $intervention)
        ->callAction('refuse', data: ['message' => 'Hors compétence'])
        ->assertHasNoFormErrors();

    expect($intervention->refresh()->workflow_state)->toBe(WorkflowState::Refused);
    $this->assertModelExists($intervention);

    Notification::assertSentTo([$this->admin, $this->auteur, $this->contributeur], InterventionDecided::class);
    Notification::assertNotSentTo($this->redacteur, InterventionDecided::class);
});

it('informs redacteurs when refusing an item of a redacteur', function () {
    $otherRedacteur = User::factory()->redacteur()->create();
    $intervention = pendingIntervention($otherRedacteur, WorkflowState::AdminChecking);

    viewPage($this->admin, $intervention)->callAction('refuse', data: []);

    Notification::assertSentTo([$this->redacteur, $otherRedacteur, $this->auteur, $this->admin], InterventionDecided::class);
});

it('requires a message to request information', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AdminChecking);

    viewPage($this->admin, $intervention)
        ->callAction('requestInformation', data: ['message' => ''])
        ->assertHasFormErrors(['message' => 'required']);

    expect($intervention->refresh()->workflow_state)->toBe(WorkflowState::AdminChecking);
});

it('sends an item back to the auteur check when information is requested', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AdminChecking);

    viewPage($this->admin, $intervention)
        ->callAction('requestInformation', data: ['message' => 'Quel local ?'])
        ->assertHasNoFormErrors();

    expect($intervention->refresh()->workflow_state)->toBe(WorkflowState::AuteurChecking);

    Notification::assertSentTo([$this->contributeur, $this->auteur], InterventionInformationRequested::class);
    Notification::assertNotSentTo([$this->admin, $this->redacteur], InterventionInformationRequested::class);
});

it('keeps a redacteur item at the admin check when information is requested', function () {
    $intervention = pendingIntervention($this->redacteur, WorkflowState::AdminChecking);

    viewPage($this->admin, $intervention)
        ->callAction('requestInformation', data: ['message' => 'Quel local ?'])
        ->assertHasNoFormErrors();

    expect($intervention->refresh()->workflow_state)->toBe(WorkflowState::AdminChecking);

    Notification::assertSentTo($this->redacteur, InterventionInformationRequested::class);
    Notification::assertNotSentTo($this->auteur, InterventionInformationRequested::class);
});

it('postpones an item to a future date', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AdminChecking);

    viewPage($this->admin, $intervention)
        ->callAction('postpone', data: ['execution_on' => '2026-03-10'])
        ->assertHasFormErrors(['execution_on' => 'after']);

    viewPage($this->admin, $intervention)
        ->callAction('postpone', data: ['execution_on' => '2026-03-11'])
        ->assertHasNoFormErrors();

    $intervention->refresh();

    expect($intervention->workflow_state)->toBe(WorkflowState::Published)
        ->and($intervention->execution_on->toDateString())->toBe('2026-03-11')
        ->and($intervention->validated_on->toDateString())->toBe('2026-03-10');

    Notification::assertSentTo(
        $this->contributeur,
        InterventionDecided::class,
        fn (InterventionDecided $notification): bool => $notification->result === InterventionDecided::POSTPONED,
    );

    livewire(ListInterventions::class, ['activeTab' => 'reportees'])->loadTable()->assertCanSeeTableRecords([$intervention]);
    livewire(ListInterventions::class)->loadTable()->assertCanNotSeeTableRecords([$intervention]);

    travelTo('2026-03-12 09:00:00');

    livewire(ListInterventions::class)->loadTable()->assertCanSeeTableRecords([$intervention]);
});

it('archives an item and forces it to published', function () {
    $intervention = pendingIntervention($this->redacteur, WorkflowState::AdminChecking);

    viewPage($this->redacteur, $intervention)->callAction('archive');

    $intervention->refresh();

    expect($intervention->is_archived)->toBeTrue()
        ->and($intervention->workflow_state)->toBe(WorkflowState::Published);

    Notification::assertSentTo([$this->admin, $this->redacteur], InterventionArchived::class);
    Notification::assertNotSentTo([$this->auteur, $this->contributeur], InterventionArchived::class);
});

it('does not let a contributeur archive', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AuteurChecking);

    viewPage($this->contributeur, $intervention)->assertActionHidden('archive');

    expect(fn () => app(InterventionWorkflowService::class)->archive($intervention, $this->contributeur))
        ->toThrow(AuthorizationException::class);

    expect($intervention->refresh()->is_archived)->toBeFalse();
});

it('unarchives an item and keeps its state', function () {
    $intervention = Intervention::factory()->create(['is_archived' => true, 'user_id' => $this->contributeur->id]);

    viewPage($this->admin, $intervention)->callAction('unarchive');

    $intervention->refresh();

    expect($intervention->is_archived)->toBeFalse()
        ->and($intervention->workflow_state)->toBe(WorkflowState::Published);
});

it('hides decisions on archived items', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AdminChecking);
    $intervention->update(['is_archived' => true]);

    viewPage($this->admin, $intervention)
        ->assertActionHidden('accept')
        ->assertActionHidden('refuse');
});

it('leaves the auteur check to the auteurs', function () {
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AuteurChecking);

    viewPage($this->admin, $intervention)
        ->assertActionHidden('accept')
        ->assertActionHidden('refuse')
        ->assertActionHidden('postpone')
        ->assertActionHidden('requestInformation');

    $workflow = app(InterventionWorkflowService::class);

    expect(fn () => $workflow->accept($intervention, $this->admin))->toThrow(AuthorizationException::class)
        ->and(fn () => $workflow->refuse($intervention, $this->admin))->toThrow(AuthorizationException::class)
        ->and(fn () => $workflow->postpone($intervention, $this->admin, today()->addDay()))->toThrow(AuthorizationException::class)
        ->and($intervention->refresh()->workflow_state)->toBe(WorkflowState::AuteurChecking);

    Notification::assertNothingSent();
});

it('lists for each role only the items waiting for its own decision', function () {
    $forAuteur = pendingIntervention($this->contributeur, WorkflowState::AuteurChecking);
    $forAdmin = pendingIntervention($this->contributeur, WorkflowState::AdminChecking);

    actingAs($this->admin);
    livewire(ListInterventions::class, ['activeTab' => 'a_valider'])
        ->loadTable()
        ->assertCanSeeTableRecords([$forAdmin])
        ->assertCanNotSeeTableRecords([$forAuteur]);

    actingAs($this->auteur);
    livewire(ListInterventions::class, ['activeTab' => 'a_valider'])
        ->loadTable()
        ->assertCanSeeTableRecords([$forAuteur])
        ->assertCanNotSeeTableRecords([$forAdmin]);
});

it('goes through both steps for a user who is auteur and admin', function () {
    $this->admin->roles = [App\Enums\Role::Admin, App\Enums\Role::Auteur];
    $this->admin->save();
    $intervention = pendingIntervention($this->contributeur, WorkflowState::AuteurChecking);
    $workflow = app(InterventionWorkflowService::class);

    $workflow->accept($intervention, $this->admin);
    expect($intervention->refresh()->workflow_state)->toBe(WorkflowState::AdminChecking);

    $workflow->accept($intervention, $this->admin);
    expect($intervention->refresh()->workflow_state)->toBe(WorkflowState::Published);
});
