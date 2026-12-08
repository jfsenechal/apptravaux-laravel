<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects generic locations ("Marche", "Commune…", "Villages") that cannot be traced.
 */
final class SpecificLocation implements ValidationRule
{
    private const string GENERIC_PATTERN = '/^(marche|marche[- ]en[- ]famenne|villages?|entit[ée]|divers|tout|partout|commune)$/u';

    public static function normalize(?string $value): string
    {
        return mb_trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    public static function isGeneric(?string $value): bool
    {
        $lower = mb_strtolower(self::normalize($value));

        return preg_match(self::GENERIC_PATTERN, $lower) === 1
            || str_contains($lower, 'ensemble de la commune')
            || str_contains($lower, 'commune de marche')
            || str_contains($lower, 'villages');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (self::isGeneric(is_string($value) ? $value : null)) {
            $fail('Localisation trop générale : précisez une rue, un lieu ou un bâtiment.');
        }
    }
}
