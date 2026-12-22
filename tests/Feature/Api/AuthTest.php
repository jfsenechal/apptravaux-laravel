<?php

declare(strict_types=1);

use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeePinService;
use PragmaRX\Google2FA\Google2FA;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Livewire\livewire;

function passwordLogin(User $user, array $overrides = []): Illuminate\Testing\TestResponse
{
    return postJson('/api/v1/login/password', [
        'username' => $user->username,
        'password' => 'password',
        'device_name' => 'Samsung A54',
        ...$overrides,
    ]);
}

it('lists the workers by name to whoever has the shared code', function () {
    config(['app.worker_access_code' => 'depot-2027']);
    $dupont = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);
    $bernard = Employee::factory()->create(['last_name' => 'Bernard', 'first_name' => 'Marie']);

    postJson('/api/v1/login/workers', ['code' => 'depot-2027'])
        ->assertOk()
        ->assertExactJson(['data' => [
            ['id' => $bernard->id, 'name' => 'Bernard Marie'],
            ['id' => $dupont->id, 'name' => 'Dupont Alain'],
        ]]);
});

it('signs in the worker picked after the shared code', function () {
    config(['app.worker_access_code' => 'depot-2027']);
    $worker = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);

    $token = postJson('/api/v1/login/worker', ['code' => 'depot-2027', 'employee_id' => $worker->id, 'device_name' => 'Samsung A54'])
        ->assertOk()
        ->assertJsonPath('account', ['type' => 'worker', 'id' => $worker->id, 'name' => 'Dupont Alain', 'can_manage_tasks' => false, 'can_view_interventions' => false, 'can_create_interventions' => false])
        ->json('token');

    getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('data.id', $worker->id);
});

it('refuses a wrong shared code at both steps', function () {
    config(['app.worker_access_code' => 'depot-2027']);
    $worker = Employee::factory()->create();

    postJson('/api/v1/login/workers', ['code' => 'wrong'])
        ->assertJsonValidationErrors(['code' => 'Code incorrect.'])
        ->assertJsonMissingPath('data');
    postJson('/api/v1/login/worker', ['code' => 'wrong', 'employee_id' => $worker->id, 'device_name' => 'x'])
        ->assertJsonValidationErrors(['code' => 'Code incorrect.']);

    assertDatabaseCount('personal_access_tokens', 0);
});

it('keeps the shared code login closed while no code is configured', function () {
    config(['app.worker_access_code' => null]);
    $worker = Employee::factory()->create();

    postJson('/api/v1/login/worker', ['code' => '', 'employee_id' => $worker->id, 'device_name' => 'x'])
        ->assertJsonValidationErrors('code');
});

it('rejects an unknown worker after the shared code', function () {
    config(['app.worker_access_code' => 'depot-2027']);

    postJson('/api/v1/login/worker', ['code' => 'depot-2027', 'employee_id' => 999, 'device_name' => 'x'])
        ->assertJsonValidationErrors(['employee_id' => 'Ouvrier inconnu.']);
});

it('returns 429 after five wrong shared codes from the same IP address', function () {
    config(['app.worker_access_code' => 'depot-2027']);

    foreach (range(1, 5) as $attempt) {
        postJson('/api/v1/login/workers', ['code' => 'wrong'])->assertUnprocessable();
    }

    postJson('/api/v1/login/workers', ['code' => 'depot-2027'])->assertTooManyRequests();
});

it('signs a worker in with the PIN alone', function () {
    Employee::factory()->create();
    $worker = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);
    $pin = app(EmployeePinService::class)->generate($worker);

    $token = postJson('/api/v1/login/pin', ['pin' => $pin, 'device_name' => 'Samsung A54'])
        ->assertOk()
        ->assertJsonPath('account', ['type' => 'worker', 'id' => $worker->id, 'name' => 'Dupont Alain', 'can_manage_tasks' => false, 'can_view_interventions' => false, 'can_create_interventions' => false])
        ->json('token');

    getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('data.id', $worker->id)
        ->assertJsonPath('data.type', 'worker');
});

