<?php

declare(strict_types=1);

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Filament\Resources\Interventions\Pages\EditIntervention;
use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Filament\Resources\Tasks\Pages\EditTask;
use App\Filament\Resources\Tasks\Pages\ViewTask;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertModelMissing;
use function Pest\Livewire\livewire;

dataset('resources with a view page', [
    'employees' => [Employee::class, EmployeeResource::class, ViewEmployee::class, EditEmployee::class],
    'interventions' => [Intervention::class, InterventionResource::class, ViewIntervention::class, EditIntervention::class],
    'tasks' => [Task::class, TaskResource::class, ViewTask::class, EditTask::class],
]);

it('deletes the record from the view page and returns to the list', function (string $model, string $resource, string $viewPage) {
    actingAs(User::factory()->admin()->create());
    $record = $model::factory()->create();

    livewire($viewPage, ['record' => $record->getRouteKey()])
        ->callAction(DeleteAction::class)
        ->assertRedirect($resource::getUrl('index'));

    assertModelMissing($record);
})->with('resources with a view page');

it('offers to view but not to delete the record on the edit page', function (string $model, string $resource, string $viewPage, string $editPage) {
    actingAs(User::factory()->admin()->create());
    $record = $model::factory()->create();

    livewire($editPage, ['record' => $record->getRouteKey()])
        ->assertActionVisible(ViewAction::class)
        ->assertActionHasUrl(ViewAction::class, $resource::getUrl('view', ['record' => $record]))
        ->assertActionDoesNotExist(DeleteAction::class);
})->with('resources with a view page');

it('hides the delete action on the tasks of other users', function () {
    actingAs(User::factory()->taskManager()->create());

    livewire(ViewTask::class, ['record' => Task::factory()->create()->id])
        ->assertActionHidden(DeleteAction::class);
});
