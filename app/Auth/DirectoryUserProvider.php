<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Hashing\Hasher;
use SensitiveParameter;

/**
 * Authenticates local users against the directory first, then falls back to the local password.
 */
final class DirectoryUserProvider extends EloquentUserProvider
{
    private bool $validatedByDirectory = false;

    public function __construct(Hasher $hasher, string $model, private readonly DirectoryAuthenticator $directory)
    {
        parent::__construct($hasher, $model);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function validateCredentials(Authenticatable $user, #[SensitiveParameter] array $credentials): bool
    {
        $this->validatedByDirectory = false;

        $username = (string) ($user->username ?? '');

        if ($this->directory->attempt($username, (string) ($credentials['password'] ?? ''))) {
            $this->validatedByDirectory = true;

            return true;
        }

        return parent::validateCredentials($user, $credentials);
    }

    /**
     * Never store the directory password as the local hash.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function rehashPasswordIfRequired(Authenticatable $user, #[SensitiveParameter] array $credentials, bool $force = false): void
    {
        if ($this->validatedByDirectory || blank($user->getAuthPassword())) {
            return;
        }

        parent::rehashPasswordIfRequired($user, $credentials, $force);
    }
}
