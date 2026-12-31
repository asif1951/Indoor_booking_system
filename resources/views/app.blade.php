<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        @include('partials.csp')
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ \App\Models\Setting::allCached()['site_name'] ?? config('app.name', 'Laravel') }}</title>

        @include('partials.seo')

        <!-- ⚡ Self-hosted fonts (Google/Bunny er extra connection lage na) -->
        @php
            $__home = request()->is('/', 'contact');
            $__hero = $__home ? (\App\Models\Setting::allCached()['hero_image'] ?? '') : '';
        @endphp
        @if ($__home)
        <link rel="preload" as="font" type="font/woff2" href="/fonts/hanken.woff2" crossorigin>
        <link rel="preload" as="font" type="font/woff2" href="/fonts/big-shoulders.woff2" crossorigin>
        @else
        <link rel="preload" as="font" type="font/woff2" href="/fonts/figtree.woff2" crossorigin>
        @endif
        @if ($__hero && ! str_starts_with($__hero, 'http') && request()->is('/'))
        <link rel="preload" as="image" href="/storage/{{ ltrim(preg_replace('#^storage/#', '', $__hero), '/') }}" fetchpriority="high">
        @endif
        <style>
            {!! \App\Support\Theme::css(str_starts_with($page['component'], 'Super/') ? null : \App\Support\Theme::current()) !!}
            /* JS load howar age shada screen na, sathe sathe loader */
            #app:empty{min-height:100vh;background:rgb(var(--b950)) radial-gradient(circle,#fff 0 5px,transparent 6px) center/100% 100% no-repeat;animation:boot 1s ease-in-out infinite alternate}
            @keyframes boot{from{opacity:.75}to{opacity:1}}
            @font-face{font-family:'Figtree';font-style:normal;font-weight:400 600;font-display:swap;src:url(/fonts/figtree.woff2) format('woff2')}
            @font-face{font-family:'Hanken Grotesk';font-style:normal;font-weight:400 800;font-display:swap;src:url(/fonts/hanken.woff2) format('woff2')}
            @font-face{font-family:'Big Shoulders Display';font-style:normal;font-weight:700 900;font-display:swap;src:url(/fonts/big-shoulders.woff2) format('woff2')}
        </style>

        <!-- Scripts -->
        @php
            // customer er page: shudhu public route, ar admin er code pichone download hoy na
            $__public = in_array($page['component'], ['Welcome', 'About', 'Contact', 'PublicGallery'], true) && ! auth()->check();
            if (! $__public) {
                \Illuminate\Support\Facades\Vite::prefetch(concurrency: 3);
            }
        @endphp
        @routes($__public ? 'public' : (str_starts_with($page['component'], 'Super/') ? 'super' : 'app'), \Illuminate\Support\Facades\Vite::cspNonce())
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
