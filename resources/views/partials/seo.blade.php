@php
    $f = \App\Models\Setting::footerData();
    $name = $f['site_name'] ?? config('app.name');
    $hasLogo = ! empty($f['logo']);
    // icon + share chobi shob ekhonkar logo theke (logo bodlale nije theke bodlay)
    $icon = fn ($n) => \App\Services\BrandIcons::url((string) $n);
    $ogImage = $icon($hasLogo ? 'share' : 512);
    $desc = 'Book indoor football, badminton and other sports slots online at ' . $name
        . (! empty($f['address']) ? ', ' . $f['address'] : '') . '. Instant slot confirmation, open every day.';
    $canonical = url(request()->path() === '/' ? '/' : '/' . request()->path());
    $phones = collect($f['phones'] ?? [])->pluck('number')->filter()->values();
    $social = collect($f['social_links'] ?? [])->pluck('url')->filter(fn ($u) => is_string($u) && str_starts_with($u, 'http'))->values();
    $ld = [
        '@context' => 'https://schema.org',
        '@graph' => array_values(array_filter([
            [
                '@type' => 'WebSite',
                '@id' => url('/') . '#website',
                'url' => url('/'),
                'name' => $name,
                'alternateName' => $name,
                'inLanguage' => 'en',
            ],
            [
                '@type' => ['Organization', 'SportsActivityLocation'],
                '@id' => url('/') . '#organization',
                'name' => $name,
                'url' => url('/'),
                'logo' => $hasLogo ? ['@type' => 'ImageObject', 'url' => $icon(512), 'width' => 512, 'height' => 512] : null,
                'image' => $hasLogo ? $icon(512) : null,
                'telephone' => $phones->first(),
                'email' => $f['email'] ?? null,
                'address' => ! empty($f['address']) ? ['@type' => 'PostalAddress', 'streetAddress' => $f['address']] : null,
                'sameAs' => $social->isNotEmpty() ? $social->all() : null,
                'openingHours' => 'Mo-Su 00:00-23:59',
            ],
        ])),
    ];
    // null field gulo muche dao
    $ld['@graph'] = array_map(fn ($n) => array_filter($n, fn ($v) => $v !== null), $ld['@graph']);
@endphp
        <meta name="description" content="{{ $desc }}">
        <link rel="canonical" href="{{ $canonical }}">
        <meta name="theme-color" content="#0B2A5B">
        <meta name="application-name" content="{{ $name }}">
        <meta name="apple-mobile-web-app-title" content="{{ $name }}">

        {{-- Google: square, 48 er multiple (48/96/192) --}}
        <link rel="icon" type="image/png" sizes="16x16" href="{{ $icon(16) }}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ $icon(32) }}">
        <link rel="icon" type="image/png" sizes="48x48" href="{{ $icon(48) }}">
        <link rel="icon" type="image/png" sizes="192x192" href="{{ $icon(192) }}">
        <link rel="apple-touch-icon" href="{{ $icon('apple') }}">

        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $name }}">
        <meta property="og:title" content="{{ $name }}">
        <meta property="og:description" content="{{ $desc }}">
        <meta property="og:url" content="{{ $canonical }}">
        <meta property="og:image" content="{{ $ogImage }}">
        <meta property="og:image:width" content="{{ $hasLogo ? 1200 : 192 }}">
        <meta property="og:image:height" content="{{ $hasLogo ? 630 : 192 }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $name }}">
        <meta name="twitter:description" content="{{ $desc }}">
        <meta name="twitter:image" content="{{ $ogImage }}">

        <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
