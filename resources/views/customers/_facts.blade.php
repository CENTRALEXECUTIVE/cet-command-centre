{{-- Office-only customer facts (admin pages; never shown to customers). --}}
@php $facts = $customer->adminFacts(); @endphp
<div class="cet-facts" style="display:flex;flex-wrap:wrap;gap:6px;margin:{{ $margin ?? '0 0 16px' }}">
    @foreach($facts as [$label, $value, $tone])
        @php
            $style = match ($tone) {
                'good' => 'background:rgba(31,140,74,.12);color:#1f8c4a;border-color:rgba(31,140,74,.35)',
                'warn' => 'background:rgba(214,140,0,.12);color:#a86b00;border-color:rgba(214,140,0,.4)',
                default => 'background:rgba(127,127,127,.08);color:inherit;border-color:rgba(127,127,127,.25)',
            };
        @endphp
        <span style="display:inline-flex;gap:5px;align-items:baseline;padding:4px 10px;border:1px solid;border-radius:999px;font-size:12px;{{ $style }}">
            <span style="opacity:.75">{{ $label }}:</span><strong>{{ $value }}</strong>
        </span>
    @endforeach
</div>
@php $twins = $customer->lookalikes(); @endphp
@if($twins->isNotEmpty())
    @php $twinTrips = \App\Models\Booking::whereIn('customer_id', $twins->pluck('id'))->where('is_return_leg', false)->whereNotIn('status', ['cancelled', 'no_show'])->count(); @endphp
    <div style="margin:6px 0 0;padding:8px 10px;border:1px solid rgba(214,140,0,.45);background:rgba(214,140,0,.10);border-radius:10px;font-size:13px">
        ⚠ <strong>Same person on {{ $twins->count() + 1 }} records</strong>@if($twinTrips) with {{ $twinTrips }} more trip{{ $twinTrips === 1 ? '' : 's' }}@endif:
        @foreach($twins as $t)<a href="{{ route('customers.show', $t->id) }}">{{ $t->name }} #{{ $t->id }}</a>@if(! $loop->last), @endif @endforeach
        · <a href="{{ route('customers.duplicates') }}">Merge them</a>
    </div>
@endif

