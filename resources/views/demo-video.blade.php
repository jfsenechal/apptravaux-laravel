<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Démonstration en vidéo d'App Travaux, de l'application web à l'application mobile.">
    <title>Démonstration — App Travaux</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-zinc-50 font-sans text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-50">
    <div class="mx-auto flex max-w-6xl flex-col gap-8 px-4 py-6 sm:px-6 sm:py-10">
        <header class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 font-semibold">
                <img src="{{ asset('images/applications-engineering-icon.png') }}" alt="" width="40" height="40">
                App Travaux
            </div>
            <a
                href="{{ route('filament.admin.auth.login') }}"
                class="rounded-lg bg-pink-600 px-4 py-2 text-sm font-medium text-white hover:bg-pink-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pink-600"
            >
                Se connecter
            </a>
        </header>

        <main class="flex flex-col gap-6">
            <div class="flex flex-col gap-2">
                <h1 class="text-2xl font-semibold tracking-tight text-balance sm:text-3xl">Démonstration en vidéo</h1>
                <p class="max-w-prose text-pretty text-zinc-600 dark:text-zinc-400">
                    Découvrez en 13 minutes la gestion des tâches dans l'application web, puis leur suivi dans l'application mobile.
                </p>
            </div>

            @if ($apkUrl)
                <a
                    href="{{ $apkUrl }}"
                    download
                    class="self-start rounded-lg bg-pink-600 px-4 py-2 text-sm font-medium text-white hover:bg-pink-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pink-600"
                >
                    Télécharger l'application Android (APK)
                </a>
            @endif

            <video
                class="aspect-video w-full rounded-xl bg-black"
                src="{{ $videoUrl }}"
                aria-label="Démonstration d'App Travaux"
                controls
                playsinline
                preload="metadata"
            >
                <a href="{{ $videoUrl }}">Télécharger la vidéo</a>
            </video>

        </main>
    </div>
</body>
</html>
