<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Livewire\livewire;

it('can render the index page', function () {
    livewire(ListUsers::class)
        ->assertOk();
});

it('can render the create page', function () {
    livewire(CreateUser::class)
        ->assertOk();
});

it('can render the edit page', function () {
    $user = User::factory()->create();

    livewire(EditUser::class, [
        'record' => $user->id,
    ])
        ->assertOk()
        ->assertSchemaStateSet([
            'username' => $user->username,
            'name' => $user->name,
            'email' => $user->email,
        ]);
});

it('can render column', function (string $column) {
    livewire(ListUsers::class)
        ->loadTable()
        ->toggleAllTableColumns()
        ->assertCanRenderTableColumn($column);
})->with(['username', 'name', 'email', 'roles', 'notify_by_email', 'created_at']);

it('can sort column', function (string $column) {
    $records = User::factory(5)->create();

    livewire(ListUsers::class)
        ->loadTable()
        ->sortTable($column)
        ->assertCanSeeTableRecords($records->sortBy($column), inOrder: true)
        ->sortTable($column, 'desc')
        ->assertCanSeeTableRecords($records->sortByDesc($column), inOrder: true);
})->with(['name', 'username']);

it('can search column', function (string $column) {
    $records = User::factory(5)->create();

    $value = $records->first()->{$column};

    livewire(ListUsers::class)
        ->loadTable()
        ->searchTable($value)
        ->assertCanSeeTableRecords($records->where($column, $value))
        ->assertCanNotSeeTableRecords($records->where($column, '!=', $value));
})->with(['name', 'username']);

it('filters users by role', function () {
    $auteur = User::factory()->auteur()->create();
    $lecteur = User::factory()->lecteur()->create();

    livewire(ListUsers::class)
        ->loadTable()
        ->filterTable('roles', Role::Auteur->value)
        ->assertCanSeeTableRecords([$auteur])
        ->assertCanNotSeeTableRecords([$lecteur]);
});

it('can create a directory user without a local password', function () {
    livewire(CreateUser::class)
        ->fillForm([
            'username' => 'jdoe',
            'name' => 'John Doe',
            'email' => 'jdoe@example.com',
            'roles' => [Role::Auteur->value, Role::Task->value],
            'notify_by_email' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $user = User::query()->where('username', 'jdoe')->sole();

    expect($user->password)->toBeNull()
        ->and($user->notify_by_email)->toBeFalse()
        ->and($user->hasRole(Role::Auteur))->toBeTrue()
        ->and($user->hasRole(Role::Task))->toBeTrue()
        ->and($user->isAdmin())->toBeFalse();
});

it('requires at least one role', function () {
    livewire(CreateUser::class)
        ->fillForm([
            'username' => 'jdoe',
            'name' => 'John Doe',
            'email' => 'jdoe@example.com',
            'roles' => [],
        ])
        ->call('create')
        ->assertHasFormErrors(['roles' => 'required']);

    assertDatabaseMissing(User::class, ['username' => 'jdoe']);
});

it('rejects local passwords shorter than 12 characters', function () {
    livewire(CreateUser::class)
        ->fillForm([
            'username' => 'jdoe',
            'name' => 'John Doe',
            'email' => 'jdoe@example.com',
            'roles' => [Role::Lecteur->value],
            'password' => 'short-pass1',
        ])
        ->call('create')
        ->assertHasFormErrors(['password']);

    assertDatabaseMissing(User::class, ['username' => 'jdoe']);
});

it('can update a user', function () {
    $user = User::factory()->create();

    livewire(EditUser::class, [
        'record' => $user->id,
    ])
        ->fillForm([
            'name' => 'Nouveau Nom',
            'roles' => [Role::Redacteur->value],
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $user->refresh();

    expect($user->name)->toBe('Nouveau Nom')
        ->and($user->roles->all())->toBe([Role::Redacteur]);
});

it('keeps the local password when the field is left empty', function () {
    $user = User::factory()->create();
    $hash = $user->password;

    livewire(EditUser::class, ['record' => $user->id])
        ->fillForm(['name' => 'Autre Nom'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->refresh()->password)->toBe($hash);
});

it('can delete a user', function () {
    $user = User::factory()->create();

    livewire(EditUser::class, [
        'record' => $user->id,
    ])
        ->callAction(DeleteAction::class)
        ->assertNotified()
        ->assertRedirect();

    assertDatabaseMissing($user);
});

it('can bulk delete users', function () {
    $users = User::factory()->count(5)->create();

    livewire(ListUsers::class)
        ->loadTable()
        ->assertCanSeeTableRecords($users)
        ->selectTableRecords($users)
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
        ->assertNotified()
        ->assertCanNotSeeTableRecords($users);

    $users->each(fn (User $user) => assertDatabaseMissing($user));
});

it('validates unique', function (string $column) {
    $record = User::factory()->create();

    livewire(CreateUser::class)
        ->fillForm([$column => $record->{$column}])
        ->call('create')
        ->assertHasFormErrors([$column => ['unique']]);
})->with(['email', 'username']);

it('validates the form data', function (array $data, array $errors) {
    $user = User::factory()->create();

    livewire(EditUser::class, [
        'record' => $user->id,
    ])
        ->fillForm($data)
        ->call('save')
        ->assertHasFormErrors($errors)
        ->assertNotNotified();
})->with([
    '`username` is required' => [['username' => null], ['username' => 'required']],
    '`username` is max 180 characters' => [['username' => Str::random(181)], ['username' => 'max']],
    '`username` has no spaces' => [['username' => 'j doe'], ['username' => 'regex']],
    '`name` is required' => [['name' => null], ['name' => 'required']],
    '`name` is max 255 characters' => [['name' => Str::random(256)], ['name' => 'max']],
    '`email` is a valid email address' => [['email' => Str::random()], ['email' => 'email']],
    '`email` is required' => [['email' => null], ['email' => 'required']],
]);

it('is only accessible to admins', function () {
    actingAs(User::factory()->redacteur()->create());

    $this->get(route('filament.admin.resources.users.index'))
        ->assertForbidden();
});
