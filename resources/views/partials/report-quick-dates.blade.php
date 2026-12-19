{{-- One-click periods; other filters in the query string are kept. --}}
@php
    $q = fn (string $from, string $to) => url()->current() . '?' . http_build_query(array_merge(request()->except(['from', 'to', 'page']), ['from' => $from, 'to' => $to]));
    $today = now();
@endphp
<div class="rp-quick mt-2">
    <span class="text-muted small me-1">Quick:</span>
    <a href="{{ $q($today->toDateString(), $today->toDateString()) }}">Today</a>
    <a href="{{ $q($today->copy()->subDay()->toDateString(), $today->copy()->subDay()->toDateString()) }}">Yesterday</a>
    <a href="{{ $q($today->copy()->startOfWeek()->toDateString(), $today->toDateString()) }}">This week</a>
    <a href="{{ $q($today->copy()->startOfMonth()->toDateString(), $today->toDateString()) }}">This month</a>
    <a href="{{ $q($today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()) }}">Last month</a>
    <a href="{{ $q($today->copy()->startOfYear()->toDateString(), $today->toDateString()) }}">This year</a>
</div>
