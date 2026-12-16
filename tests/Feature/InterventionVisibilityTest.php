<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Filament\Resources\Interventions\Pages\ListInterventions;
use App\Models\Intervention;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->users = [
        'A' => User::factory()->admin()->create(),
        'R' => User::factory()->redacteur()->create(),
        'Au' => User::factory()->auteur()->create(),
        'C1' => User::factory()->contributeur()->create(),
        'C2' => User::factory()->contributeur()->create(),
        'L' => User::factory()->lecteur()->create(),
        'P' => User::factory()->planning()->create(),
    ];

    $make = fn (string $creator, WorkflowState $state): Intervention => Intervention::factory()
        ->inState($state)
        ->create(['user_id' => $this->users[$creator]->id]);

    $this->interventions = [
        'i1' => $make('A', WorkflowState::Published),
        'i2' => $make('C1', WorkflowState::AuteurChecking),
        'i3' => $make('R', WorkflowState::AdminChecking),
        'i4' => $make('Au', WorkflowState::AdminChecking),
        'i5' => $make('C2', WorkflowState::Refused),
        'i6' => $make('C2', WorkflowState::Published),
    ];
});

it('applies the visibility rule per role', function (string $user, array $visible) {
    $expected = collect($visible)->sort()->values()->all();

    $actual = Intervention::query()
        ->visibleTo($this->users[$user])
        ->pluck('id')
        ->map(fn (int $id): string => array_search($id, array_map(fn (Intervention $i): int => $i->id, $this->interventions), true))
        ->sort()
        ->values()
        ->all();

    expect($actual)->toBe($expected);
})->with([
    'admin sees everything' => ['A', ['i1', 'i2', 'i3', 'i4', 'i5', 'i6']],
    'redacteur' => ['R', ['i1', 'i3', 'i6']],
    'auteur' => ['Au', ['i1', 'i2', 'i4', 'i6']],
    'contributeur 1' => ['C1', ['i2']],
    'contributeur 2' => ['C2', ['i5', 'i6']],
    'lecteur' => ['L', ['i1', 'i6']],
    'planning only' => ['P', []],
]);

it('lists only visible interventions on the table', function () {
    actingAs($this->users['R']);

    livewire(ListInterventions::class)
        ->loadTable()
        ->removeTableFilters()
        ->assertCanSeeTableRecords([$this->interventions['i1'], $this->interventions['i3'], $this->interventions['i6']])
        ->assertCanNotSeeTableRecords([$this->interventions['i2'], $this->interventions['i4'], $this->interventions['i5']]);
});

it('lists refused interventions through the validation filter', function () {
    actingAs($this->users['C2']);

    livewire(ListInterventions::class)
        ->loadTable()
        ->removeTableFilter('category')
        ->filterTable('workflow_state', WorkflowState::Refused->value)
        ->assertCanSeeTableRecords([$this->interventions['i5']])
        ->assertCanNotSeeTableRecords([$this->interventions['i6']]);
});

it('forbids planning-only users from the intervention list', function () {
    actingAs($this->users['P']);

    $this->get(InterventionResource::getUrl('index'))->assertForbidden();
});

it('protects direct access to the view page', function (string $user, string $intervention, int $status) {
    actingAs($this->users[$user]);

    $this->get(InterventionResource::getUrl('view', ['record' => $this->interventions[$intervention]]))
        ->assertStatus($status);
})->with([
    'contributeur cannot view a published item of someone else' => ['C1', 'i6', 404],
    'lecteur cannot view a pending item' => ['L', 'i3', 404],
    'lecteur can view a published item' => ['L', 'i1', 200],
]);

it('restricts editing', function (string $user, string $intervention, int $status) {
    actingAs($this->users[$user]);

    $this->get(InterventionResource::getUrl('edit', ['record' => $this->interventions[$intervention]]))
        ->assertStatus($status);
})->with([
    'contributeur edits own item' => ['C1', 'i2', 200],
    'contributeur cannot edit a published item of someone else' => ['C1', 'i6', 404],
    'redacteur edits any visible item' => ['R', 'i1', 200],
    'lecteur cannot edit' => ['L', 'i1', 403],
]);

it('denies the view ability outside the visibility rule', function () {
    expect($this->users['C1']->can('view', $this->interventions['i6']))->toBeFalse()
        ->and($this->users['L']->can('view', $this->interventions['i3']))->toBeFalse()
        ->and($this->users['Au']->can('view', $this->interventions['i2']))->toBeTrue();
});
