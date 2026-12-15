<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VillageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class Village extends Model
{
    /** @use HasFactory<VillageFactory> */
    use HasFactory;

    private const string MAIN_VILLAGE = 'Marche-en-Famenne';

    /**
     * Whether a free-text location names this village as a whole word ("Marloie (dépôt)" → Marloie).
     * "Marche" alone means Marche-en-Famenne.
     */
    public function isMentionedIn(string $location): bool
    {
        $name = $this->name === self::MAIN_VILLAGE ? 'Marche' : $this->name;

        // Short names such as "On" are only trusted with their capital letter.
        if (mb_strlen($name) > 2) {
            $name = Str::lower(Str::ascii($name));
            $location = Str::lower(Str::ascii($location));
        }

        return preg_match('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/u', $location) === 1;
    }
}
