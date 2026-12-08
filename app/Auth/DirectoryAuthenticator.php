<?php

declare(strict_types=1);

namespace App\Auth;

use SensitiveParameter;

interface DirectoryAuthenticator
{
    /**
     * Check the credentials against the directory (Active Directory).
     */
    public function attempt(string $username, #[SensitiveParameter] string $password): bool;
}
