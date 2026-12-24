<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

<meta name="facebook-domain-verification" content="lfivs2z1oo1u305074zhga1qm76arj" />

        {{-- SEO Meta Tags --}}
        <meta name="description" content="{{ $metaDescription ?? \App\Support\Seo::DEFAULT_DESCRIPTION }}">
        <meta name="keywords" content="{{ $metaKeywords ?? 'book hair salon Lagos, barber near me, nail salon near me, makeup artist Lagos, home cleaning Lagos, book artisans Nigeria, plumber near me, electrician near me, salon booking app Nigeria, verified service providers' }}">
        <meta name="author" content="{{ config('app.name') }}">
        <meta name="robots" content="{{ $robots ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' }}">
        <link rel="canonical" href="{{ url()->current() }}">

    
        {{-- Open Graph / Facebook --}}
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:title" content="{{ $ogTitle ?? \App\Support\Seo::DEFAULT_TITLE }}">
        <meta property="og:description" content="{{ $ogDescription ?? \App\Support\Seo::DEFAULT_DESCRIPTION }}">
        <meta property="og:image" content="{{ $ogImage ?? asset('brand/social/proxideck-og-1200x630.png') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:locale" content="en_NG">

        {{-- Twitter Card --}}
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:url" content="{{ url()->current() }}">
        <meta name="twitter:title" content="{{ $twitterTitle ?? \App\Support\Seo::DEFAULT_TITLE }}">
        <meta name="twitter:description" content="{{ $twitterDescription ?? \App\Support\Seo::DEFAULT_DESCRIPTION }}">
        <meta name="twitter:image" content="{{ $twitterImage ?? asset('brand/social/proxideck-og-1200x630.png') }}">
        <meta name="twitter:site" content="{{ '@' . ltrim((string) config('app.twitter_handle'), '@') }}">
        <meta name="twitter:creator" content="{{ '@' . ltrim((string) config('app.twitter_handle'), '@') }}">

        {{-- Additional SEO --}}
        <meta name="theme-color" content="#0E3B2E">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
        <meta name="application-name" content="{{ config('app.name') }}">
        <meta name="msapplication-TileColor" content="#0E3B2E">
        <meta name="msapplication-config" content="/browserconfig.xml">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <title inertia>{{ $pageTitle ?? \App\Support\Seo::DEFAULT_TITLE }}</title>

        {{-- Structured data for search engines and AI assistants --}}
        @foreach ([...\App\Support\Seo::siteSchema(), ...(isset($pageSchema) ? [$pageSchema] : [])] as $schema)
            <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @endforeach

        {{-- Favicons (multiple sizes for all devices) --}}
        <link rel="icon" href="/favicon.ico" sizes="48x48">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" type="image/png" sizes="96x96" href="/logo/favicon-96x96.png">
        <link rel="icon" type="image/png" sizes="48x48" href="/logo/favicon-48x48.png">
        <link rel="icon" type="image/png" sizes="32x32" href="/logo/favicon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/logo/favicon-16x16.png">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <link rel="manifest" href="/site.webmanifest">
        <link rel="mask-icon" href="/safari-pinned-tab.svg" color="#0E3B2E">

        {{-- Preconnect for performance --}}
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link rel="dns-prefetch" href="https://fonts.bunny.net">

        {{-- Fonts with display swap for performance --}}
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600&display=swap" rel="stylesheet" />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
        {{--  <link rel="stylesheet" href="/assets/keenicons/font/outline/style.css">  --}}

        <link href="{{ asset('assets/global/plugins.bundle.css') }}" rel="stylesheet" type="text/css" />

        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-heading antialiased">
        @inertia

         <script src="{{ asset('assets/global/plugins.bundle.js') }}"></script>
    </body>
</html>
