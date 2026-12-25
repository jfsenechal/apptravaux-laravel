<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\get;

it('shows the demonstration video to visitors who are not logged in', function () {
    Auth::logout();
    Storage::fake('public')->put('video/2026-12-25 14-40-37.mp4', 'video');

    get('/demonstration')
        ->assertOk()
        ->assertSee('/storage/video/2026-12-25%2014-40-37.mp4', escape: false);
});

it('returns 404 when the video file is missing', function () {
    Storage::fake('public');

    get('/demonstration')->assertNotFound();
});
