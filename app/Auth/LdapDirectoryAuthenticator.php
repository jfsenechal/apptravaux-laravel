<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use LdapRecord\Connection;
use SensitiveParameter;
use Throwable;

final class LdapDirectoryAuthenticator implements DirectoryAuthenticator
{
    public function attempt(string $username, #[SensitiveParameter] string $password): bool
    {
        if (! config('ldap.enabled') || $username === '' || $password === '') {
            return false;
        }

        try {
            $connection = new Connection(Arr::except(config('ldap'), ['enabled']));
            $connection->connect();

            $entry = $connection->query()
                ->where('samaccountname', '=', $username)
                ->where('objectclass', '=', 'person')
                ->first();

            if ($entry === null || ! isset($entry['distinguishedname'][0])) {
                return false;
            }

            return $connection->auth()->attempt($entry['distinguishedname'][0], $password);
        } catch (Throwable $exception) {
            Log::warning('LDAP unavailable', ['message' => $exception->getMessage()]);

            return false;
        }
    }
}
