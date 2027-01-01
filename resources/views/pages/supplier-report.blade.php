@extends('layouts.app')
@section('title', __('Supplier Report'))

@push('styles')
<style>
    .sr-stat { padding: 16px 20px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
    .sr-stat h3 { margin: 0; font-size: 20px; font-weight: 700; }
    .sr-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
    .sr-owe { color: #b42318; font-weight: 600; }
    .sr-adv { color: #0d7a55; font-weight: 600; }
    @media print { .d-print-none { display: none !important; } }
</style>
@endpush

@section('content')
@php
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Supplier Report') }}</h4>
            <h6>{{ __('What you owe every supplier today, and what moved from :from to :to', ['from' => $from, 'to' => $to]) }}</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('supplier-report.csv', ['from' => $filters['from'], 'to' => $filters['to']]) }}" class="btn btn-outline-secondary">{{ __('Export CSV') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-4"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"></div>
            <div class="col-md-4"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"></div>
            <div class="col-md-4 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="sr-stat"><h3 class="sr-owe">{{ $shop->money($owed) }}</h3><p>{{ __('You owe suppliers (today)') }}</p></div></div>
        <div class="col-md-4"><div class="sr-stat"><h3 class="sr-adv">{{ $shop->money($advance) }}</h3><p>{{ __('Advance paid to suppliers') }}</p></div></div>
        <div class="col-md-4"><div class="sr-stat"><h3>{{ $rows->filter(fn ($r) => $r->balance > 0)->count() }} / {{ $rows->count() }}</h3><p>{{ __('Suppliers you owe') }}</p></div></div>
    </div>

    <div class="card"><div class="card-body">
        <div class="table-responsive"><table class="table">
            <thead><tr>
                <th>{{ __('Supplier') }}</th><th class="text-end">{{ __('Purchases') }}</th><th class="text-end">{{ __('Payments') }}</th><th class="text-end">{{ __('Returns') }}</th>
                <th class="text-end">{{ __('Refunds') }}</th><th class="text-end">{{ __('Balance today') }}</th><th>{{ __('Last purchase') }}</th><th>{{ __('Last payment') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>
                        <a href="{{ route('suppliers.ledger', $r->supplier) }}">{{ $r->supplier->name }}</a>
                        @unless($r->supplier->is_active)<span class="badge badge-linedanger ms-1">{{ __('Inactive') }}</span>@endunless
                        @if($r->supplier->phone)<small class="d-block text-muted">{{ $r->supplier->phone }}</small>@endif
                    </td>
                    <td class="text-end">{{ $shop->money($r->purchases) }}</td>
                    <td class="text-end">{{ $shop->money($r->payments) }}</td>
                    <td class="text-end">{{ $shop->money($r->returns) }}</td>
                    <td class="text-end">{{ $shop->money($r->refunds) }}</td>
                    <td class="text-end {{ $r->balance > 0 ? 'sr-owe' : ($r->balance < 0 ? 'sr-adv' : '') }}">
                        {{ $shop->money(abs($r->balance)) }}{{ $r->balance < 0 ? ' ' . __('advance') : '' }}
                    </td>
                    <td>{{ $r->last_bought?->translatedFormat('d M Y') ?? '-' }}</td>
                    <td>{{ $r->last_paid?->translatedFormat('d M Y') ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted">{{ __('No suppliers yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <small class="text-muted">{{ __('Purchases, payments, returns and refunds are for the dates chosen. "Balance today" is the whole account, whatever the dates.') }}</small>
    </div></div>
</div></div>
@endsection
