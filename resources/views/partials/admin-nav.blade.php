{{-- Office menu — built from App\Support\AdminNav (one place). Pinned pages on
     top, then sections in order of daily use. Only one section is open at a time;
     the section you're in opens itself. --}}
@php
    $navSections = \App\Support\AdminNav::forUser($u);
    $navItems = \App\Support\AdminNav::itemsFor($u);
    $navPrefs = \App\Support\AdminNav::prefs($u);
    $navBadges = \App\Support\AdminNav::badges();
    $navLink = function (array $it) use ($navBadges) {
        $active = \App\Support\AdminNav::itemIsActive($it);
        $n = $it['badge'] ? (int) ($navBadges[$it['badge']] ?? 0) : 0;
        $badge = $n > 0
            ? '<span class="nav-badge" title="'.e(\App\Support\AdminNav::badgeTitle($it['badge'], $n)).'">'.($n > 99 ? '99+' : $n).'</span>'
            : '';
        return '<a href="'.e($it['url']).'" data-nav-key="'.e($it['key']).'" class="'.($active ? 'active' : '').'"'
            .($it['external'] ? ' target="_blank" rel="noopener"' : '').'>'
            .'<span class="nav-ico">'.e($it['icon']).'</span><span class="nav-lbl">'.e($it['label']).'</span>'.$badge.'</a>';
    };
@endphp

@if($navPrefs['pins'])
    <div class="nav-group nav-pins">
        <div class="nav-head">⭐ Pinned</div>
        @foreach($navPrefs['pins'] as $k)
            @isset($navItems[$k]){!! $navLink($navItems[$k]) !!}@endisset
        @endforeach
    </div>
@endif

@foreach($navSections as $s)
    @if(! $s['fold'])
        <div class="nav-group">
            @foreach($s['items'] as $it){!! $navLink($it) !!}@endforeach
        </div>
    @else
        @php
            $secActive = collect($s['items'])->contains(fn ($it) => \App\Support\AdminNav::itemIsActive($it));
            $secCount = collect($s['items'])->sum(fn ($it) => $it['badge'] ? (int) ($navBadges[$it['badge']] ?? 0) : 0);
        @endphp
        <details class="nav-fold" data-nav-section="{{ $s['key'] }}" @if($secActive) open data-nav-here @endif>
            <summary>{{ $s['label'] }}@if($secCount > 0)<span class="nav-badge nav-badge-sm">{{ $secCount > 99 ? '99+' : $secCount }}</span>@endif</summary>
            @foreach($s['items'] as $it){!! $navLink($it) !!}@endforeach
        </details>
    @endif
@endforeach

<a href="{{ route('menu.customise') }}" class="nav-customise {{ request()->routeIs('menu.customise') ? 'active' : '' }}">✏️ Customise menu</a>

<script>
    // One section open at a time, and remember which one you had open.
    (function () {
        var folds = document.querySelectorAll('.side-nav details[data-nav-section]');
        var here = document.querySelector('.side-nav details[data-nav-here]');
        if (!here) {
            try {
                var last = localStorage.getItem('cet-nav-open');
                var el = last && document.querySelector('.side-nav details[data-nav-section="' + last + '"]');
                if (el) el.open = true;
            } catch (e) {}
        }
        folds.forEach(function (d) {
            d.addEventListener('toggle', function () {
                if (!d.open) return;
                folds.forEach(function (o) { if (o !== d) o.open = false; });
                try { localStorage.setItem('cet-nav-open', d.dataset.navSection); } catch (e) {}
            });
        });
    })();
</script>
