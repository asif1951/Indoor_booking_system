<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('partials.csp')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $r['title'] }}{{ $site['name_in_logo'] ? '' : ' — ' . $site['site_name'] }}</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ \App\Services\BrandIcons::url('32') }}">
    @php
        $p = $r['paginator'];
        $first = $p->currentPage() === 1;
        $last = ! $p->hasMorePages();
        $money = fn ($v) => $v;
        $q = request()->except('page', 'print');
        $url = fn ($page, $extra = []) => request()->url() . '?' . http_build_query(array_merge($q, ['page' => $page], $extra));
        $phones = collect($site['phones'] ?? [])->pluck('number')->filter()->implode(', ');
    @endphp
    <style>
        :root { --ink: #111827; --body: #1f2937; --muted: #6b7280; --line: #d1d5db; --soft: #f3f4f6; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: "Segoe UI", -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, "Nirmala UI", "Noto Sans Bengali", sans-serif;
            color: var(--body); background: #e5e7eb; line-height: 1.45; font-size: 13px;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        a { color: inherit; }

        /* toolbar (print e hide) */
        .toolbar { max-width: {{ $r['landscape'] ? '1123px' : '794px' }}; margin: 8px auto 0; padding: 0 12px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center; justify-content: space-between; }
        .toolbar .hint { font-size: 12.5px; color: var(--muted); }
        .btns { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .btn { appearance: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; padding: 8px 16px; border-radius: 4px; font: 600 13px/1 inherit; font-family: inherit; border: 1px solid var(--ink); background: #fff; color: var(--ink); }
        .btn:hover { background: var(--soft); }
        .btn-solid { background: var(--ink); color: #fff; }
        .btn-solid:hover { background: #000; }
        select.btn { padding: 7px 10px; }

        /* sheet */
        .sheet { position: relative; max-width: {{ $r['landscape'] ? '1123px' : '794px' }}; margin: 8px auto 24px; background: #fff; border: 1px solid #cfd4dc; box-shadow: 0 6px 24px rgba(0,0,0,.10); padding: 28px 32px 20px; overflow: hidden; min-height: 400px; }
        .watermark { position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 72%; max-width: 620px; opacity: .17; filter: grayscale(1) contrast(1.15); pointer-events: none; user-select: none; z-index: 0; }
        .watermark img { width: 100%; height: auto; display: block; }
        .sheet > *:not(.watermark) { position: relative; z-index: 1; }

        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; padding-bottom: 12px; border-bottom: 2px solid var(--ink); }
        .brand { display: flex; gap: 12px; align-items: center; min-width: 0; }
        .brand img { max-height: 54px; max-width: 110px; object-fit: contain; display: block; filter: grayscale(1); }
        .brand.logo-only { flex-direction: column; align-items: flex-start; gap: 4px; }
        .brand.logo-only img { max-height: 68px; max-width: 210px; }
        .brand h1 { margin: 0; font-size: 18px; color: var(--ink); }
        .brand p { margin: 2px 0 0; font-size: 12px; color: var(--muted); max-width: 320px; }
        .doc { text-align: right; flex-shrink: 0; }
        .doc .title { font-size: 19px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; color: var(--ink); }
        .doc .sub { margin-top: 3px; font-size: 12px; color: var(--muted); }

        .meta { display: flex; flex-wrap: wrap; gap: 6px 22px; margin-top: 10px; font-size: 12px; color: var(--muted); }
        .meta b { color: var(--ink); }

        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); border: 1px solid var(--ink); margin-top: 14px; }
        .card { padding: 8px 12px; border-right: 1px solid var(--line); }
        .card:last-child { border-right: 0; }
        .lbl { font-size: 10px; letter-spacing: 1.4px; text-transform: uppercase; color: var(--muted); font-weight: 700; }
        .val { margin-top: 2px; font-weight: 700; color: var(--ink); font-size: 15px; }

        h2 { margin: 18px 0 6px; font-size: 11px; letter-spacing: 1.8px; text-transform: uppercase; color: var(--ink); padding-bottom: 4px; border-bottom: 1px solid var(--ink); }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; break-inside: avoid; }
        th { background: rgba(229,231,235,.75); color: var(--ink); text-align: left; padding: 7px 9px; font-size: 10.5px; letter-spacing: 1.1px; text-transform: uppercase; border: 1px solid var(--line); }
        td { padding: 6px 9px; border: 1px solid var(--line); color: var(--ink); vertical-align: top; word-break: break-word; }
        th.r, td.r { text-align: right; white-space: nowrap; }
        th.n, td.n { width: 40px; text-align: center; }
        tbody tr:nth-child(even) td { background: rgba(17,24,39,.035); }
        tfoot td { font-weight: 800; background: rgba(229,231,235,.75) !important; border-top: 2px solid var(--ink); }
        .empty { text-align: center; color: var(--muted); padding: 22px; }

        .grand { margin-top: 14px; margin-left: auto; width: min(100%, 360px); border: 1px solid var(--ink); }
        .grand div { display: flex; justify-content: space-between; gap: 16px; padding: 7px 12px; border-bottom: 1px solid var(--line); font-weight: 700; color: var(--ink); }
        .grand div:last-child { border-bottom: 0; background: rgba(229,231,235,.75); font-size: 14px; }

        .pager { margin-top: 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; font-size: 12px; color: var(--muted); }
        .pages { display: flex; gap: 4px; flex-wrap: wrap; }
        .pages a, .pages span { min-width: 30px; padding: 5px 9px; text-align: center; border: 1px solid var(--line); text-decoration: none; color: var(--ink); border-radius: 3px; background: #fff; }
        .pages span.cur { background: var(--ink); color: #fff; border-color: var(--ink); }
        .pages span.dis { color: #9ca3af; }
        .pages a:hover { background: var(--soft); }

        .foot { margin-top: 20px; padding-top: 10px; border-top: 2px solid var(--ink); font-size: 11.5px; color: var(--muted); }
        .foot-row { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .foot strong { color: var(--ink); }
        .gen { margin-top: 6px; text-align: center; }
        .gen a { color: var(--ink); font-weight: 700; text-decoration: none; }

        /* Onek column (jemon Booking Report) A4 portrait e fit korar jonno */
        table.dense th, table.dense td { padding: 4px 4px; font-size: 10px; overflow-wrap: anywhere; }
        table.dense th { letter-spacing: .3px; font-size: 9px; }
        table.dense th.n, table.dense td.n { width: 24px; }

        @media (max-width: 680px) {
            .sheet { padding: 18px 14px; overflow-x: auto; }
            .head { flex-direction: column; }
            .doc { text-align: left; }
            table.wide { min-width: 560px; } /* chhoto table phone e fit hoy */
        }

        @page { size: A4 {{ $r['landscape'] ? 'landscape' : 'portrait' }}; margin: 10mm 10mm 12mm; }
        @media print {
            html, body { background: #fff; }
            .no-print { display: none !important; }
            .sheet { max-width: none; margin: 0; border: 0; box-shadow: none; padding: 0; min-height: 0; overflow: visible; }
            /* watermark fixed => screen er majhe, ar har printed page e logo */
            .watermark { width: 68%; max-width: none; opacity: .16; }
            td, th { font-size: 11px; }
            table.dense th, table.dense td { font-size: 9px; padding: 3px 3px; }
            table.dense th { font-size: 8px; }
            tr { page-break-inside: avoid; }
            thead { display: table-header-group; }
        }
    </style>
</head>
<body>

<div class="toolbar no-print">
    <span class="hint">Page {{ $p->currentPage() }} of {{ $p->lastPage() }} · {{ number_format($p->total()) }} record(s). Choose <strong>“Save as PDF”</strong> in the print window to download.</span>
    <div class="btns">
        <form method="get" action="{{ request()->url() }}" style="display:inline">
            @foreach ($q as $k => $v) @if ($k !== 'per_page' && is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            <select name="per_page" class="btn" id="per-page" title="Rows per page">
                @foreach ($r['perPageOptions'] as $o)<option value="{{ $o }}" @selected($r['perPage'] === $o)>{{ $o }} rows / page</option>@endforeach
            </select>
        </form>
        <a class="btn" href="{{ url('/admin/reports') }}">← Reports</a>
        <button type="button" class="btn btn-solid" id="btn-print">Print</button>
    </div>
</div>

<main class="sheet">
    @if (!empty($site['logo']))
        <div class="watermark" aria-hidden="true"><img src="{{ $site['logo'] }}" alt=""></div>
    @endif

    <header class="head">
        {{-- Site name khali = nam logo tei ache, tai shudhu logo --}}
        <div class="brand{{ $site['name_in_logo'] ? ' logo-only' : '' }}">
            @if (!empty($site['logo']))<img src="{{ $site['logo'] }}" alt="{{ $site['name_in_logo'] ? 'Logo' : $site['site_name'] }}">@endif
            <div>
                @if (!$site['name_in_logo'])<h1>{{ $site['site_name'] }}</h1>@endif
                @if (!empty($site['address']))<p>{{ $site['address'] }}</p>@endif
            </div>
        </div>
        <div class="doc">
            <div class="title">{{ $r['title'] }}</div>
            <div class="sub">{{ $r['period'] }}</div>
        </div>
    </header>

    <div class="meta">
        <span>Generated: <b>{{ $issued }}</b></span>
        @foreach ($r['filters'] as $k => $v)<span>{{ $k }}: <b>{{ $v }}</b></span>@endforeach
        <span>Page: <b>{{ $p->currentPage() }} / {{ $p->lastPage() }}</b></span>
    </div>

    @if ($first)
        <section class="cards">
            @foreach ($r['cards'] as [$l, $v])
                <div class="card"><div class="lbl">{{ $l }}</div><div class="val">{{ $v }}</div></div>
            @endforeach
        </section>

        @foreach ($r['blocks'] ?? [] as $blk)
            <h2>{{ $blk['title'] }}</h2>
            <table>
                <thead><tr>@foreach ($blk['cols'] as $c)<th class="{{ $c[1] ?? '' }}">{{ $c[0] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($blk['rows'] as $row)
                        <tr>@foreach ($row as $i => $cell)<td class="{{ $blk['cols'][$i][1] ?? '' }}">{{ $cell }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
                @if (!empty($blk['foot']))
                    <tfoot><tr>@foreach ($blk['foot'] as $i => $cell)<td class="{{ $blk['cols'][$i][1] ?? '' }}">{{ $cell }}</td>@endforeach</tr></tfoot>
                @endif
            </table>
        @endforeach
    @endif

    @if (!empty($r['tableTitle']))<h2>{{ $r['tableTitle'] }}</h2>@endif
    <table class="{{ count($r['cols']) > 8 ? 'dense' : '' }} {{ count($r['cols']) > 4 ? 'wide' : '' }}" style="{{ empty($r['tableTitle']) ? 'margin-top:14px' : '' }}">
        <thead><tr>@foreach ($r['cols'] as $c)<th class="{{ $c[1] ?? '' }}">{{ $c[0] }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($r['rows'] as $row)
                <tr>@foreach ($row as $i => $cell)<td class="{{ $r['cols'][$i][1] ?? '' }}">{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($r['cols']) }}" class="empty">No records found for this period.</td></tr>
            @endforelse
        </tbody>
        @if (!empty($r['pageFoot']) && count($r['rows']))
            <tfoot><tr>@foreach ($r['pageFoot'] as $i => $cell)<td class="{{ $r['cols'][$i][1] ?? '' }}">{{ $cell }}</td>@endforeach</tr></tfoot>
        @endif
    </table>

    @if ($last)
        <div class="grand">
            @foreach ($r['foot'] as [$l, $v])<div><span>{{ $l }}</span><span>{{ $v }}</span></div>@endforeach
        </div>
    @endif

    @if ($p->lastPage() > 1)
        <nav class="pager no-print">
            <span>Showing {{ $p->firstItem() }}–{{ $p->lastItem() }} of {{ number_format($p->total()) }}</span>
            <div class="pages">
                @if ($p->onFirstPage())<span class="dis">‹ Prev</span>@else<a href="{{ $url($p->currentPage() - 1) }}">‹ Prev</a>@endif
                @foreach (range(max(1, $p->currentPage() - 3), min($p->lastPage(), $p->currentPage() + 3)) as $n)
                    @if ($n === $p->currentPage())<span class="cur">{{ $n }}</span>@else<a href="{{ $url($n) }}">{{ $n }}</a>@endif
                @endforeach
                @if ($p->hasMorePages())<a href="{{ $url($p->currentPage() + 1) }}">Next ›</a>@else<span class="dis">Next ›</span>@endif
            </div>
        </nav>
    @endif

    <footer class="foot">
        <div class="foot-row">
            <div>
                @if (!$site['name_in_logo'])<strong>{{ $site['site_name'] }}</strong>{{ $phones || !empty($site['email']) ? ' · ' : '' }}@endif
                {{ implode(' · ', array_filter([(string) $phones, $site['email'] ?? ''])) }}
            </div>
            <div>Computer-generated report · Page {{ $p->currentPage() }} of {{ $p->lastPage() }}</div>
        </div>
        <div class="gen">Generated by <a href="https://www.softniiq.com/" target="_blank" rel="noopener">SoftNiiq</a></div>
    </footer>
</main>

<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var original = document.title;
        var name = @json(preg_replace('/[^A-Za-z0-9]+/', '-', $r['title']) . '-p' . $p->currentPage());
        function doPrint() { document.title = name; window.print(); }
        window.addEventListener('afterprint', function () { document.title = original; });
        var per = document.getElementById('per-page');
        if (per) per.addEventListener('change', function () { per.form.submit(); });
        document.getElementById('btn-print').addEventListener('click', doPrint);
        if (new URLSearchParams(location.search).get('print') === '1') {
            window.addEventListener('load', function () { setTimeout(doPrint, 350); });
        }
    })();
</script>
</body>
</html>
