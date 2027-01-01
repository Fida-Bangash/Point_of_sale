@extends('layouts.app')
@section('title', __('Tax Report'))

@push('styles')
@include('partials.report-styles')
@endpush

@section('content')
@php
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
    $groupUrl = fn (string $g) => url()->current() . '?' . http_build_query(array_merge(request()->except('group'), ['group' => $g]));
    $taxOn = $shop->tax_mode !== 'off' && (float) $shop->tax_rate > 0;
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Tax Report') }}</h4>
            <h6>{{ __(':from to :to · tax charged on the bills, less the tax given back on returns', ['from' => $from, 'to' => $to]) }}</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('tax-reports.csv', request()->query()) }}" class="btn btn-outline-secondary">{{ __('Download Excel (CSV)') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    @include('partials.report-tabs')

    <div class="alert {{ $taxOn ? 'alert-info' : 'alert-warning' }} d-flex justify-content-between align-items-center d-print-none">
        <span>
            @if($taxOn)
                {!! __('Tax now: <strong>:tax_name :tax_rate%</strong>, :tax_mode. Old bills keep the tax they were made with.', ['tax_name' => e($shop->tax_name), 'tax_rate' => e(\App\Models\Product::trimNumber($shop->tax_rate)), 'tax_mode' => e($shop->tax_mode === 'inclusive' ? __('already included in the prices') : __('added on top of the bill'))]) !!}
            @else
                {{ __('Tax is switched off, so new bills charge no tax. Bills made while it was on still show here.') }}
            @endif
        </span>
        @can('settings.manage')<a href="{{ route('tax-rates') }}" class="btn btn-sm btn-outline-primary">{{ __('Tax settings') }}</a>@endcan
    </div>

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <input type="hidden" name="group" value="{{ $filters['group'] }}">
            <div class="col-md-3"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
            <div class="col-md-3"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
            <div class="col-md-4 d-flex justify-content-md-end">
                <div class="rp-tabs mb-0">
                    <a href="{{ $groupUrl('day') }}" class="{{ $filters['group'] === 'day' ? 'active' : '' }}">{{ __('By day') }}</a>
                    <a href="{{ $groupUrl('month') }}" class="{{ $filters['group'] === 'month' ? 'active' : '' }}">{{ __('By month') }}</a>
                </div>
            </div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['tax']) }}</h3><p>{{ __('Tax charged · :totals of :totals2 bills', ['totals' => $totals['bills'], 'totals2' => $totals['all_bills']]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="{{ $totals['tax_back'] > 0 ? 'rp-bad' : '' }}">{{ $shop->money($totals['tax_back']) }}</h3><p>{{ __('Tax given back on returns') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">{{ $shop->money($totals['net']) }}</h3><p>{{ __('Net tax to pay') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['taxable']) }}</h3><p>{{ __('Taxable sales (before tax)') }}</p></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ $filters['group'] === 'month' ? __('By month') : __('By day') }}</h5>
                <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr>
                        <th>{{ $filters['group'] === 'month' ? __('Month') : __('Day') }}</th><th class="text-end">{{ __('Taxed bills') }}</th>
                        <th class="text-end">{{ __('Taxable value') }}</th><th class="text-end">{{ __('Tax') }}</th>
                        <th class="text-end">{{ __('Returned') }}</th><th class="text-end">{{ __('Net tax') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse($periods as $p)
                        <tr>
                            <td>{{ $p->label }}</td><td class="text-end">{{ $p->bills }}</td>
                            <td class="text-end">{{ $shop->money($p->taxable) }}</td><td class="text-end">{{ $shop->money($p->tax) }}</td>
                            <td class="text-end">{{ $p->tax_back > 0 ? '- ' . $shop->money($p->tax_back) : '—' }}</td>
                            <td class="text-end fw-semibold">{{ $shop->money($p->net) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">{{ __('No bill in this period charged tax.') }}</td></tr>
                    @endforelse
                    </tbody>
                    @if($periods->isNotEmpty())
                    <tfoot><tr class="fw-bold">
                        <td>{{ __('Total') }}</td><td class="text-end">{{ $totals['bills'] }}</td>
                        <td class="text-end">{{ $shop->money($totals['taxable']) }}</td><td class="text-end">{{ $shop->money($totals['tax']) }}</td>
                        <td class="text-end">{{ $totals['tax_back'] > 0 ? '- ' . $shop->money($totals['tax_back']) : '—' }}</td>
                        <td class="text-end">{{ $shop->money($totals['net']) }}</td>
                    </tr></tfoot>
                    @endif
                </table>
                </div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('By tax rate') }}</h5>
                <table class="table table-sm mb-0">
                    <tbody>
                    @forelse($byRate as $r)
                        <tr>
                            <td>{{ $r->label }}<div class="text-muted small">{{ $r->mode }} · {{ $r->bills }} {{ __('bills') }}</div></td>
                            <td class="text-end">{{ $shop->money($r->tax) }}<div class="text-muted small">{{ __('on :taxable', ['taxable' => $shop->money($r->taxable)]) }}</div></td>
                        </tr>
                    @empty
                        <tr><td class="text-muted">{{ __('No tax charged.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div></div>
            <div class="card"><div class="card-body small text-muted">
                <strong class="text-dark d-block mb-1">{{ __('How it is worked out') }}</strong>
                {{ __('Tax is what each bill charged when it was made. When goods come back, the same share of tax is taken off: refund × (bill tax ÷ bill total). Net tax = tax charged − tax returned.') }}
            </div></div>
        </div>
    </div>
</div></div>
@endsection
