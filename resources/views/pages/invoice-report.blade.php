@extends('layouts.app')
@section('title', __('Invoices'))

@push('styles')
@include('partials.report-styles')
@endpush

@section('content')
@php
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
    $statusUrl = fn (?string $s) => url()->current() . '?' . http_build_query(array_filter(array_merge(request()->except(['status', 'page']), ['status' => $s])));
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Invoices') }}</h4>
            <h6>{{ __(':from to :to · every bill with what was paid, put on credit and returned', ['from' => $from, 'to' => $to]) }}</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('invoice-report.csv', request()->query()) }}" class="btn btn-outline-secondary">{{ __('Download Excel (CSV)') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
            <div class="col-md-3"><input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="{{ __('Invoice no. or customer') }}" aria-label="{{ __('Search') }}"></div>
            <div class="col-md-3"><select name="payment_method" class="form-select" aria-label="{{ __('Payment') }}">
                <option value="">{{ __('All payment types') }}</option>
                @foreach($methods as $k => $label)<option value="{{ $k }}" @selected($filters['payment_method'] === $k)>{{ $label }}</option>@endforeach
            </select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['total']) }}</h3><p>{{ __(':totals invoices', ['totals' => $totals['bills']]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">{{ $shop->money($totals['received']) }}</h3><p>{{ __('Received at the counter') }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3 class="{{ $totals['credit'] > 0 ? 'rp-bad' : '' }}">{{ $shop->money($totals['credit']) }}</h3><p>{{ __('Put on credit · :totals bills', ['totals' => $totals['credit_bills']]) }}</p></div></div>
        <div class="col-md-3"><div class="rp-stat"><h3>{{ $shop->money($totals['net']) }}</h3><p>{{ __('Net after :totals returned', ['totals' => $shop->money($totals['returned'])]) }}</p></div></div>
    </div>

    <div class="card"><div class="card-body">
        <div class="rp-tabs d-print-none">
            <a href="{{ $statusUrl(null) }}" class="{{ ! $filters['status'] ? 'active' : '' }}">{{ __('All') }}</a>
            @foreach($statuses as $k => $label)
                <a href="{{ $statusUrl($k) }}" class="{{ $filters['status'] === $k ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr>
                <th>{{ __('Invoice') }}</th><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Payment') }}</th>
                <th class="text-end">{{ __('Total') }}</th><th class="text-end">{{ __('Received') }}</th><th class="text-end">{{ __('On credit') }}</th>
                <th class="text-end">{{ __('Returned') }}</th><th>{{ __('Status') }}</th><th class="d-print-none"></th>
            </tr></thead>
            <tbody>
            @forelse($invoices as $s)
                @php
                    [$label, $badge] = $service->invoiceState($s);
                    $received = round((float) $s->paid - (float) $s->change_amount, 2);
                @endphp
                <tr>
                    <td class="fw-semibold">{{ $s->invoice_no }}</td>
                    <td>{{ $s->sold_at?->translatedFormat('d M Y, h:i A') }}<div class="text-muted small">{{ $s->user?->name }}</div></td>
                    <td>
                        @if($s->customer_id && auth()->user()->can('customers.view'))
                            <a href="{{ url('/customers/' . $s->customer_id) }}">{{ $s->customer?->name ?? $s->customer_name }}</a>
                        @else
                            {{ $s->customer_name ?: __('Walk-in') }}
                        @endif
                    </td>
                    <td>{{ $s->paymentLabel() }}</td>
                    <td class="text-end">{{ $shop->money($s->total) }}</td>
                    <td class="text-end">{{ $shop->money($received) }}</td>
                    <td class="text-end">{{ (float) $s->credit_amount > 0 ? $shop->money($s->credit_amount) : '—' }}</td>
                    <td class="text-end">{{ (float) $s->returned_total > 0 ? '- ' . $shop->money($s->returned_total) : '—' }}</td>
                    <td><span class="badge {{ $badge }}">{{ $label }}</span></td>
                    <td class="text-end d-print-none"><a href="{{ route('sales.receipt', $s->id) }}" class="btn btn-sm btn-outline-primary">{{ __('View') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted py-4">{{ __('No invoices match.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <div class="mt-3 d-print-none">{{ $invoices->links('pagination::bootstrap-5') }}</div>
    </div></div>
</div></div>
@endsection
