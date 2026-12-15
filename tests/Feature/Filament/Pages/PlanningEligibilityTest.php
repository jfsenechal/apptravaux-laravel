<?php

declare(strict_types=1);

use App\Filament\Pages\PlanningEligibility;
use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('explains the eligibility rules to planning users', function () {
    actingAs(User::factory()->planning()->create());

    get(PlanningEligibility::getUrl())
        ->assertOk()
        ->assertSee('Ils sont réalisés en équipe, par au moins deux ouvriers.')
        ->assertSee('Le travail réalisé par un ouvrier seul.');
});

it('is forbidden to users without planning access', function () {
    actingAs(User::factory()->lecteur()->create());

    get(PlanningEligibility::getUrl())->assertForbidden();
});

it('is linked from the planning entry form', function () {
    actingAs(User::factory()->planning()->create());

    get(PlanningEntryResource::getUrl('create'))
        ->assertOk()
        ->assertSeeText('Quand est-ce éligible ?');
});
