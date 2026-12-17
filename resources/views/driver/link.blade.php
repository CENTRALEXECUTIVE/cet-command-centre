@php $unbranded = $booking?->driverLinkUnbranded() ?? false; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $unbranded ? 'Your job' : 'Your job · Central Executive Transfers' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ config('cet.asset_version') }}">
    @unless($unbranded)@include('partials.pwa')@endunless
</head>
<body class="driver-app">
    <div class="link-topbar">
        @if($unbranded)
            <span class="brand"><span class="dot"></span> Driver job</span>
        @else
            <span class="brand"><span class="dot"></span> CENTRAL <span class="gold">EXECUTIVE</span></span>
            <span class="link-tag">Driver job</span>
        @endif
    </div>

    <main class="container" style="max-width:640px;padding:18px 16px 48px">
        @if(session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        {{-- In-app browsers (esp. WhatsApp on iPhone) block location and can drop
             the session. Nudge the driver into their real browser where it all
             works. Only shows when we detect an in-app browser. --}}
        <div id="open-external" class="card" style="display:none;border-left:4px solid #FBBA2A;background:rgba(251,186,42,.10)">
            <div style="font-weight:800;font-size:15px">📲 Open in your browser</div>
            <p class="hint" style="margin:6px 0 10px">You’re in WhatsApp’s built-in browser. For location sharing and the buttons to work reliably <strong>on iPhone</strong>, tap the <strong>⋯</strong> (or <strong>aA</strong>) menu and choose <strong>Open in Safari / Chrome</strong>.</p>
            <button type="button" id="copy-job-link" class="btn btn-primary" style="padding:8px 16px;font-size:14px">⧉ Copy this link</button>
            <span id="copy-job-done" class="hint" style="color:#6fdd9c;margin-left:8px"></span>
        </div>

        @verbatim
        <script>
            (function () {
                var ua = navigator.userAgent || '';
                var inApp = /WhatsApp|FBAN|FBAV|Instagram|Line\/|Messenger|Snapchat|GSA/i.test(ua);
                if (inApp) {
                    var box = document.getElementById('open-external');
                    if (box) box.style.display = 'block';
                }
                var btn = document.getElementById('copy-job-link');
                if (btn) btn.addEventListener('click', function () {
                    var done = document.getElementById('copy-job-done');
                    var finish = function () { if (done) done.textContent = '✓ Copied — paste it in Safari'; };
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(window.location.href).then(finish).catch(finish);
                    } else { finish(); }
                });
            })();
        </script>
        @endverbatim

        @if($booking === null)
            {{-- Unknown/expired token — branded, not a raw 404. --}}
            <div class="card" style="text-align:center;padding:36px 20px">
                <div style="font-size:40px">🔒</div>
                <h2 style="margin:10px 0 4px">This link isn’t active</h2>
                <p class="hint" style="margin:0">It may have expired or the job is no longer live. Contact Central Executive Transfers on WhatsApp for a fresh link.</p>
            </div>
        @elseif(in_array($booking->status, [\App\Enums\BookingStatus::Cancelled, \App\Enums\BookingStatus::NoShow], true))
            {{-- Cancelled / no-show → the link closes with a clear "cancelled" note
                 so the driver isn't left wondering. No job details. --}}
            <div class="card" style="text-align:center;padding:36px 20px">
                <div style="font-size:40px">🚫</div>
                <h2 style="margin:10px 0 4px">This booking has been cancelled</h2>
                <p class="hint" style="margin:0">This link is now closed.{{ $unbranded ? '' : ' Central Executive Transfers will send a fresh link for your next job.' }}</p>
            </div>
        @elseif($booking->status->isTerminal())
            {{-- Job done → the link closes. Kept tidy (no details), not a raw 404. --}}
            <div class="card" style="text-align:center;padding:36px 20px">
                <div style="font-size:40px">✅</div>
                <h2 style="margin:10px 0 4px">This job is {{ $booking->status->label() }}</h2>
                <p class="hint" style="margin:0">Thanks — this link is now closed.{{ $unbranded ? '' : ' Central Executive Transfers will send a fresh link for your next job.' }}</p>
                <p class="hint" style="margin:12px 0 0"><strong>Payment will be sent on Sundays.</strong></p>
            </div>
        @else
            {{-- Push opt-in for a cover driver on this link — only when the server
                 has VAPID keys. Lets them get the "new job" + set-off nudges on
                 their phone, tied to the driver this job is allocated to. --}}
            @if(app(\App\Services\Push\WebPushService::class)->configured())
                <div id="push-banner" class="card" style="display:none;border-left:4px solid #FBBA2A;background:rgba(251,186,42,.08);margin-bottom:16px">
                    <strong>🔔 Turn on job alerts</strong>
                    <p class="hint" style="margin:4px 0 10px;font-size:13px">Get buzzed the moment you're given a job and when it's time to set off — even with this page closed.</p>
                    <button type="button" id="push-enable" class="btn btn-primary" style="padding:8px 16px;font-size:14px">Enable notifications</button>
                    <span id="push-state" class="hint" style="font-size:13px;margin-left:8px"></span>
                </div>
                <div id="push-cfg"
                     data-key-url="{{ route('driver.link.push-key', $token) }}"
                     data-sub-url="{{ route('driver.link.push-subscribe', $token) }}" hidden></div>
                @if($unbranded)
                    {{-- Unbranded links skip the branded app tags but still need the
                         (brand-free) background worker that delivers alerts. --}}
                    <script>if ('serviceWorker' in navigator) { navigator.serviceWorker.register('/sw.js').catch(function () {}); }</script>
                @endif
                <script src="{{ asset('js/cet-push.js') }}?v=20261217"></script>
            @endif

            @include('driver._job', [
                'linkMode' => true,
                'statusUrl' => route('driver.link.status', $token),
                'locationStoreUrl' => route('driver.link.location', $token),
                'stopUrl' => route('driver.link.reach-stop', $token),
                'ackCashUrl' => route('driver.link.ack-cash', $token),
                'recordCashUrl' => route('driver.link.record-cash', $token),
                'ackChildSeatsUrl' => route('driver.link.child-seats', $token),
                'ackNotesUrl' => route('driver.link.notes-ack', $token),
                'onItUrl' => route('driver.link.on-it', $token),
                'locStateUrl' => route('driver.link.loc-state', $token),
                'unbranded' => $unbranded,
            ])

            <p class="hint" style="text-align:center;margin-top:20px">{{ $unbranded ? 'Private link for this job' : 'Private link for this job · Central Executive Transfers' }}</p>
        @endif
    </main>
</body>
</html>
