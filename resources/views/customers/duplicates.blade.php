@extends('layouts.app')
@section('title', 'Possible duplicates')

@section('content')
    <h1 class="page-title">Possible duplicate customers</h1>
    <p class="page-sub">The same person on more than one record: same email, or same phone and surname. Merging moves all their bookings, account credit and login onto one record. Nothing is sent to the customer.</p>
    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif

    @forelse($groups as $g)
        @php $keep = $g->first(); @endphp
        <div class="card" style="margin-bottom:12px">
            <form method="POST" action="{{ route('customers.duplicates.merge') }}" onsubmit="return confirm('Merge these records into one?')">
                @csrf
                <div style="overflow-x:auto">
                    <table style="width:100%">
                        <tr style="text-align:left"><th>Keep</th><th>Merge</th><th>Name</th><th>Email</th><th>Phone</th><th>Bookings</th><th>Since</th></tr>
                        @foreach($g as $c)
                            <tr>
                                <td><input type="radio" name="keep" value="{{ $c->id }}" @checked($c->id === $keep->id) aria-label="Keep {{ $c->name }}"></td>
                                <td><input type="checkbox" name="others[]" value="{{ $c->id }}" @checked($c->id !== $keep->id) aria-label="Merge {{ $c->name }}"></td>
                                <td><a href="{{ route('customers.show', $c->id) }}">{{ $c->name }}</a> <span class="muted">#{{ $c->id }}</span>@if(filled($c->getRawOriginal('password'))) <span class="badge">login</span>@endif</td>
                                <td>{{ $c->email ?: '—' }}</td>
                                <td>{{ $c->phone ?: '—' }}</td>
                                <td>{{ $c->bookings_count }}</td>
                                <td>{{ $c->created_at?->timezone(config('app.timezone'))->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
                <button class="btn btn-primary" style="margin-top:8px;padding:8px 16px">Merge into the kept record</button>
            </form>
        </div>
    @empty
        <div class="card"><p class="muted mb-0">No duplicates found.</p></div>
    @endforelse
@endsection
