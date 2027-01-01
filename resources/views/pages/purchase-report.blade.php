@extends('layouts.app')
@section('title', __('Purchase Report'))

@push('styles')
<style>
    .pr-stat { padding: 16px 20px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
    .pr-stat h3 { margin: 0; font-size: 20px; font-weight: 700; }
    .pr-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
    @media print { .d-print-none { display: none !important; } }
</style>
@endpush

@section('content')
@php
    $qty  = fn ($v) => \App\Models\Product::trimNumber($v);
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Purchase Report') }}</h4>
            <h6>{{ __(':from to :to', ['from' => $from, 'to' => $to]) }}@if($filters['supplier_id']), {{ $suppliers->firstWhere('id', $filters['supplier_id'])?->name }}@endif</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('supplier-report', ['from' => $filters['from'], 'to' => $filters['to']]) }}" class="btn btn-outline-secondary">{{ __('Supplier Report') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
        </div>
    </div>

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-3"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"></div>
            <div class="col-md-3"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"></div>
            <div class="col-md-4"><select name="supplier_id" class="form-select">
                <option value="">{{ __('All suppliers') }}</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected($filters['supplier_id'] === $s->id)>{{ $s->name }}</option>@endforeach
            </select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="pr-stat"><h3>{{ $shop->money($totals['total']) }}</h3><p>{{ __('Bought (:totals purchases)', ['totals' => $totals['count']]) }}</p></div></div>
        <div class="col-md-3"><div class="pr-stat"><h3>{{ $shop->money($totals['returned']) }}</h3><p>{{ __('Goods returned') }}</p></div></div>
        <div class="col-md-3"><div class="pr-stat"><h3>{{ $shop->money($totals['net']) }}</h3><p>{{ __('Net purchases') }}</p></div></div>
        <div class="col-md-3"><div class="pr-stat"><h3>{{ $shop->money($totals['on_credit']) }}</h3><p>{{ __('Bought on credit') }}</p></div></div>
    </div>

    <div class="card"><div class="card-body">
        <table class="table table-sm mb-0">
            <tbody>
                <tr><td>{{ __('Bill amount before discount') }}</td><td class="text-end">{{ $shop->money($totals['subtotal']) }}</td></tr>
                <tr><td>{{ __('Discount received') }}</td><td class="text-end">- {{ $shop->money($totals['discount']) }}</td></tr>
                <tr><th>{{ __('Purchases') }}</th><th class="text-end">{{ $shop->money($totals['total']) }}</th></tr>
                <tr><td>{{ __('Paid at the time of purchase') }}</td><td class="text-end">{{ $shop->money($totals['paid']) }}</td></tr>
                <tr><td>{{ __('Goods returned to suppliers') }}</td><td class="text-end">- {{ $shop->money($totals['returned']) }}</td></tr>
                <tr><td>{{ __('Money received back for returns') }}</td><td class="text-end">{{ $shop->money($totals['refunds']) }}</td></tr>
                <tr><th>{{ __('Net purchases') }}</th><th class="text-end">{{ $shop->money($totals['net']) }}</th></tr>
            </tbody>
        </table>
    </div></div>

    @if($bySupplier->isNotEmpty())
    <div class="card"><div class="card-body">
        <h5 class="mb-3">{{ __('By supplier') }}</h5>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>{{ __('Supplier') }}</th><th class="text-end">{{ __('Purchases') }}</th><th class="text-end">{{ __('Bought') }}</th><th class="text-end">{{ __('Paid then') }}</th><th class="text-end">{{ __('Returned') }}</th><th class="text-end">{{ __('Net') }}</th><th class="text-end">{{ __('Share (percent)') }}</th></tr></thead>
            <tbody>
            @foreach ($bySupplier as $r)
                <tr>
                    <td><a href="{{ route('purchase-report', ['from' => $filters['from'], 'to' => $filters['to'], 'supplier_id' => $r->supplier_id]) }}">{{ $r->name }}</a></td>
                    <td class="text-end">{{ $r->count }}</td>
                    <td class="text-end">{{ $shop->money($r->total) }}</td>
                    <td class="text-end">{{ $shop->money($r->paid) }}</td>
                    <td class="text-end">{{ $shop->money($r->returned) }}</td>
                    <td class="text-end">{{ $shop->money($r->net) }}</td>
                    <td class="text-end">{{ $totals['net'] > 0 ? number_format($r->net / $totals['net'] * 100, 1) : '0.0' }}%</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div></div>
    @endif

    <div class="card"><div class="card-body">
        <h5 class="mb-3">{{ __('By product') }}</h5>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>{{ __('Product') }}</th><th class="text-end">{{ __('Qty bought') }}</th><th class="text-end">{{ __('Average rate') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Qty returned') }}</th><th class="text-end">{{ __('Returned') }}</th></tr></thead>
            <tbody>
            @forelse ($byProduct as $r)
                <tr>
                    <td>{{ $r->name }}</td>
                    <td class="text-end">{{ $qty($r->qty) }}</td>
                    <td class="text-end">{{ $shop->money($r->avg_rate) }}</td>
                    <td class="text-end">{{ $shop->money($r->total) }}</td>
                    <td class="text-end">{{ $r->returned_qty > 0 ? $qty($r->returned_qty) : '-' }}</td>
                    <td class="text-end">{{ $r->returned > 0 ? $shop->money($r->returned) : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted">{{ __('No purchases in these dates.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <small class="text-muted">{{ __('Average rate is before the bill discount. Returns are counted on the day the goods went back.') }}</small>
    </div></div>

    @if($byReason->isNotEmpty())
    <div class="card"><div class="card-body">
        <h5 class="mb-3">{{ __('Returns by reason') }}</h5>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>{{ __('Reason') }}</th><th class="text-end">{{ __('Returns') }}</th><th class="text-end">{{ __('Value sent back') }}</th><th class="text-end">{{ __('Money back') }}</th><th class="text-end">{{ __('Share (percent)') }}</th></tr></thead>
            <tbody>
            @foreach ($byReason as $r)
                <tr>
                    <td><a href="{{ route('purchase-returns', ['from' => $filters['from'], 'to' => $filters['to'], 'supplier_id' => $filters['supplier_id'], 'reason' => $r->reason]) }}">{{ $r->label }}</a></td>
                    <td class="text-end">{{ $r->count }}</td>
                    <td class="text-end">{{ $shop->money($r->total) }}</td>
                    <td class="text-end">{{ $r->refund > 0 ? $shop->money($r->refund) : '-' }}</td>
                    <td class="text-end">{{ $totals['returned'] > 0 ? number_format($r->total / $totals['returned'] * 100, 1) : '0.0' }}%</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div></div>
    @endif
</div></div>
@endsection
