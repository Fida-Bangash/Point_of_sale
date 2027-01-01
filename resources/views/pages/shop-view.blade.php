@extends('layouts.app')
@section('title', $client['name'])

@push('styles')
@include('partials.report-styles')
<style>
    .sv-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin-bottom: 18px; padding: 12px 16px; border-radius: 14px; background: linear-gradient(120deg, #0e1628, #24314f); color: #fff; }
    .sv-bar .sv-eye { display: flex; align-items: center; justify-content: center; flex: none; width: 38px; height: 38px; border-radius: 50%; background: linear-gradient(135deg, var(--pp-gold-bg, #8a6420), var(--pp-gold-bg-2, #6f5019)); }
    .sv-bar .sv-eye svg { width: 18px; height: 18px; }
    .sv-bar strong { display: block; color: #fff; font-size: 15px; }
    .sv-bar small { color: #c3cbdb; }
    .sv-bar .sv-text { flex: 1 1 260px; }
    .sv-tabs a { display: inline-flex; align-items: center; gap: 6px; }
    .sv-tabs a svg { width: 14px; height: 14px; }
    .sv-sub { display: block; color: #6b7280; font-size: 12px; }
    .sv-fill { height: calc(100% - 24px); margin-bottom: 24px; }
    .sv-fill > .card-body { display: flex; flex-direction: column; }
    .sv-small td { padding: 9px 0 !important; white-space: normal !important; overflow-wrap: anywhere; }
    .sv-small td:last-child { padding-left: 12px !important; overflow-wrap: normal; }
    .sv-chart { display: flex; flex: 1; align-items: flex-end; gap: 6px; min-height: 190px; }
    .sv-chart > div { display: flex; flex: 1; flex-direction: column; justify-content: flex-end; align-items: center; height: 100%; min-width: 0; }
    .sv-chart i { display: block; width: 100%; max-width: 34px; min-height: 2px; border-radius: 6px 6px 0 0; background: var(--pp-gold-bg, #8a6420); }
    .sv-chart span { margin-top: 6px; color: #6b7280; font-size: 11px; white-space: nowrap; }
    .sv-link { font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
    .sv-wrap { min-width: 150px; white-space: normal !important; overflow-wrap: anywhere; }
    .sv-void td { opacity: .6; }
    .sv-facts { display: grid; grid-template-columns: auto 1fr; gap: 8px 18px; margin: 0; }
    .sv-facts dt { color: #6b7280; font-weight: 500; }
    .sv-facts dd { margin: 0; overflow-wrap: anywhere; }
</style>
@endpush

@section('content')
@php
    $money = fn ($amount) => $currency->money($amount);
    $when = fn (?string $time, string $format = 'd M Y, h:i A') => $time ? \Illuminate\Support\Carbon::parse($time)->translatedFormat($format) : '-';
    $ago = fn (?string $time) => $time ? \Illuminate\Support\Carbon::parse($time)->diffForHumans() : __('Never');
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    // Not Sale::methodName(): that one knows the accounts of this PC, not those of the shop
    $method = fn (?string $m) => __((\App\Models\Sale::PAYMENT_METHODS + [\App\Models\Sale::CREDIT_METHOD => 'Credit'])[$m] ?? ucfirst((string) $m));
    $current = $section === 'sale' ? 'sales' : $section;
@endphp
<div class="page-wrapper"><div class="content">
    <div class="sv-bar">
        <span class="sv-eye"><i data-feather="eye"></i></span>
        <div class="sv-text">
            <strong>{{ __('You are looking at :shop', ['shop' => $client['name']]) }} ({{ $client['code'] }})@unless($client['is_active']) <span class="badge bg-danger">{{ __('Disabled') }}</span>@endunless</strong>
            <small>{{ __('View only, nothing can be changed here. The shop sees this visit in its activity log.') }}</small><br>
            <small>{{ __('Last data received') }}: {{ $ago($client['last_sync_at']) }}</small>
        </div>
        <a href="{{ route('shops') }}" class="btn btn-light btn-sm">{{ __('Leave this shop') }}</a>
    </div>

    <div class="rp-tabs sv-tabs" role="navigation" aria-label="{{ __('Sections') }}">
        @foreach(\App\Http\Controllers\ShopViewController::SECTIONS as $key => [$name, $icon])
        <a href="{{ route('shops.view', [$client['id'], $key]) }}" class="{{ $current === $key ? 'active' : '' }}" @if($current === $key) aria-current="page" @endif><i data-feather="{{ $icon }}"></i>{{ __($name) }}</a>
        @endforeach
    </div>

    @if($rows)
    <div class="card"><div class="card-body">
        <form class="row g-2">
            @if($dated)
            <div class="col-md-3"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
            <div class="col-md-3"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
            @endif
            @if($section === 'stock')
            <div class="col-md-3"><select name="status" class="form-select" aria-label="{{ __('Status') }}">
                <option value="">{{ __('All products') }}</option>
                <option value="low" @selected(($filters['status'] ?? '') === 'low')>{{ __('Low stock') }}</option>
                <option value="out" @selected(($filters['status'] ?? '') === 'out')>{{ __('Out of stock') }}</option>
            </select></div>
            @endif
            @if($section !== 'days')
            <div class="col-md-4"><input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('Search') }}" aria-label="{{ __('Search') }}"></div>
            @endif
            <div class="col-md-2"><button class="btn btn-primary w-100">{{ __('Show') }}</button></div>
        </form>
        @if($dated) @include('partials.report-quick-dates') @endif
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>
    @endif

    @include('partials.shop-view.'.$section)
</div></div>
@endsection
