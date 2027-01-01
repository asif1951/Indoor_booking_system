<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('partials.csp')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Voucher {{ $b->booking_code }}{{ $site['name_in_logo'] ? '' : ' — ' . $site['site_name'] }}</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ \App\Services\BrandIcons::url('32') }}">
    <style>
        :root { --ink: #111827; --body: #1f2937; --muted: #6b7280; --line: #d1d5db; --soft: #f3f4f6; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: "Segoe UI", -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, "Nirmala UI", "Noto Sans Bengali", sans-serif;
            color: var(--body); background: #e5e7eb; line-height: 1.5; font-size: 14px;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        a { color: inherit; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }

        /* ---------- toolbar (print e hide) ---------- */
        .toolbar {
            max-width: 794px; margin: 20px auto 0; padding: 0 12px;
            display: flex; gap: 12px; flex-wrap: wrap; align-items: center; justify-content: space-between;
        }
        .toolbar .hint { font-size: 12.5px; color: var(--muted); }
        .btns { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            appearance: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px;
            padding: 9px 18px; border-radius: 4px; font: 600 13.5px/1 inherit; font-family: inherit;
            border: 1px solid var(--ink); background: #fff; color: var(--ink);
        }
        .btn:hover { background: var(--soft); }
        .btn-solid { background: var(--ink); color: #fff; }
        .btn-solid:hover { background: #000; }
        .btn svg { width: 15px; height: 15px; }

        /* ---------- document ---------- */
        .sheet {
            position: relative; overflow: hidden; max-width: 794px; margin: 14px auto 40px;
            background: #fff; border: 1px solid #cfd4dc; box-shadow: 0 6px 24px rgba(0,0,0,.10);
            padding: 40px 48px 28px;
        }
        .watermark {
            position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
            width: 74%; max-width: 560px; opacity: .17; filter: grayscale(1) contrast(1.15);
            pointer-events: none; user-select: none; z-index: 0;
        }
        .watermark img { width: 100%; height: auto; display: block; }
        .sheet > *:not(.watermark) { position: relative; }

        /* header */
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 18px; border-bottom: 2px solid var(--ink); }
        .brand { display: flex; gap: 14px; align-items: center; min-width: 0; }
        .brand img { max-height: 60px; max-width: 120px; object-fit: contain; display: block; filter: grayscale(1); }
        .brand.logo-only { flex-direction: column; align-items: flex-start; gap: 4px; }
        .brand.logo-only img { max-height: 68px; max-width: 210px; }
        .brand h1 { margin: 0; font-size: 20px; line-height: 1.25; color: var(--ink); letter-spacing: .2px; }
        .brand p { margin: 3px 0 0; font-size: 12.5px; color: var(--muted); max-width: 300px; }
        .doc { text-align: right; flex-shrink: 0; }
        .doc .title { font-size: 22px; font-weight: 700; letter-spacing: 3px; text-transform: uppercase; color: var(--ink); }
        .doc .sub { margin-top: 4px; font-size: 12.5px; color: var(--muted); }

        /* reference strip */
        .ref { display: grid; grid-template-columns: 1.4fr 1fr 1fr; border: 1px solid var(--ink); margin-top: 18px; }
        .ref > div { padding: 10px 14px; border-right: 1px solid var(--line); }
        .ref > div:last-child { border-right: 0; }
        .lbl { font-size: 10.5px; letter-spacing: 1.6px; text-transform: uppercase; color: var(--muted); font-weight: 700; }
        .val { margin-top: 3px; font-weight: 700; color: var(--ink); font-size: 15px; word-break: break-word; }
        .val.code { font-size: 17px; letter-spacing: 1.5px; }
        .status {
            display: inline-block; margin-top: 2px; padding: 3px 12px; border: 2px solid var(--ink);
            font-weight: 800; font-size: 12.5px; letter-spacing: 1.6px; text-transform: uppercase; color: var(--ink);
        }
        .status.cancelled { text-decoration: line-through; border-style: dashed; }
        .status.pending { border-style: dashed; }

        /* sections */
        .section { margin-top: 22px; }
        .section h2 {
            margin: 0 0 8px; font-size: 11.5px; letter-spacing: 2px; text-transform: uppercase; color: var(--ink);
            padding-bottom: 5px; border-bottom: 1px solid var(--ink);
        }
        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; }
        table { width: 100%; border-collapse: collapse; }
        .kv td { padding: 7px 0; border-bottom: 1px solid var(--soft); vertical-align: top; }
        .kv tr:last-child td { border-bottom: 0; }
        .kv td:first-child { color: var(--muted); width: 38%; padding-right: 12px; }
        .kv td:last-child { color: var(--ink); font-weight: 600; text-align: right; word-break: break-word; }

        /* slots table */
        .grid th {
            background: rgba(229,231,235,.75); color: var(--ink); text-align: left; padding: 9px 12px; font-size: 11px;
            letter-spacing: 1.5px; text-transform: uppercase; border: 1px solid var(--line);
        }
        .grid td { padding: 9px 12px; border: 1px solid var(--line); color: var(--ink); }
        .grid th.r, .grid td.r { text-align: right; white-space: nowrap; }
        .grid th.n, .grid td.n { width: 52px; text-align: center; }
        .grid tfoot td { font-weight: 800; background: rgba(229,231,235,.75); border-top: 2px solid var(--ink); }
        .grid tfoot .total { font-size: 16px; }
        .grid tfoot tr.sub td { font-weight: 600; background: transparent; border-top: 1px solid var(--line); }
        .summary { margin-top: 8px; font-size: 12.5px; color: var(--muted); display: flex; gap: 20px; flex-wrap: wrap; }
        .summary b { color: var(--ink); }

        /* status text + terms */
        .statement { margin-top: 20px; padding: 11px 14px; border: 1px solid var(--ink); font-size: 13px; color: var(--ink); }
        .terms { margin-top: 18px; font-size: 12.5px; color: var(--muted); }
        .terms h2 { margin: 0 0 8px; font-size: 11.5px; letter-spacing: 2px; text-transform: uppercase; color: var(--ink); padding-bottom: 5px; border-bottom: 1px solid var(--line); }
        .terms ol { margin: 0; padding-left: 18px; }
        .terms li { margin: 3px 0; }

        /* footer */
        .foot { margin-top: 24px; padding-top: 12px; border-top: 2px solid var(--ink); font-size: 12px; color: var(--muted); }
        .foot-row { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .foot strong { color: var(--ink); }
        .gen { margin-top: 8px; text-align: center; font-size: 12px; color: var(--muted); }
        .gen a { color: var(--ink); font-weight: 700; text-decoration: none; }

        /* ---------- mobile ---------- */
        @media (max-width: 680px) {
            .sheet { padding: 24px 18px 20px; margin-top: 10px; }
            .head { flex-direction: column; gap: 14px; }
            .doc { text-align: left; }
            .ref { grid-template-columns: 1fr; }
            .ref > div { border-right: 0; border-bottom: 1px solid var(--line); }
            .ref > div:last-child { border-bottom: 0; }
            .two { grid-template-columns: 1fr; gap: 22px; }
            .watermark { width: 80%; }
            .grid th, .grid td { padding: 8px 9px; }
        }

        /* ---------- print / PDF (A4, 1 page) ---------- */
        @page { size: A4; margin: 10mm; }
        @media print {
            body { background: #fff; font-size: 13px; }
            .toolbar { display: none !important; }
            .sheet { margin: 0; max-width: none; border: 0; box-shadow: none; padding: 6px 4px 0; zoom: .92; }
            .ref { grid-template-columns: 1.4fr 1fr 1fr; }
            .ref > div { border-right: 1px solid var(--line); border-bottom: 0; }
            .ref > div:last-child { border-right: 0; }
            .two { grid-template-columns: 1fr 1fr; gap: 28px; }
            .watermark { opacity: .16; }
            .section, .statement, .terms tr, tr { break-inside: avoid; }
        }
    </style>
</head>
<body>

@php
    $statusLabel = ['confirmed' => 'Confirmed', 'pending' => 'Pending', 'cancelled' => 'Cancelled'][$status] ?? ucfirst($status);
    $method      = ['bkash' => 'bKash', 'nagad' => 'Nagad'][strtolower((string) $b->payment_method)] ?? ucfirst((string) $b->payment_method);
    $phones      = collect($site['phones'] ?? [])->pluck('number')->filter()->implode(' · ');
    $category    = $b->sport->name ?? null;
    $d           = $b->booking_date;
    $money       = fn ($n) => '৳ ' . number_format($n, $n == floor($n) ? 0 : 2);
    // 💰 Advance system: paid = ekhon porjonto joma, due = baki (venue te dite hobe)
    $paid     = min((float) ($paid ?? $total), (float) $total);
    $due      = max(0, (float) $total - $paid);
    $paidText = $status === 'cancelled' ? '—' : $money($paid) . ($status === 'pending' ? ' (verification pending)' : '');
    $dueText  = $status === 'cancelled' ? '—' : ($due > 0 ? $money($due) . ' (pay at the venue)' : '৳ 0 (No due)');
    $payLabel = match (true) {
        $status === 'cancelled' => 'Cancelled',
        strtolower((string) $b->payment_method) === 'free' => 'Free booking',
        $due > 0 => 'Partially paid',
        $status === 'pending' => 'Awaiting verification',
        default => 'Paid in full',
    };
@endphp

<div class="toolbar">
    <span class="hint">Tip: choose <strong>“Save as PDF”</strong> in the print window to download this voucher.</span>
    <div class="btns">
        <button type="button" class="btn" id="btn-back">← Back</button>
        <button type="button" class="btn" id="btn-download">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 21h16"/></svg>
            Download PDF
        </button>
        <button type="button" class="btn btn-solid" id="btn-print">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
            Print
        </button>
    </div>
</div>

<main class="sheet" id="voucher">
    @if (!empty($site['logo']))
        <div class="watermark" aria-hidden="true"><img src="{{ $site['logo'] }}" alt=""></div>
    @endif

    <header class="head">
        {{-- Site name khali = nam logo tei ache, tai shudhu logo --}}
        <div class="brand{{ $site['name_in_logo'] ? ' logo-only' : '' }}">
            @if (!empty($site['logo']))
                <img src="{{ $site['logo'] }}" alt="{{ $site['name_in_logo'] ? 'Logo' : $site['site_name'] }}">
            @endif
            <div>
                @if (!$site['name_in_logo'])<h1>{{ $site['site_name'] }}</h1>@endif
                @if (!empty($site['address']))<p>{{ $site['address'] }}</p>@endif
            </div>
        </div>
        <div class="doc">
            <div class="title">Booking Voucher</div>
            <div class="sub">Issued: {{ $issued }}</div>
        </div>
    </header>

    <section class="ref">
        <div>
            <div class="lbl">Booking code</div>
            <div class="val code mono">{{ $b->booking_code }}</div>
        </div>
        <div>
            <div class="lbl">Booking date</div>
            <div class="val">{{ $d->format('d M Y') }}</div>
        </div>
        <div>
            <div class="lbl">Status</div>
            <span class="status {{ $status }}">{{ $statusLabel }}</span>
        </div>
    </section>

    <section class="section two">
        <div>
            <h2>Customer</h2>
            <table class="kv">
                <tr><td>Name</td><td>{{ $b->customer_name }}</td></tr>
                <tr><td>Phone</td><td>{{ $b->customer_phone }}</td></tr>
            </table>
        </div>
        <div>
            <h2>Venue</h2>
            <table class="kv">
                @if ($b->ground)
                    <tr><td>Ground</td><td>{{ $b->ground->name }}</td></tr>
                    @if ($b->ground->location)<tr><td>Location</td><td>{{ $b->ground->location }}</td></tr>@endif
                @endif
                @if ($category)<tr><td>Category</td><td>{{ $category }}</td></tr>@endif
                <tr><td>Day</td><td>{{ $d->format('l') }}</td></tr>
            </table>
        </div>
    </section>

    <section class="section">
        <h2>Booking details</h2>
        <table class="grid">
            <thead>
                <tr><th class="n">#</th><th>Time slot</th><th class="r">Amount</th></tr>
            </thead>
            <tbody>
                @foreach ($items as $i => $it)
                    <tr>
                        <td class="n">{{ $i + 1 }}</td>
                        <td>{{ $it['time'] }}</td>
                        <td class="r">{{ $money($it['price']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                @if (($discount ?? 0) > 0)
                <tr class="sub">
                    <td colspan="2" class="r">Discount</td>
                    <td class="r">− {{ $money($discount) }}</td>
                </tr>
                @endif
                <tr>
                    <td colspan="2" class="r">Total amount</td>
                    <td class="r total">{{ $money($total) }}</td>
                </tr>
                <tr class="sub">
                    <td colspan="2" class="r">Amount paid</td>
                    <td class="r">{{ $paidText }}</td>
                </tr>
                <tr class="sub" @if ($due > 0 && $status !== 'cancelled') style="font-weight:800" @endif>
                    <td colspan="2" class="r">Due</td>
                    <td class="r">{{ $dueText }}</td>
                </tr>
            </tfoot>
        </table>
        <div class="summary">
            <span>Time: <b>{{ $range }}</b></span>
            <span>Duration: <b>{{ $duration }}</b></span>
            <span>Slots: <b>{{ count($items) }}</b></span>
        </div>
    </section>

    <section class="section two">
        <div>
            <h2>Payment</h2>
            <table class="kv">
                <tr><td>Method</td><td>{{ $method ?: '—' }}</td></tr>
                <tr><td>Transaction ID</td><td class="mono">{{ $b->transaction_id ?: '—' }}</td></tr>
                <tr><td>Payment status</td><td>{{ $payLabel }}</td></tr>
            </table>
        </div>
        <div>
            <h2>{{ count($codes) > 1 ? 'Booking codes' : 'Reference' }}</h2>
            <table class="kv">
                @if (count($codes) > 1)
                    @foreach ($codes as $c)
                        <tr><td>Slot {{ $loop->iteration }}</td><td class="mono">{{ $c }}</td></tr>
                    @endforeach
                @else
                    <tr><td>Code</td><td class="mono">{{ $b->booking_code }}</td></tr>
                    <tr><td>Slots</td><td>{{ count($items) }}</td></tr>
                @endif
            </table>
        </div>
    </section>

    <div class="statement">
        @if ($status === 'confirmed')
            <strong>Booking confirmed.</strong> {{ $due > 0 ? 'Advance payment has been verified. Remaining due ' . $money($due) . ' is payable at the venue.' : (strtolower((string) $b->payment_method) === 'free' ? 'This is a free booking.' : 'Payment has been verified.') }} Please present this voucher or the booking code at the venue.
        @elseif ($status === 'pending')
            <strong>Pending verification.</strong> This booking will be confirmed once the payment is verified. Please keep this voucher and open the same link later to check the updated status.
        @else
            <strong>Booking cancelled.</strong> This voucher is no longer valid for entry.
        @endif
    </div>

    <section class="terms">
        <h2>Terms</h2>
        <ol>
            <li>Present this voucher or the booking code at the venue.</li>
            <li>Please arrive a few minutes before the slot starts.</li>
            <li>Play time ends at the slot end time shown above.</li>
        </ol>
    </section>

    <footer class="foot">
        <div class="foot-row">
            <div>
                @if (!$site['name_in_logo'])<strong>{{ $site['site_name'] }}</strong>{{ $phones || !empty($site['email']) ? ' · ' : '' }}@endif
                {{ implode(' · ', array_filter([(string) $phones, $site['email'] ?? ''])) }}
            </div>
            <div>This is a computer-generated voucher.</div>
        </div>
        <div class="gen">Generated by <a href="https://www.softniiq.com/" target="_blank" rel="noopener">SoftNiiq</a></div>
    </footer>
</main>

<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var code = @json($b->booking_code);
        var original = document.title;

        function doPrint(asPdf) {
            // Chrome/Edge PDF file name = page title
            if (asPdf) document.title = 'Voucher-' + code;
            window.print();
        }
        window.addEventListener('afterprint', function () { document.title = original; });

        document.getElementById('btn-back').addEventListener('click', function () { window.history.length > 1 ? history.back() : (location.href = '/'); });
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
