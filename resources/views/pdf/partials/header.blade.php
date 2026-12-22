@php($logo = public_path('images/applications-engineering-icon.png'))
<header class="doc-header">
    @if (is_file($logo))
        <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" alt="">
    @endif
    <div class="titles">
        <h1>{{ $title }}</h1>
        <div class="subtitle">{{ $subtitle ?? 'Service travaux' }} — exporté le {{ now()->format('d/m/Y à H:i') }}</div>
    </div>
    <div class="count">
        <strong>{{ $count }}</strong>
        {{ $countLabel }}
    </div>
</header>
