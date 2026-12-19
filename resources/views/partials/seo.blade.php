@php
    $f = \App\Models\Setting::footerData();
    $name = $f['site_name'] ?? config('app.name');
    $hasLogo = ! empty($f['logo']);
    $ver = $hasLogo ? substr(md5($f['logo']), 0, 8) : '1';
    $icon = fn ($s) => url("/brand/icon/{$s}.png") . '?v=' . $ver;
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
        <meta name="theme-color" content="#0f2352">
        <meta name="application-name" content="{{ $name }}">
        <meta name="apple-mobile-web-app-title" content="{{ $name }}">

        <link rel="icon" href="{{ $icon(48) }}" sizes="48x48" type="image/png">
        <link rel="icon" href="{{ $icon(192) }}" sizes="192x192" type="image/png">
        <link rel="apple-touch-icon" href="{{ $icon(192) }}">

        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $name }}">
        <meta property="og:title" content="{{ $name }}">
        <meta property="og:description" content="{{ $desc }}">
        <meta property="og:url" content="{{ $canonical }}">
        @if ($hasLogo)
        <meta property="og:image" content="{{ $icon(512) }}">
        @endif
        <meta name="twitter:card" content="summary">
        <meta name="twitter:title" content="{{ $name }}">
        <meta name="twitter:description" content="{{ $desc }}">
        @if ($hasLogo)
        <meta name="twitter:image" content="{{ $icon(512) }}">
        @endif

        <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
