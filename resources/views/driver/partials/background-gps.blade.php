{{-- Background location via the free Traccar Client app (4 Dec 2026). The web
     page stops sending GPS when the screen locks or Google Maps is open; the app
     keeps going. One-time setup; the device id below is this driver's own key. --}}
@php $traccarId = \App\Http\Controllers\Webhooks\TraccarController::deviceIdFor($gpsDriver); $traccarUrl = route('webhooks.traccar'); @endphp
<details class="card" style="border-left:4px solid #1f7a44;margin-bottom:16px">
    <summary style="cursor:pointer;font-weight:800">📍 Keep your location on with the screen off (set up once)</summary>
    <p class="hint" style="margin:8px 0">So the customer can see you coming even when your phone is locked or you're in Google Maps or Waze. It takes 2 minutes, once.</p>
    <ol style="margin:0 0 8px 18px;padding:0;line-height:1.6">
        <li>Install the free app <strong>Traccar Client</strong>:
            <a href="https://apps.apple.com/app/traccar-client/id843156974" target="_blank" rel="noopener">iPhone</a> ·
            <a href="https://play.google.com/store/apps/details?id=org.traccar.client" target="_blank" rel="noopener">Android</a></li>
        <li>Open it and fill in these two boxes (tap Copy, then paste):
            <div style="margin:6px 0"><span class="hint">Device identifier</span><br>
                <code id="gps-id" style="font-size:15px;user-select:all">{{ $traccarId }}</code>
                <button type="button" class="btn btn-light" style="padding:4px 10px;font-size:13px" onclick="cetCopy('gps-id', this)">Copy</button></div>
            <div style="margin:6px 0"><span class="hint">Server URL</span><br>
                <code id="gps-url" style="font-size:13px;user-select:all;word-break:break-all">{{ $traccarUrl }}</code>
                <button type="button" class="btn btn-light" style="padding:4px 10px;font-size:13px" onclick="cetCopy('gps-url', this)">Copy</button></div>
        </li>
        <li>Set <strong>Location accuracy: High</strong> and <strong>Frequency: 30</strong> seconds.</li>
        <li>Switch the service <strong>on</strong> and tap <strong>Allow</strong> → <strong>Always allow</strong> for location.</li>
    </ol>
    <p class="hint" style="margin:0">We only keep your location while you're on a job, from <strong>Set off</strong> to <strong>Complete</strong>. Everything else the app sends is thrown away. You can switch it off any time.</p>
</details>
<script>
    function cetCopy(id, btn) {
        var t = document.getElementById(id).textContent.trim();
        (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { btn.textContent = 'Copied ✓'; })
            .catch(function () { var r = document.createRange(); r.selectNodeContents(document.getElementById(id)); var s = getSelection(); s.removeAllRanges(); s.addRange(r); btn.textContent = 'Selected: copy it'; });
    }
</script>
