@extends('layouts.app')
@section('title', 'Customise menu')

@section('content')
    <h1 class="page-title">Customise menu</h1>
    <p class="page-sub">Only changes what <strong>you</strong> see. Pin your most-used pages to the top of the menu, and choose the four shortcuts on your phone's bottom bar.</p>

    <form method="POST" action="{{ route('menu.update') }}">
        @csrf
        <div class="card" style="margin-bottom:16px">
            <h2 style="margin:0 0 4px;font-size:17px">⭐ Pinned pages</h2>
            <p class="muted" style="margin:0 0 12px;font-size:13px">Tick up to {{ $maxPins }}. They sit at the very top of the menu.</p>
            <div class="menu-pick">
                @foreach($sections as $s)
                    <div class="menu-pick-sec">
                        <div class="menu-pick-head">{{ $s['label'] }}</div>
                        @foreach($s['items'] as $it)
                            <label class="menu-pick-row">
                                <input type="checkbox" name="pins[]" value="{{ $it['key'] }}" data-pin
                                       @checked(in_array($it['key'], $prefs['pins'], true))>
                                <span>{{ $it['icon'] }} {{ $it['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card" style="margin-bottom:16px">
            <h2 style="margin:0 0 4px;font-size:17px">📱 Phone bottom bar</h2>
            <p class="muted" style="margin:0 0 12px;font-size:13px">The four buttons along the bottom of your phone screen. "More" always opens the full menu.</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">
                @for($i = 0; $i < 4; $i++)
                    <label style="display:block">
                        <span class="muted" style="font-size:12px">Button {{ $i + 1 }}</span>
                        <select name="bar[]" style="width:100%">
                            @foreach($sections as $s)
                                <optgroup label="{{ $s['label'] }}">
                                    @foreach($s['items'] as $it)
                                        <option value="{{ $it['key'] }}" @selected(($prefs['bar'][$i] ?? null) === $it['key'])>{{ $it['icon'] }} {{ $it['short'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </label>
                @endfor
            </div>
        </div>

        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <button type="submit" class="btn btn-primary">Save menu</button>
        </div>
    </form>
    <form method="POST" action="{{ route('menu.reset') }}" style="margin-top:10px">
        @csrf
        <button type="submit" class="btn btn-ghost">Reset to normal</button>
    </form>

    <style>
        .menu-pick { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:14px; }
        .menu-pick-head { font-size:11px; text-transform:uppercase; letter-spacing:.06em; font-weight:700; opacity:.6; margin-bottom:4px; }
        .menu-pick-row { display:flex; align-items:center; gap:9px; padding:6px 0; font-size:14px; cursor:pointer; }
        .menu-pick-row input { width:18px; height:18px; flex:none; }
    </style>
    <script>
        // Stop at the pin limit so a save never bounces.
        (function () {
            var max = {{ $maxPins }}, boxes = document.querySelectorAll('[data-pin]');
            function sync() {
                var n = 0; boxes.forEach(function (b) { if (b.checked) n++; });
                boxes.forEach(function (b) { b.disabled = !b.checked && n >= max; });
            }
            boxes.forEach(function (b) { b.addEventListener('change', sync); });
            sync();
        })();
    </script>
@endsection
