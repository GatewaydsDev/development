<!DOCTYPE html>
@php($dashboardGradient = \App\Support\DashboardTheme::gradientForPage($page['component'] ?? null, auth()->user()?->dashboard_gradient))
@php($publicSeo = \App\Support\PublicSeo::forRequest(request()))
@php($publicLocale = $publicSeo['locale'] ?? 'en')
<html lang="{{ $publicSeo ? ($publicLocale === 'es' ? 'es' : 'en') : str_replace('_', '-', app()->getLocale()) }}" data-dashboard-theme="{{ \App\Support\DashboardTheme::forPage($page['component'] ?? null, auth()->user()?->dashboard_theme) }}" data-dashboard-gradient="{{ $dashboardGradient }}" data-dashboard-surface="{{ \App\Support\DashboardTheme::surfaceForPage($page['component'] ?? null, auth()->user()?->dashboard_surface) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <title inertia>{{ $publicSeo ? $publicSeo['titles'][$publicLocale].' - '.config('app.name', 'Gateway') : config('app.name', 'Gateway') }}</title>
        @if ($publicSeo)
            <meta inertia="description" name="description" content="{{ $publicSeo['descriptions'][$publicLocale] }}">
            <meta inertia="robots" name="robots" content="index, follow">
            <link inertia="canonical" rel="canonical" href="{{ $publicSeo['canonical'] }}">
            <link inertia="hreflang-en" rel="alternate" hreflang="en" href="{{ $publicSeo['alternates']['en'] }}">
            <link inertia="hreflang-es" rel="alternate" hreflang="es" href="{{ $publicSeo['alternates']['es'] }}">
            <link inertia="hreflang-default" rel="alternate" hreflang="x-default" href="{{ $publicSeo['alternates']['xDefault'] }}">
            <meta inertia="og:locale" property="og:locale" content="{{ $publicLocale === 'es' ? 'es_ES' : 'en_US' }}">
            <meta inertia="og:locale:alternate" property="og:locale:alternate" content="{{ $publicLocale === 'es' ? 'en_US' : 'es_ES' }}">
            <meta inertia="og:type" property="og:type" content="website">
            <meta inertia="og:site_name" property="og:site_name" content="Gateway Door Systems">
            <meta inertia="og:title" property="og:title" content="{{ $publicSeo['titles'][$publicLocale].' - '.config('app.name', 'Gateway') }}">
            <meta inertia="og:description" property="og:description" content="{{ $publicSeo['descriptions'][$publicLocale] }}">
            <meta inertia="og:url" property="og:url" content="{{ $publicSeo['canonical'] }}">
            <meta inertia="og:image" property="og:image" content="{{ $publicSeo['image'] }}">
            <meta inertia="og:image:alt" property="og:image:alt" content="{{ $publicSeo['imageAlt'] }}">
            <meta inertia="og:image:width" property="og:image:width" content="{{ $publicSeo['imageWidth'] }}">
            <meta inertia="og:image:height" property="og:image:height" content="{{ $publicSeo['imageHeight'] }}">
            <meta inertia="twitter:card" name="twitter:card" content="summary_large_image">
            <meta inertia="twitter:title" name="twitter:title" content="{{ $publicSeo['titles'][$publicLocale].' - '.config('app.name', 'Gateway') }}">
            <meta inertia="twitter:description" name="twitter:description" content="{{ $publicSeo['descriptions'][$publicLocale] }}">
            <meta inertia="twitter:image" name="twitter:image" content="{{ $publicSeo['image'] }}">
            <script inertia="ldjson" type="application/ld+json">{!! $publicSeo['jsonLd'] !!}</script>
        @else
            <meta inertia="robots" name="robots" content="noindex, nofollow">
        @endif
        <link rel="icon" type="image/png" href="/images/Gateway_Door_Systems_Logo.png">

        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/images/App-Logo.png">
        <meta name="theme-color" content="#047857">
        <meta name="app-version" content="{{ \App\Support\AppDeployStatus::version() }}">
        <meta name="vapid-public-key" content="{{ config('webpush.public_key') }}">

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @if ($publicSeo)
            <div id="public-seo-prerender">
                <h1>{{ $publicSeo['heading'] }}</h1>
                <p>{{ $publicSeo['summary'] }}</p>
            </div>
        @endif
        @inertia
    </body>
</html>
