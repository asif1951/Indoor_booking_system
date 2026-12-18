<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Voucher {{ $b->booking_code }} — {{ $site['site_name'] }}</title>
    <style>
        :root {
            --ink: #0f172a;
            --muted: #64748b;
            --line: #e2e8f0;
            --soft: #f8fafc;
            --brand: #0b1634;
            --accent: #ff6b1a;
            --ok: #047857;
            --ok-bg: #ecfdf5;
            --warn: #b45309;
            --warn-bg: #fffbeb;
            --bad: #b91c1c;
            --bad-bg: #fef2f2;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, "Nirmala UI", "Noto Sans Bengali", sans-serif;
            color: var(--ink);
            background: #eef1f6;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            line-height: 1.45;
        }

        /* ---------- toolbar (print e hide) ---------- */
        .toolbar {
            max-width: 820px; margin: 18px auto 0; padding: 0 16px;
            display: flex; gap: 10px; flex-wrap: wrap; align-items: center; justify-content: space-between;
        }
        .toolbar .hint { font-size: 12.5px; color: var(--muted); }
        .btns { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn {
            appearance: none; border: 0; cursor: pointer; text-decoration: none;
            display: inline-flex; align-items: center; gap: 8px;
            padding: 10px 18px; border-radius: 999px; font-size: 14px; font-weight: 600;
            font-family: inherit; transition: transform .08s ease, box-shadow .15s ease;
        }
        .btn:active { transform: translateY(1px); }
        .btn-primary { background: var(--brand); color: #fff; box-shadow: 0 4px 14px rgba(11,22,52,.25); }
        .btn-accent  { background: var(--accent); color: #fff; box-shadow: 0 4px 14px rgba(255,107,26,.3); }
        .btn-ghost   { background: #fff; color: var(--ink); border: 1px solid var(--line); }
        .btn svg { width: 16px; height: 16px; }

        /* ---------- voucher sheet ---------- */
        .sheet {
            position: relative; overflow: hidden;
            max-width: 820px; margin: 16px auto 40px; background: #fff;
            border-radius: 14px; box-shadow: 0 10px 40px rgba(15,23,42,.12);
        }
        .topbar { height: 8px; background: linear-gradient(90deg, var(--brand), var(--accent)); }

        .head {
            display: flex; justify-content: space-between; align-items: center; gap: 16px;
            padding: 26px 34px 20px;
        }
        .brand { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .brand img { max-height: 58px; max-width: 150px; object-fit: contain; display: block; }
        .brand h1 { margin: 0; font-size: 20px; line-height: 1.2; color: var(--brand); letter-spacing: .2px; }
        .brand p { margin: 3px 0 0; font-size: 12.5px; color: var(--muted); max-width: 320px; }
        .doc { text-align: right; flex-shrink: 0; }
        .doc .kicker { font-size: 11px; letter-spacing: 2.4px; text-transform: uppercase; color: var(--muted); font-weight: 700; }
        .doc .title { font-size: 24px; font-weight: 800; color: var(--brand); margin-top: 2px; text-transform: uppercase; letter-spacing: .5px; }

        .status-row {
            display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;
            margin: 0 34px; padding: 16px 20px; border-radius: 12px;
            background: var(--soft); border: 1px solid var(--line);
        }
        .code-label { font-size: 11px; letter-spacing: 1.8px; text-transform: uppercase; color: var(--muted); font-weight: 700; }
        .code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 24px; font-weight: 800; letter-spacing: 2px; color: var(--brand); margin-top: 2px; }
        .badge {
            display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 999px;
            font-size: 12.5px; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; border: 1.5px solid;
        }
        .badge i { width: 8px; height: 8px; border-radius: 50%; background: currentColor; display: inline-block; }
        .badge.confirmed { color: var(--ok);   background: var(--ok-bg);   border-color: #a7f3d0; }
        .badge.pending   { color: var(--warn); background: var(--warn-bg); border-color: #fde68a; }
        .badge.cancelled { color: var(--bad);  background: var(--bad-bg);  border-color: #fecaca; }

        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; padding: 22px 34px 4px; }
        .card { border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; }
        .card h3 {
            margin: 0 0 10px; font-size: 11px; letter-spacing: 1.8px; text-transform: uppercase;
            color: var(--accent); font-weight: 800;
        }
        .kv { display: flex; justify-content: space-between; gap: 14px; padding: 6px 0; font-size: 14px; border-bottom: 1px dashed var(--line); }
        .kv:last-child { border-bottom: 0; }
        .kv span:first-child { color: var(--muted); flex-shrink: 0; }
        .kv span:last-child { font-weight: 600; text-align: right; word-break: break-word; }

        .table-wrap { padding: 18px 34px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        thead th {
            background: var(--brand); color: #fff; text-align: left; padding: 10px 14px;
            font-size: 11.5px; letter-spacing: 1.4px; text-transform: uppercase; font-weight: 700;
        }
        thead th:first-child { border-radius: 10px 0 0 0; width: 56px; }
        thead th:last-child  { border-radius: 0 10px 0 0; text-align: right; }
        tbody td { padding: 11px 14px; border-bottom: 1px solid var(--line); }
        tbody td:last-child { text-align: right; font-weight: 600; }
        tbody tr:nth-child(even) td { background: var(--soft); }
        tfoot td { padding: 14px; font-weight: 800; font-size: 16px; border-top: 2px solid var(--brand); }
        tfoot td:first-child { text-align: right; color: var(--muted); font-size: 12px; letter-spacing: 1.6px; text-transform: uppercase; }
        tfoot td:last-child { text-align: right; color: var(--brand); font-size: 20px; }

        .note {
            margin: 20px 34px 0; padding: 14px 18px; border-radius: 12px; font-size: 13px;
            background: var(--warn-bg); border: 1px solid #fde68a; color: #78350f;
        }
        .note.ok { background: var(--ok-bg); border-color: #a7f3d0; color: #065f46; }
        .note.bad { background: var(--bad-bg); border-color: #fecaca; color: #7f1d1d; }
        .terms { padding: 18px 34px 0; font-size: 12.5px; color: var(--muted); }
        .terms h4 { margin: 0 0 6px; font-size: 11px; letter-spacing: 1.8px; text-transform: uppercase; color: var(--ink); }
        .terms ul { margin: 0; padding-left: 18px; }
        .terms li { margin: 3px 0; }

        .foot {
            margin-top: 24px; padding: 16px 34px 22px; border-top: 1px dashed var(--line);
            display: flex; justify-content: space-between; gap: 14px; flex-wrap: wrap;
            font-size: 12px; color: var(--muted);
        }
        .foot strong { color: var(--ink); }

        .watermark {
            position: absolute; top: 46%; left: 50%; transform: translate(-50%, -50%) rotate(-24deg);
            font-size: 96px; font-weight: 900; letter-spacing: 8px; text-transform: uppercase;
            pointer-events: none; white-space: nowrap; opacity: .06; user-select: none;
        }
        .watermark.confirmed { color: var(--ok); }
        .watermark.pending   { color: var(--warn); }
        .watermark.cancelled { color: var(--bad); opacity: .1; }

        @media (max-width: 640px) {
            .head { flex-direction: column; align-items: flex-start; padding: 22px 20px 16px; }
            .doc { text-align: left; }
            .status-row { margin: 0 20px; }
            .grid { grid-template-columns: 1fr; padding: 18px 20px 0; }
            .table-wrap, .terms { padding-left: 20px; padding-right: 20px; }
            .note { margin-left: 20px; margin-right: 20px; }
            .foot { padding: 14px 20px 20px; }
            .code { font-size: 20px; }
            .watermark { font-size: 54px; }
        }

        /* ---------- print / PDF ---------- */
        @page { size: A4; margin: 10mm; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet { margin: 0; max-width: none; box-shadow: none; border-radius: 0; }
            .grid { grid-template-columns: 1fr 1fr; padding: 18px 28px 0; }
            .head, .table-wrap, .terms { padding-left: 28px; padding-right: 28px; }
            .status-row, .note { margin-left: 28px; margin-right: 28px; }
            .foot { padding-left: 28px; padding-right: 28px; }
            .card, tr, .status-row, .note { break-inside: avoid; }
            .watermark { font-size: 96px; }
        }
    </style>
</head>
<body>

@php
    $statusLabel = ['confirmed' => 'Confirmed', 'pending' => 'Pending verification', 'cancelled' => 'Cancelled'][$status] ?? ucfirst($status);
    $method      = ['bkash' => 'bKash', 'nagad' => 'Nagad'][strtolower((string) $b->payment_method)] ?? ucfirst((string) $b->payment_method);
    $phones      = collect($site['phones'] ?? [])->pluck('number')->filter()->implode(' · ');
    $category    = $b->sport->name ?? null;
@endphp

<div class="toolbar">
    <span class="hint">Tip: choose <strong>“Save as PDF”</strong> in the print window to download this voucher.</span>
    <div class="btns">
        <button type="button" class="btn btn-ghost" onclick="window.history.length > 1 ? history.back() : (location.href='/')">
            ← Back
        </button>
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
    <div class="topbar"></div>
    <div class="watermark {{ $status }}" aria-hidden="true">{{ $statusLabel === 'Pending verification' ? 'Pending' : $statusLabel }}</div>

    <header class="head">
        <div class="brand">
            @if (!empty($site['logo']))
                <img src="{{ $site['logo'] }}" alt="{{ $site['site_name'] }}">
            @endif
            <div>
                <h1>{{ $site['site_name'] }}</h1>
                @if (!empty($site['address']))<p>{{ $site['address'] }}</p>@endif
            </div>
        </div>
        <div class="doc">
            <div class="kicker">Booking</div>
            <div class="title">Voucher</div>
        </div>
    </header>

    <section class="status-row">
        <div>
            <div class="code-label">Booking code</div>
            <div class="code">{{ $b->booking_code }}</div>
        </div>
        <span class="badge {{ $status }}"><i></i>{{ $statusLabel }}</span>
    </section>

    <section class="grid">
        <div class="card">
            <h3>Customer</h3>
            <div class="kv"><span>Name</span><span>{{ $b->customer_name }}</span></div>
            <div class="kv"><span>Phone</span><span>{{ $b->customer_phone }}</span></div>
            <div class="kv"><span>Issued</span><span>{{ $issued }}</span></div>
        </div>

        <div class="card">
            <h3>Booking details</h3>
            @if ($b->ground)
                <div class="kv"><span>Ground</span><span>{{ $b->ground->name }}</span></div>
                @if ($b->ground->location)
                    <div class="kv"><span>Location</span><span>{{ $b->ground->location }}</span></div>
                @endif
            @endif
            @if ($category)
                <div class="kv"><span>Category</span><span>{{ $category }}</span></div>
            @endif
            <div class="kv"><span>Date</span><span>{{ $date }}</span></div>
            <div class="kv"><span>Time</span><span>{{ $range }}</span></div>
            <div class="kv"><span>Duration</span><span>{{ $duration }}</span></div>
        </div>
    </section>

    <section class="table-wrap">
        <table>
            <thead>
                <tr><th>#</th><th>Time slot</th><th>Amount</th></tr>
            </thead>
            <tbody>
                @foreach ($items as $i => $it)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $it['time'] }}</td>
                        <td>৳{{ number_format($it['price'], $it['price'] == floor($it['price']) ? 0 : 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">Total amount</td>
                    <td>৳{{ number_format($total, $total == floor($total) ? 0 : 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </section>

    <section class="grid" style="padding-top:18px">
        <div class="card">
            <h3>Payment</h3>
            <div class="kv"><span>Method</span><span>{{ $method ?: '—' }}</span></div>
            <div class="kv"><span>Transaction ID</span><span>{{ $b->transaction_id ?: '—' }}</span></div>
        </div>
        <div class="card">
            <h3>{{ count($codes) > 1 ? 'Booking codes' : 'Reference' }}</h3>
            @if (count($codes) > 1)
                @foreach ($codes as $c)
                    <div class="kv"><span>Slot {{ $loop->iteration }}</span><span style="font-family:ui-monospace,Menlo,Consolas,monospace">{{ $c }}</span></div>
                @endforeach
            @else
                <div class="kv"><span>Code</span><span style="font-family:ui-monospace,Menlo,Consolas,monospace">{{ $b->booking_code }}</span></div>
                <div class="kv"><span>Slots</span><span>{{ count($items) }}</span></div>
            @endif
        </div>
    </section>

    @if ($status === 'confirmed')
        <div class="note ok"><strong>Booking confirmed.</strong> Your payment has been verified. Please show this voucher or your booking code at the venue.</div>
    @elseif ($status === 'pending')
        <div class="note"><strong>Awaiting confirmation.</strong> Your booking will be confirmed once your payment is verified. Keep this voucher and open the same link again later to see the updated status.</div>
    @else
        <div class="note bad"><strong>This booking has been cancelled.</strong> This voucher is no longer valid for entry.</div>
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
        <div>
            <strong>{{ $site['site_name'] }}</strong>
            @if ($phones) · {{ $phones }}@endif
            @if (!empty($site['email'])) · {{ $site['email'] }}@endif
        </div>
        <div>This is a computer-generated voucher.</div>
    </footer>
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
