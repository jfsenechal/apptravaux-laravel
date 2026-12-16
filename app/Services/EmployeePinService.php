<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * The PIN alone identifies the worker, so it is generated (never chosen), unique, and stored as
 * a keyed hash that can be looked up. It is only readable when it is generated.
 */
final class EmployeePinService
{
    public const int LENGTH = 8;

    /**
     * Replaces the worker's PIN and signs out their devices.
     */
    public function generate(Employee $employee): string
    {
        do {
            $pin = mb_str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
        } while ($this->find($pin) instanceof Employee);

        $this->replace($employee, $this->hash($pin));

        return $pin;
    }

    /**
     * Removes the worker's access to the mobile app.
     */
    public function revoke(Employee $employee): void
    {
        $this->replace($employee, null);
    }

    public function find(#[SensitiveParameter] string $pin): ?Employee
    {
        return Employee::query()->where('pin_hash', $this->hash($pin))->first();
    }

    private function replace(Employee $employee, ?string $pinHash): void
    {
        DB::transaction(function () use ($employee, $pinHash): void {
            $employee->update(['pin_hash' => $pinHash]);
            $employee->tokens()->delete();
        });
    }

    private function hash(#[SensitiveParameter] string $pin): string
    {
        return hash_hmac('sha256', $pin, (string) config('app.key'));
    }
}
