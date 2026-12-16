{{-- Tabs across the top of a combined page (e.g. Invoices · Cover invoices ·
     Payments). Only shows when the page's menu item has more than one page. --}}
@php
    $navCur = \App\Support\AdminNav::current($u);
@endphp
@if($navCur && count($navCur['tabs']) > 1)
    @php
        $tabBadges = \App\Support\AdminNav::badges();
        // A badge on the item shows on its FIRST matching tab only.
        $tabBadgeRoute = match ($navCur['badge']) {
            'new_enquiries' => 'enquiries.index',
            'unpaid_invoices' => 'invoices.index',
            'docs' => 'compliance.index',
            default => null,
        };
    @endphp
    <nav class="page-tabs" aria-label="{{ $navCur['label'] }}">
        @foreach($navCur['tabs'] as $t)
            @php $n = ($tabBadgeRoute === $t['route'] && $navCur['badge']) ? (int) ($tabBadges[$navCur['badge']] ?? 0) : 0; @endphp
            <a href="{{ route($t['route']) }}" class="{{ \App\Support\AdminNav::tabIsActive($t) ? 'active' : '' }}">{{ $t['label'] }}@if($n > 0)<span class="nav-badge nav-badge-sm">{{ $n }}</span>@endif</a>
        @endforeach
    </nav>
@endif
