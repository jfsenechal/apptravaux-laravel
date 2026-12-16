<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\Pages\ListInterventions;
use App\Models\Category;
use App\Models\Intervention;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    actingAs(User::factory()->admin()->create());

    $this->category = Category::query()->firstOrCreate(['name' => Category::DEFAULT_NAME]);
    $this->published = Intervention::factory()->for($this->category)->create();
    $this->pending = Intervention::factory()->for($this->category)->inState(WorkflowState::AdminChecking)->create();
    $this->otherCategory = Intervention::factory()->create();
});

it('lists the published items of the default category first', function () {
    livewire(ListInterventions::class)
        ->loadTable()
        ->assertSet('tableFilters.category.value', $this->category->id)
        ->assertSet('tableFilters.workflow_state.value', WorkflowState::Published->value)
        ->assertCanSeeTableRecords([$this->published])
        ->assertCanNotSeeTableRecords([$this->pending, $this->otherCategory]);
});

it('drops the default filters on the tabs and restores them on the way back', function () {
    livewire(ListInterventions::class)
        ->loadTable()
        ->filterTable('priority', $this->published->priority_id)
        ->set('activeTab', 'a_valider')
        ->assertSet('tableFilters.workflow_state.value', null)
        ->assertSet('tableFilters.priority.value', $this->published->priority_id)
        ->removeTableFilter('priority')
        ->assertCanSeeTableRecords([$this->pending])
        ->set('activeTab', null)
        ->assertCanSeeTableRecords([$this->published])
        ->assertCanNotSeeTableRecords([$this->pending, $this->otherCategory]);
});

it('starts again from the default filters on each visit but remembers the others', function () {
    livewire(ListInterventions::class)
        ->filterTable('priority', $this->published->priority_id)
        ->removeTableFilter('category')
        ->removeTableFilter('workflow_state');

    livewire(ListInterventions::class)
        ->assertSet('tableFilters.category.value', $this->category->id)
        ->assertSet('tableFilters.workflow_state.value', WorkflowState::Published->value)
        ->assertSet('tableFilters.priority.value', $this->published->priority_id);
});

it('restores the default filters when the filters are reset', function () {
    livewire(ListInterventions::class)
        ->removeTableFilters()
        ->assertSet('tableFilters.category.value', null)
        ->call('resetTableFiltersForm')
        ->assertSet('tableFilters.category.value', $this->category->id)
        ->assertSet('tableFilters.workflow_state.value', WorkflowState::Published->value);
});

it('keeps the filters given in the URL', function () {
    livewire(ListInterventions::class, ['tableFilters' => ['workflow_state' => ['value' => WorkflowState::AdminChecking->value]]])
        ->loadTable()
        ->assertCanSeeTableRecords([$this->pending])
        ->assertCanNotSeeTableRecords([$this->published]);
});

it('offers only the tabs of the legacy notification bar', function (string $role, array $tabs) {
    actingAs(User::factory()->{$role}()->create());

    $page = livewire(ListInterventions::class)->assertOk()->assertSet('activeTab', null);

    expect(array_keys($page->instance()->getCachedTabs()))->toBe($tabs);
})->with([
    'admin' => ['admin', ['a_valider', 'reportees']],
    'auteur' => ['auteur', ['a_valider']],
    'redacteur' => ['redacteur', ['reportees']],
    'contributeur' => ['contributeur', []],
]);

it('hides archived and private items until their filter is changed', function (string $attribute) {
    $hidden = Intervention::factory()->for($this->category)->create([$attribute => true]);

    livewire(ListInterventions::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$this->published])
        ->assertCanNotSeeTableRecords([$hidden])
        ->filterTable($attribute, true)
        ->assertCanSeeTableRecords([$hidden])
        ->assertCanNotSeeTableRecords([$this->published]);
})->with(['is_archived', 'is_assigned_to_private']);

it('keeps postponed items out of the main list, even for a tab the user does not have', function () {
    actingAs(User::factory()->lecteur()->create());
    $postponed = Intervention::factory()->for($this->category)->create(['execution_on' => today()->addWeek()]);

    livewire(ListInterventions::class, ['activeTab' => 'reportees'])
        ->loadTable()
        ->assertCanSeeTableRecords([$this->published])
        ->assertCanNotSeeTableRecords([$postponed, $this->pending]);
});
