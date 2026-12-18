<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Voucher {{ $b->booking_code }} — {{ $site['site_name'] }}</title>
    <style>
        :root {
            --navy: #0b1634;
            --navy-2: #16275a;
            --accent: #ff6b1a;
            --ink: #0f172a;
            --muted: #64748b;
            --line: #e5e9f0;
            --soft: #f6f8fb;
            --ok: #047857;  --ok-bg: #ecfdf5;  --ok-line: #a7f3d0;
            --warn: #b45309; --warn-bg: #fffbeb; --warn-line: #fde68a;
            --bad: #b91c1c;  --bad-bg: #fef2f2;  --bad-line: #fecaca;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, "Nirmala UI", "Noto Sans Bengali", sans-serif;
            color: var(--ink); line-height: 1.45;
            background: radial-gradient(1200px 500px at 50% -120px, #dfe6f5 0%, #eef1f7 55%, #eef1f7 100%);
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        a { color: inherit; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }

        /* ---------- toolbar (print e hide) ---------- */
        .toolbar {
            max-width: 800px; margin: 20px auto 0; padding: 0 16px;
            display: flex; gap: 12px; flex-wrap: wrap; align-items: center; justify-content: space-between;
        }
        .toolbar .hint { font-size: 12.5px; color: var(--muted); }
        .btns { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn {
            appearance: none; border: 0; cursor: pointer; text-decoration: none;
            display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: 999px;
            font: 600 14px/1 inherit; font-family: inherit; transition: transform .08s ease, box-shadow .15s ease;
        }
        .btn:active { transform: translateY(1px); }
        .btn svg { width: 16px; height: 16px; }
        .btn-primary { background: var(--navy); color: #fff; box-shadow: 0 6px 16px rgba(11,22,52,.28); }
        .btn-accent  { background: var(--accent); color: #fff; box-shadow: 0 6px 16px rgba(255,107,26,.32); }
        .btn-ghost   { background: #fff; color: var(--ink); border: 1px solid var(--line); }

        /* ---------- sheet ---------- */
        .sheet {
            position: relative; overflow: hidden;
            max-width: 800px; margin: 16px auto 40px; background: #fff;
            border-radius: 18px; box-shadow: 0 18px 50px rgba(15,23,42,.16), 0 2px 6px rgba(15,23,42,.06);
        }

        /* ---------- hero ---------- */
        .hero {
            position: relative; color: #fff; padding: 26px 34px 24px;
            background:
                radial-gradient(420px 220px at 105% -30%, rgba(255,107,26,.55), rgba(255,107,26,0) 70%),
                radial-gradient(300px 200px at -5% 120%, rgba(255,255,255,.10), rgba(255,255,255,0) 70%),
                linear-gradient(135deg, var(--navy) 0%, var(--navy-2) 100%);
        }
        .hero-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 18px; }
        .brand { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .logo-tile {
            background: #fff; border-radius: 14px; padding: 8px; width: 62px; height: 62px; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center; box-shadow: 0 6px 18px rgba(0,0,0,.25);
        }
        .logo-tile img { max-width: 100%; max-height: 100%; object-fit: contain; display: block; }
        .logo-tile b { font-size: 22px; color: var(--navy); }
        .brand h1 { margin: 0; font-size: 21px; line-height: 1.2; letter-spacing: .2px; }
        .brand p { margin: 4px 0 0; font-size: 12.5px; color: rgba(255,255,255,.72); max-width: 330px; }
        .doc { text-align: right; flex-shrink: 0; }
        .kicker { font-size: 10.5px; letter-spacing: 3px; text-transform: uppercase; color: rgba(255,255,255,.7); font-weight: 700; }
        .doc-title { font-size: 26px; font-weight: 800; letter-spacing: .6px; text-transform: uppercase; margin-top: 2px; }

        .hero-code {
            margin-top: 22px; padding: 14px 18px; border-radius: 14px;
            background: rgba(255,255,255,.10); border: 1px solid rgba(255,255,255,.18);
            display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;
        }
        .lbl { font-size: 10.5px; letter-spacing: 2px; text-transform: uppercase; color: rgba(255,255,255,.7); font-weight: 700; }
        .code { font-size: 26px; font-weight: 800; letter-spacing: 3px; margin-top: 3px; }

        .badge {
            display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 999px;
            font-size: 12px; font-weight: 800; letter-spacing: 1.3px; text-transform: uppercase; border: 1.5px solid; background: #fff;
        }
        .badge i { width: 8px; height: 8px; border-radius: 50%; background: currentColor; display: inline-block; }
        .badge.confirmed { color: var(--ok);   border-color: var(--ok-line); }
        .badge.pending   { color: var(--warn); border-color: var(--warn-line); }
        .badge.cancelled { color: var(--bad);  border-color: var(--bad-line); }

        /* ---------- key tiles ---------- */
        .tiles { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; padding: 22px 34px 0; }
        .tile { background: var(--soft); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; }
        .tile .t-lbl { font-size: 10.5px; letter-spacing: 1.8px; text-transform: uppercase; color: var(--muted); font-weight: 700; }
        .tile .t-main { font-size: 20px; font-weight: 800; color: var(--navy); margin-top: 4px; line-height: 1.2; }
        .tile .t-sub { font-size: 12.5px; color: var(--muted); margin-top: 2px; }

        /* ---------- perforation ---------- */
        .perf { position: relative; height: 26px; margin: 22px 0 0; }
        .perf::before {
            content: ""; position: absolute; left: 30px; right: 30px; top: 50%;
            border-top: 2px dashed #d5dbe6;
        }
        .perf i, .perf b {
            position: absolute; top: 50%; width: 26px; height: 26px; border-radius: 50%;
            background: #eef1f7; transform: translateY(-50%); box-shadow: inset 0 2px 5px rgba(15,23,42,.10);
        }
        .perf i { left: -13px; }
        .perf b { right: -13px; }

        /* ---------- details ---------- */
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; padding: 18px 34px 0; }
        .card { border: 1px solid var(--line); border-radius: 14px; padding: 16px 18px; }
        .card h3 {
            margin: 0 0 8px; font-size: 10.5px; letter-spacing: 2px; text-transform: uppercase;
            color: var(--accent); font-weight: 800; display: flex; align-items: center; gap: 8px;
        }
        .card h3::after { content: ""; flex: 1; height: 1px; background: var(--line); }
        .kv { display: flex; justify-content: space-between; gap: 14px; padding: 7px 0; font-size: 14px; border-bottom: 1px dashed var(--line); }
        .kv:last-child { border-bottom: 0; }
        .kv span:first-child { color: var(--muted); flex-shrink: 0; }
        .kv span:last-child { font-weight: 600; text-align: right; word-break: break-word; }

        /* ---------- table ---------- */
        .table-wrap { padding: 18px 34px 0; }
        .table-box { border: 1px solid var(--line); border-radius: 14px; overflow: hidden; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        thead th {
            background: var(--soft); color: var(--muted); text-align: left; padding: 11px 16px;
            font-size: 10.5px; letter-spacing: 1.6px; text-transform: uppercase; font-weight: 800; border-bottom: 1px solid var(--line);
        }
        thead th:first-child { width: 56px; }
        thead th:last-child, tbody td:last-child { text-align: right; }
        tbody td { padding: 12px 16px; border-bottom: 1px solid var(--line); }
        tbody tr:last-child td { border-bottom: 0; }
        tbody td:first-child { color: var(--muted); font-weight: 700; }
        tbody td:last-child { font-weight: 700; }
        .total-bar {
            display: flex; justify-content: space-between; align-items: center; gap: 12px;
            padding: 16px 20px; color: #fff; background: linear-gradient(135deg, var(--navy), var(--navy-2));
        }
        .total-bar .lbl { color: rgba(255,255,255,.75); }
        .total-bar .amt { font-size: 28px; font-weight: 800; letter-spacing: .3px; }

        /* ---------- notes ---------- */
        .note { margin: 18px 34px 0; padding: 14px 18px; border-radius: 14px; font-size: 13px; border: 1px solid; display: flex; gap: 12px; align-items: flex-start; }
        .note .ic { flex-shrink: 0; width: 22px; height: 22px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 800; color: #fff; margin-top: 1px; }
        .note.ok   { background: var(--ok-bg);   border-color: var(--ok-line);   color: #065f46; } .note.ok .ic   { background: var(--ok); }
        .note.warn { background: var(--warn-bg); border-color: var(--warn-line); color: #78350f; } .note.warn .ic { background: var(--warn); }
        .note.bad  { background: var(--bad-bg);  border-color: var(--bad-line);  color: #7f1d1d; } .note.bad .ic  { background: var(--bad); }
        .terms { padding: 18px 34px 0; font-size: 12.5px; color: var(--muted); }
        .terms h4 { margin: 0 0 6px; font-size: 10.5px; letter-spacing: 2px; text-transform: uppercase; color: var(--ink); }
        .terms ul { margin: 0; padding-left: 18px; }
        .terms li { margin: 3px 0; }

        /* ---------- footer ---------- */
        .foot { margin-top: 24px; padding: 16px 34px 18px; border-top: 1px solid var(--line); background: var(--soft); }
        .foot-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; font-size: 12px; color: var(--muted); }
        .foot strong { color: var(--ink); }
        .gen { margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--line); text-align: center; font-size: 12px; color: var(--muted); }
        .gen a { color: var(--accent); font-weight: 800; text-decoration: none; letter-spacing: .3px; }
        .gen a:hover { text-decoration: underline; }
        .bar { height: 6px; background: linear-gradient(90deg, var(--navy), var(--accent)); }

        .watermark {
            position: absolute; top: 56%; left: 50%; transform: translate(-50%, -50%) rotate(-22deg);
            font-size: 104px; font-weight: 900; letter-spacing: 10px; text-transform: uppercase; white-space: nowrap;
            pointer-events: none; user-select: none; opacity: .045;
        }
        .watermark.confirmed { color: var(--ok); }
        .watermark.pending   { color: var(--warn); }
        .watermark.cancelled { color: var(--bad); opacity: .09; }

        /* ---------- mobile ---------- */
        @media (max-width: 640px) {
            .hero { padding: 22px 20px 20px; }
            .hero-top { flex-direction: column; }
            .doc { text-align: left; }
            .code { font-size: 20px; letter-spacing: 2px; }
            .tiles { grid-template-columns: 1fr; padding: 18px 20px 0; gap: 10px; }
            .grid { grid-template-columns: 1fr; padding: 14px 20px 0; }
            .table-wrap, .terms { padding-left: 20px; padding-right: 20px; }
            .note { margin-left: 20px; margin-right: 20px; }
            .foot { padding: 14px 20px 16px; }
            .watermark { font-size: 56px; }
        }

        /* ---------- print / PDF (A4, 1 page) ---------- */
        @page { size: A4; margin: 8mm; }
        @media print {
            body { background: #fff; font-size: 12.5px; }
            .toolbar { display: none !important; }
            .sheet { margin: 0; max-width: none; box-shadow: none; border-radius: 0; zoom: .8; }
            .perf i, .perf b { background: #fff; box-shadow: none; }
            .hero { padding: 20px 28px 18px; }
            .hero-code { margin-top: 16px; }
            .tiles { grid-template-columns: repeat(3, 1fr); padding: 16px 28px 0; }
            .perf { margin-top: 16px; }
            .grid { grid-template-columns: 1fr 1fr; padding: 14px 28px 0; }
            .table-wrap, .terms { padding-left: 28px; padding-right: 28px; }
            .note { margin: 14px 28px 0; }
            .foot { padding: 12px 28px 14px; margin-top: 16px; }
            .kv { padding: 5px 0; }
            .card, tr, .note, .tile, .total-bar { break-inside: avoid; }
        }
    </style>
</head>
<body>

@php
    $statusLabel = ['confirmed' => 'Confirmed', 'pending' => 'Pending verification', 'cancelled' => 'Cancelled'][$status] ?? ucfirst($status);
    $method      = ['bkash' => 'bKash', 'nagad' => 'Nagad'][strtolower((string) $b->payment_method)] ?? ucfirst((string) $b->payment_method);
    $phones      = collect($site['phones'] ?? [])->pluck('number')->filter()->implode(' · ');
    $category    = $b->sport->name ?? null;
    $d           = $b->booking_date;
    $money       = fn ($n) => '৳' . number_format($n, $n == floor($n) ? 0 : 2);
@endphp

<div class="toolbar">
    <span class="hint">Tip: choose <strong>“Save as PDF”</strong> in the print window to download this voucher.</span>
    <div class="btns">
        <button type="button" class="btn btn-ghost" onclick="window.history.length > 1 ? history.back() : (location.href='/')">← Back</button>
        <button type="button" class="btn btn-accent" id="btn-download">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 21h16"/></svg>
            Download PDF
        </button>
        <button type="button" class="btn btn-primary" id="btn-print">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
            Print
        </button>
    </div>
</div>

<main class="sheet" id="voucher">
    <div class="watermark {{ $status }}" aria-hidden="true">{{ $status }}</div>

    <header class="hero">
        <div class="hero-top">
            <div class="brand">
                <span class="logo-tile">
                    @if (!empty($site['logo']))
                        <img src="{{ $site['logo'] }}" alt="{{ $site['site_name'] }}">
                    @else
                        <b>{{ mb_strtoupper(mb_substr($site['site_name'], 0, 1)) }}</b>
                    @endif
                </span>
                <div>
                    <h1>{{ $site['site_name'] }}</h1>
                    @if (!empty($site['address']))<p>{{ $site['address'] }}</p>@endif
                </div>
            </div>
            <div class="doc">
                <div class="kicker">Booking</div>
                <div class="doc-title">Voucher</div>
            </div>
        </div>

        <div class="hero-code">
            <div>
                <div class="lbl">Booking code</div>
                <div class="code mono">{{ $b->booking_code }}</div>
            </div>
            <span class="badge {{ $status }}"><i></i>{{ $statusLabel }}</span>
        </div>
    </header>

    <section class="tiles">
        <div class="tile">
            <div class="t-lbl">Date</div>
            <div class="t-main">{{ $d->format('d M Y') }}</div>
            <div class="t-sub">{{ $d->format('l') }}</div>
        </div>
        <div class="tile">
            <div class="t-lbl">Time</div>
            <div class="t-main">{{ $range }}</div>
            <div class="t-sub">{{ count($items) }} {{ count($items) === 1 ? 'slot' : 'slots' }}</div>
        </div>
        <div class="tile">
            <div class="t-lbl">Duration</div>
            <div class="t-main">{{ $duration }}</div>
            <div class="t-sub">Total {{ $money($total) }}</div>
        </div>
    </section>

    <div class="perf" aria-hidden="true"><i></i><b></b></div>

    <section class="grid" style="padding-top:6px">
        <div class="card">
            <h3>Customer</h3>
            <div class="kv"><span>Name</span><span>{{ $b->customer_name }}</span></div>
            <div class="kv"><span>Phone</span><span>{{ $b->customer_phone }}</span></div>
            <div class="kv"><span>Issued</span><span>{{ $issued }}</span></div>
        </div>
        <div class="card">
            <h3>Venue</h3>
            @if ($b->ground)
                <div class="kv"><span>Ground</span><span>{{ $b->ground->name }}</span></div>
                @if ($b->ground->location)
                    <div class="kv"><span>Location</span><span>{{ $b->ground->location }}</span></div>
                @endif
            @endif
            @if ($category)
                <div class="kv"><span>Category</span><span>{{ $category }}</span></div>
            @endif
            <div class="kv"><span>Day</span><span>{{ $date }}</span></div>
        </div>
    </section>

    <section class="table-wrap">
        <div class="table-box">
            <table>
                <thead><tr><th>#</th><th>Time slot</th><th>Amount</th></tr></thead>
                <tbody>
                    @foreach ($items as $i => $it)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $it['time'] }}</td>
                            <td>{{ $money($it['price']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="total-bar">
                <span class="lbl">Total amount</span>
                <span class="amt">{{ $money($total) }}</span>
            </div>
        </div>
    </section>

    <section class="grid">
        <div class="card">
            <h3>Payment</h3>
            <div class="kv"><span>Method</span><span>{{ $method ?: '—' }}</span></div>
            <div class="kv"><span>Transaction ID</span><span class="mono">{{ $b->transaction_id ?: '—' }}</span></div>
        </div>
        <div class="card">
            <h3>{{ count($codes) > 1 ? 'Booking codes' : 'Reference' }}</h3>
            @if (count($codes) > 1)
                @foreach ($codes as $c)
                    <div class="kv"><span>Slot {{ $loop->iteration }}</span><span class="mono">{{ $c }}</span></div>
                @endforeach
            @else
                <div class="kv"><span>Code</span><span class="mono">{{ $b->booking_code }}</span></div>
                <div class="kv"><span>Slots</span><span>{{ count($items) }}</span></div>
            @endif
        </div>
    </section>

    @if ($status === 'confirmed')
        <div class="note ok"><span class="ic">✓</span><div><strong>Booking confirmed.</strong> Your payment has been verified. Please show this voucher or your booking code at the venue.</div></div>
    @elseif ($status === 'pending')
        <div class="note warn"><span class="ic">!</span><div><strong>Awaiting confirmation.</strong> Your booking will be confirmed once your payment is verified. Keep this voucher and open the same link again later to see the updated status.</div></div>
    @else
        <div class="note bad"><span class="ic">×</span><div><strong>This booking has been cancelled.</strong> This voucher is no longer valid for entry.</div></div>
    @endif

    <section class="terms">
        <h4>Please note</h4>
        <ul>
            <li>Show this voucher or your booking code at the venue.</li>
            <li>Please arrive a few minutes before your slot starts.</li>
            <li>Play time ends at the slot end time shown above.</li>
        </ul>
    </section>

    <footer class="foot">
        <div class="foot-row">
            <div>
                <strong>{{ $site['site_name'] }}</strong>
                @if ($phones) · {{ $phones }}@endif
                @if (!empty($site['email'])) · {{ $site['email'] }}@endif
            </div>
            <div>This is a computer-generated voucher.</div>
        </div>
        <div class="gen">Generated by <a href="https://www.softniiq.com/" target="_blank" rel="noopener">SoftNiiq</a></div>
    </footer>
    <div class="bar"></div>
</main>

<script>
    (function () {
        var code = @json($b->booking_code);
        var original = document.title;

        function doPrint(asPdf) {
            // Chrome/Edge PDF file name = page title
            if (asPdf) document.title = 'Voucher-' + code;
            window.print();
        }
        window.addEventListener('afterprint', function () { document.title = original; });

        document.getElementById('btn-print').addEventListener('click', function () { doPrint(false); });
        document.getElementById('btn-download').addEventListener('click', function () { doPrint(true); });

        var q = new URLSearchParams(location.search);
        if (q.get('download') === '1' || q.get('print') === '1') {
            window.addEventListener('load', function () { setTimeout(function () { doPrint(q.get('download') === '1'); }, 350); });
        }
    })();
</script>
</body>
</html>
