<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;

/**
 * Public page showing the demonstration video of the application, with a link to download the Android app.
 */
final class DemoVideoController extends Controller
{
    private const string VIDEO_PATH = 'video/2026-12-25 14-40-37.mp4';

    private const string APK_PATH = 'video/apptravaux-release.apk';

    public function __invoke(): View
    {
        $disk = Storage::disk('public');

        abort_if($disk->missing(self::VIDEO_PATH), 404);

        return view('demo-video', [
            'videoUrl' => asset('storage/'.str_replace(' ', '%20', self::VIDEO_PATH)),
            'apkUrl' => $disk->exists(self::APK_PATH) ? asset('storage/'.self::APK_PATH) : null,
        ]);
    }
}
