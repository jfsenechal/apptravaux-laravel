<?php

declare(strict_types=1);

use App\Filament\Pages\TaskEligibility;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('explains the eligibility rules to task users', function () {
    actingAs(User::factory()->taskManager()->create());

    get(TaskEligibility::getUrl())
        ->assertOk()
        ->assertSee('Ils sont réalisés en équipe, par au moins deux ouvriers.')
        ->assertSee('Le travail réalisé par un ouvrier seul.');
});

it('is forbidden to users without task access', function () {
    actingAs(User::factory()->lecteur()->create());

    get(TaskEligibility::getUrl())->assertForbidden();
});

it('is linked from the task form', function () {
    actingAs(User::factory()->taskManager()->create());

    get(TaskResource::getUrl('create'))
        ->assertOk()
        ->assertSeeText('Quand est-ce éligible ?');
});