it('rejects an unknown PIN then returns 429 after five failures', function () {
    foreach (range(1, 5) as $attempt) {
        postJson('/api/v1/login/pin', ['pin' => '12345678', 'device_name' => 'x'])
            ->assertJsonValidationErrors(['pin' => 'Code PIN incorrect.']);
    }

    postJson('/api/v1/login/pin', ['pin' => '12345678', 'device_name' => 'x'])->assertTooManyRequests();
});

it('does not count the successful PIN logins as failures', function () {
    $pin = app(EmployeePinService::class)->generate(Employee::factory()->create());

    foreach (range(1, 7) as $attempt) {
        postJson('/api/v1/login/pin', ['pin' => $pin, 'device_name' => 'x'])->assertOk();
    }
});

it('refuses the old PIN and token once the PIN is changed or revoked', function (string $method) {
    $worker = Employee::factory()->create();
    $pins = app(EmployeePinService::class);
    $pin = $pins->generate($worker);
    $token = $worker->createToken('phone')->plainTextToken;

    $pins->{$method}($worker);

    postJson('/api/v1/login/pin', ['pin' => $pin, 'device_name' => 'x'])->assertUnprocessable();
    getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
})->with(['generate', 'revoke']);

it('signs a planner in with a password', function () {
    passwordLogin(User::factory()->taskManager()->create())
        ->assertOk()
        ->assertJsonPath('account.type', 'user')
        ->assertJsonPath('account.can_manage_tasks', true)
        ->assertJsonStructure(['token', 'expires_at']);
});

it('rejects a wrong password', function () {
    passwordLogin(User::factory()->taskManager()->create(), ['password' => 'wrong'])
        ->assertJsonValidationErrors(['username' => 'Identifiants incorrects.']);

    assertDatabaseCount('personal_access_tokens', 0);
});

it('lets a user who can only read the interventions sign in', function () {
    passwordLogin(User::factory()->lecteur()->create())
        ->assertOk()
        ->assertJsonPath('account.can_manage_tasks', false)
        ->assertJsonPath('account.can_view_interventions', true)
        ->assertJsonPath('account.can_create_interventions', false);
});

it('tells the app that a contributeur may create interventions', function () {
    passwordLogin(User::factory()->contributeur()->create())
        ->assertOk()
        ->assertJsonPath('account.can_create_interventions', true);
});

it('returns 403 to a user without access to the tasks nor the interventions', function () {
    passwordLogin(User::factory()->withRoles()->create())->assertForbidden();

    assertDatabaseCount('personal_access_tokens', 0);
});

it('requires the second factor of the users who enabled it', function () {
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = User::factory()->taskManager()->create(['app_authentication_secret' => $secret]);

    passwordLogin($user)->assertJsonValidationErrors('code');
    passwordLogin($user, ['code' => '000000'])->assertJsonValidationErrors('code');
    assertDatabaseCount('personal_access_tokens', 0);

    passwordLogin($user, ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertOk();
});

it('revokes the token on logout', function () {
    $token = Employee::factory()->create()->createToken('phone')->plainTextToken;

    postJson('/api/v1/logout', [], ['Authorization' => "Bearer {$token}"])->assertNoContent();

    assertDatabaseCount('personal_access_tokens', 0);
});

it('hides the PIN buttons of a worker in the panel', function (bool $hasPin) {
    actingAs(User::factory()->taskManager()->create());
    $worker = Employee::factory()->create();

    if ($hasPin) {
        app(EmployeePinService::class)->generate($worker);
    }

    livewire(ViewEmployee::class, ['record' => $worker->id])
        ->assertActionHidden('generatePin')
        ->assertActionHidden('revokePin');
})->with(['without PIN' => false, 'with PIN' => true]);
