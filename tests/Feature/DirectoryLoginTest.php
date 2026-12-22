<?php

declare(strict_types=1);

use App\Auth\DirectoryAuthenticator;
use App\Auth\DirectoryUserProvider;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;

use function Pest\Livewire\livewire;

/**
 * @param  array<string, string>  $accounts  username => directory password
 */
function fakeDirectory(array $accounts = []): void
{
    app()->instance(DirectoryAuthenticator::class, new readonly class($accounts) implements DirectoryAuthenticator
    {
        /**
         * @param  array<string, string>  $accounts
         */
        public function __construct(private array $accounts) {}

        public function attempt(string $username, #[SensitiveParameter] string $password): bool
        {
            return isset($this->accounts[$username]) && $this->accounts[$username] === $password;
        }
    });

    // The guard caches its provider: rebuild it so the fake is used.
    auth()->forgetGuards();
}

beforeEach(function () {
    auth()->logout();
});

function attemptLogin(string $username, string $password): Livewire\Features\SupportTesting\Testable
{
    return livewire(Login::class)
        ->fillForm(['username' => $username, 'password' => $password])
        ->call('authenticate');
}

it('logs in with the directory password and never stores it locally', function () {
    fakeDirectory(['jdoe' => 'ad-secret']);
    $user = User::factory()->auteur()->create(['username' => 'jdoe', 'password' => 'local-pass-12345']);
    $originalHash = $user->getRawOriginal('password');

    attemptLogin('jdoe', 'ad-secret')->assertHasNoFormErrors();

    expect(auth()->id())->toBe($user->id)
        ->and($user->refresh()->getRawOriginal('password'))->toBe($originalHash)
        ->and(Hash::check('ad-secret', $user->password))->toBeFalse();
});

it('falls back to the local password when the directory rejects the credentials', function () {
    fakeDirectory();
    $user = User::factory()->auteur()->create(['username' => 'jdoe', 'password' => 'local-pass-12345']);

    attemptLogin('jdoe', 'local-pass-12345')->assertHasNoFormErrors();

    expect(auth()->id())->toBe($user->id);
});

it('rejects a wrong password on the username field', function () {
    fakeDirectory();
    User::factory()->auteur()->create(['username' => 'jdoe', 'password' => 'local-pass-12345']);

    attemptLogin('jdoe', 'wrong')->assertHasFormErrors(['username']);

    $this->assertGuest();
});

it('rejects a user without a local password when the directory refuses', function () {
    fakeDirectory();
    User::factory()->auteur()->create(['username' => 'jdoe', 'password' => null]);

    attemptLogin('jdoe', 'anything-at-all')->assertHasFormErrors(['username']);

    $this->assertGuest();
});

it('requires a local account even when the directory accepts the credentials', function () {
    fakeDirectory(['ghost' => 'ad-secret']);

    attemptLogin('ghost', 'ad-secret')->assertHasFormErrors(['username']);

    $this->assertGuest();
});

it('refuses users without any role', function () {
    fakeDirectory(['jdoe' => 'ad-secret']);
    User::factory()->create(['username' => 'jdoe', 'roles' => []]);

    attemptLogin('jdoe', 'ad-secret')->assertHasFormErrors(['username']);

    $this->assertGuest();
});

it('authenticates through the directory provider', function () {
    expect(auth()->guard()->getProvider())->toBeInstanceOf(DirectoryUserProvider::class);
});

it('keeps a username filled by the browser before Livewire starts', function () {
    livewire(Login::class)->assertSeeHtml('wire:model.fill="data.username"');
});

it('lands on the interventions list after login', function (?string $intendedPath) {
    fakeDirectory(['jdoe' => 'ad-secret']);
    User::factory()->lecteur()->create(['username' => 'jdoe']);

    if ($intendedPath !== null) {
        $this->get($intendedPath)->assertRedirect(Filament::getLoginUrl());
    }

    attemptLogin('jdoe', 'ad-secret')->assertRedirect(InterventionResource::getUrl());
})->with([
    'direct login' => null,
    'after opening the dashboard' => '/admin',
]);

it('returns to the page requested before login', function () {
    fakeDirectory(['jdoe' => 'ad-secret']);
    User::factory()->auteur()->create(['username' => 'jdoe']);
    $requestedUrl = InterventionResource::getUrl('create');

    $this->get($requestedUrl)->assertRedirect(Filament::getLoginUrl());

    attemptLogin('jdoe', 'ad-secret')->assertRedirect($requestedUrl);
});

it('lands on the dashboard when the user may not list the interventions', function () {
    fakeDirectory(['jdoe' => 'ad-secret']);
    User::factory()->taskManager()->create(['username' => 'jdoe']);

    attemptLogin('jdoe', 'ad-secret')->assertRedirect(Filament::getUrl());
});

it('shows the application logo and favicon on the login page', function () {
    $this->get(Filament::getLoginUrl())
        ->assertOk()
        ->assertSee('images/applications-engineering-icon.png')
        ->assertSee('favicon.ico');
});
