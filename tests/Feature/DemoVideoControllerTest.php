<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('shows the demonstration video to visitors who are not logged in', function () {
    Auth::logout();
    Storage::fake('public')->put('video/2026-12-25 14-40-37.mp4', 'video');

    get('/demonstration')
        ->assertOk()
        ->assertSee('/storage/video/2026-12-25%2014-40-37.mp4', escape: false);
});

it('links to the Android app when the APK is available', function () {
    $disk = Storage::fake('public');
    $disk->put('video/2026-12-25 14-40-37.mp4', 'video');
    $disk->put('video/apptravaux-release.apk', 'apk');

    get('/demonstration')
        ->assertOk()
        ->assertSee('/storage/video/apptravaux-release.apk', escape: false)
        ->assertSee('Télécharger l\'application Android', escape: false);
});

it('hides the Android app link when the APK is missing', function () {
    Storage::fake('public')->put('video/2026-12-25 14-40-37.mp4', 'video');

    get('/demonstration')
        ->assertOk()
        ->assertDontSee('apptravaux-release.apk')
        ->assertDontSee('Télécharger l\'application Android', escape: false);
});

it('returns 404 when the video file is missing', function () {
    Storage::fake('public');

    get('/demonstration')->assertNotFound();
});

it('is linked from the admin panel', function () {
    actingAs(User::factory()->taskManager()->create());

    get(route('filament.admin.resources.tasks.index'))
        ->assertOk()
        ->assertSee(route('demo-video'), escape: false);
});

it('does not become the landing page of the admin panel', function () {
    actingAs(User::factory()->taskManager()->create());

    get('/admin')->assertRedirectToRoute('filament.admin.pages.calendrier-taches');
});
