@extends('layouts.app')
@section('title', 'Pricing zones')

@section('content')
    <div class="list-head" style="align-items:center">
        <div class="form-hero" style="flex:1;margin-bottom:0">
            <div class="form-hero-glow"></div>
            <div class="fh-eyebrow">Fleet &amp; admin · pricing</div>
            <div class="fh-title">Pricing zones</div>
            <div class="fh-sub">Pickup areas and the postcodes they cover. Carve out dearer “deep” areas here, then set their fares on <a href="{{ route('pricing.index') }}">Fixed prices</a>.</div>
        </div>
    </div>

    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="card" style="border-left:4px solid #b32020;background:rgba(179,32,32,.08)"><ul style="margin:0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    {{-- The rules that live in the pricing code, not in this list (directors, 10 Dec 2026:
         "everything I need in there" so Maj can check it all in one place). Read-only. --}}
    <details class="card" style="margin-bottom:14px">
        <summary style="cursor:pointer;font-weight:700">📋 Special pricing rules (set in the pricing code, not editable here)</summary>
        <ul style="margin:10px 0 0;padding-left:18px;line-height:1.6">
            <li><strong>S36 Penistone / Stocksbridge / Deepcar</strong>: Sheffield fares, <strong>+£30 to Heathrow</strong> only (Executive £320).</li>
            <li><strong>S25 / S26 Dinnington, Anston, Kiveton, Aston</strong>: Sheffield fares, Manchester Airport only: Executive £125 (+£20), Estate +£20, Minibus £165, XL £180, V-Class £190 (+£25).</li>
            <li><strong>Deep Doncaster DN6–DN9, DN12</strong> (Hatfield, Thorne, Askern, Conisbrough): every Doncaster fare <strong>+£10</strong>.</li>
            <li><strong>Deep Rotherham S62–S66, Deep Barnsley S71, S72, S75, and S20</strong>: their base town's fares, except Liverpool Airport Executive £175 (Sheffield / Rotherham / Barnsley £170).</li>
            <li><strong>Chesterfield</strong> uses Sheffield's fares. <strong>Doncaster</strong> is DN1–DN12 only (Grimsby, Scunthorpe, Goole are out of area).</li>
            <li><strong>All of London</strong> (E, EC, N, NW, SE, SW, W, WC, BR, CR, EN, HA, IG, SM, UB; TW/KT/DA/RM when the address says London): Central London fare, e.g. Executive £320, V-Class £470 from Sheffield.</li>
            <li><strong>Worksop, Mansfield, Matlock / Bakewell</strong>: no fixed fares, priced by the mile.</li>
            <li><strong>Anywhere not in a zone</strong>: priced by the mile, plus drag only when both ends are far from home; 40+ miles of drag = a quote request, the office prices it.</li>
            <li><strong>Airport collections</strong>: +£10 meet &amp; greet. <strong>Holiday dates</strong> (Christmas, New Year, Halloween) carry a surcharge, see Settings → Time pricing.</li>
        </ul>
        <p class="hint" style="margin:10px 0 0">To change one of these, ask Claude. Zones and fares in the lists on this page and on <a href="{{ route('pricing.index') }}">Fixed prices</a> you can edit yourself; they take effect straight away.</p>
    </details>

    {{-- Add a zone --}}
    <div class="card">
        <h2 style="margin:0 0 10px">Add a zone</h2>
        <form method="POST" action="{{ route('zones.store') }}">
            @csrf
            <div class="grid grid-2" style="gap:12px">
                <div class="field"><label>Zone name</label><input name="name" value="{{ old('name') }}" placeholder="e.g. Barnsley Deep" required></div>
                <div class="field"><label>Postcodes (outcodes)</label><input name="postcode_prefixes" value="{{ old('postcode_prefixes') }}" placeholder="e.g. S71, S72" style="text-transform:uppercase"></div>
            </div>
            <p class="hint" style="margin:2px 0 10px">Comma- or space-separated outcodes (the first part of a postcode). A pickup matching a more specific zone uses that zone's fares.</p>
            <button class="btn btn-primary" style="padding:9px 18px">Add zone</button>
        </form>
    </div>

    {{-- Existing zones --}}
    @foreach($zones as $zone)
        <div class="card" style="{{ $zone->is_active ? '' : 'opacity:.6' }}">
            <form method="POST" action="{{ route('zones.update', $zone) }}">
                @csrf @method('PUT')
                <div class="grid grid-2" style="gap:12px">
                    <div class="field"><label>Zone name</label><input name="name" value="{{ old('name', $zone->name) }}" required></div>
                    <div class="field"><label>Postcodes (outcodes)</label>
                        <input name="postcode_prefixes" value="{{ old('postcode_prefixes', implode(', ', $zone->postcode_prefixes ?? [])) }}" style="text-transform:uppercase" placeholder="none — picked on the booking form">
                    </div>
                </div>
                <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:4px">
                    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_active" value="1" style="width:auto" {{ $zone->is_active ? 'checked' : '' }}> Active</label>
                    <span class="muted" style="font-size:12px">{{ count($zone->postcode_prefixes ?? []) }} postcode(s)</span>
                    <button class="btn btn-primary" style="padding:8px 16px;font-size:14px;margin-left:auto">Save</button>
                </div>
            </form>
        </div>
    @endforeach
@endsection
