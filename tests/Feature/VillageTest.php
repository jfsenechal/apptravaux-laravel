<?php

declare(strict_types=1);

use App\Models\Village;

it('recognises a village named in a free-text location', function (string $village, string $location, bool $expected) {
    expect(Village::factory()->make(['name' => $village])->isMentionedIn($location))->toBe($expected);
})->with([
    ['Marloie', 'Marloie ( dépôt)', true],
    ['Hargimont', 'Aye - Hargimont', true],
    ['Marche-en-Famenne', 'MARCHE et villages', true],
    ['Marche-en-Famenne', 'Marche-en-Famenne', true],
    ['Grimbiémont', 'Grimbiemont, rue du Moulin', true],
    ['On', 'On', true],
    ['On', 'on verra sur place', false],
    ['On', 'Rue de la Station', false],
]);
