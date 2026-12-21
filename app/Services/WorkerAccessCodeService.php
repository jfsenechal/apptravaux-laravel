<?php

declare(strict_types=1);

namespace App\Services;

use SensitiveParameter;

/**
 * The code shared by all the workers to sign in to the mobile app (config app.worker_access_code).
 * It only opens the list of workers: each worker then picks their own name.
 */
final class WorkerAccessCodeService
{
    public function matches(#[SensitiveParameter] string $code): bool
    {
        $expected = (string) config('app.worker_access_code');

        return $expected !== '' && hash_equals($expected, $code);
    }
}
