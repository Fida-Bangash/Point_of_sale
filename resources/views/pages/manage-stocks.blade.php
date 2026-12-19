@extends('layouts.app')
@section('title', 'Manage Stock')

@push('styles')
@include('partials.report-styles')
<style>
    .ms-in { color: #0d7a55; font-weight: 700; }
    .ms-out { color: #b42318; font-weight: 700; }
    .ms-type { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 600; background: #eef1f6; color: #24314f; }
    .ms-type.t-sale { background: #fdecea; color: #b42318; }
    .ms-type.t-purchase, .ms-type.t-opening { background: #e7f6ef; color: #0d7a55; }
    .ms-type.t-return { background: #e8f0fb; color: #1d5fa8; }
    .ms-type.t-purchase_return { background: #fff4e5; color: #a15c07; }
</style>
@endpush

@section('content')
@php
    $qty  = fn ($v) => \App\Models\Product::trimNumber($v);
    $unit = $product?->unit?->short_name;
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y');
    $showBalance = $product && ! $filters['type'] && ! $filters['direction'];
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>Manage Stock</h4>
            <h6>Every stock in and out, {{ $from }} to {{ $to }}@if($product) · {{ $product->name }}@endif</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('manage-stocks.csv', request()->query()) }}" class="btn btn-outline-secondary">Download Excel (CSV)</a>
            <a href="{{ route('inventory-report') }}" class="btn btn-outline-primary">Stock report</a>
            @if($canAdjust)
                <a href="{{ route('stock-adjustment', $product ? ['product_id' => $product->id] : []) }}" class="btn btn-primary">Adjust stock</a>
            @endif
        </div>
    </div>

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To"></div>
            <div class="col-md-3"><select name="product_id" class="form-select select" aria-label="Product">
                <option value="">All products</option>
                @foreach($products as $p)<option value="{{ $p->id }}" @selected($filters['product_id'] === $p->id)>{{ $p->name }}{{ $p->sku ? ' · ' . $p->sku : '' }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="type" class="form-select" aria-label="Type">
                <option value="">Every type</option>
                @foreach($types as $k => $label)<option value="{{ $k }}" @selected($filters['type'] === $k)>{{ $label }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="direction" class="form-select" aria-label="In or out">
                <option value="">In &amp; out</option>
                <option value="in" @selected($filters['direction'] === 'in')>In</option>
                <option value="out" @selected($filters['direction'] === 'out')>Out</option>
            </select></div>
            <div class="col-md-1 d-grid"><button class="btn btn-primary">Show</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        @if($product)
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $qty($balances['opening']) }} {{ $unit }}</h3><p>Stock on {{ $from }}</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">+ {{ $qty($totals['in']) }}</h3><p>Came in</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-bad">- {{ $qty($totals['out']) }}</h3><p>Went out</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $qty($balances['closing']) }} {{ $unit }}</h3><p>Stock on {{ $to }} · now {{ $qty($product->quantity) }}</p></div></div>
        @else
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $totals['count'] }}</h3><p>Stock movements</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">+ {{ $qty($totals['in']) }}</h3><p>Units in</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-bad">- {{ $qty($totals['out']) }}</h3><p>Units out</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $qty($totals['in'] - $totals['out']) }}</h3><p>Net change</p></div></div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-lg-9">
            <div class="card"><div class="card-body">
                <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th>Date</th>@unless($product)<th>Product</th>@endunless<th>Type</th><th>Reference</th>
                        <th class="text-end">In</th><th class="text-end">Out</th>
                        @if($showBalance)<th class="text-end">Stock after</th>@endif
                        <th>By</th>
                    </tr></thead>
                    <tbody>
                    @forelse($movements as $m)
                        @php $q = (float) $m->quantity; @endphp
                        <tr>
                            <td>{{ $m->moved_at?->format('d M Y') }}<div class="text-muted small">{{ $m->moved_at?->format('h:i A') }}</div></td>
                            @unless($product)
                            <td><a href="{{ request()->fullUrlWithQuery(['product_id' => $m->product_id, 'page' => null]) }}">{{ $m->product?->name ?? '—' }}</a>
                                @if($m->product?->sku)<div class="text-muted small">{{ $m->product->sku }}</div>@endif</td>
                            @endunless
                            <td><span class="ms-type t-{{ $m->type }}">{{ $types[$m->type] ?? $m->type }}</span></td>
                            <td>
                                @if($m->ref_url)<a href="{{ $m->ref_url }}">{{ $m->ref_label }}</a>@endif
                                @if($m->note)<div class="text-muted small">{{ $m->note }}</div>@endif
                                @if(! $m->ref_url && ! $m->note)<span class="text-muted">—</span>@endif
                            </td>
                            <td class="text-end">@if($q > 0)<span class="ms-in">+{{ $qty($q) }}</span>@endif</td>
                            <td class="text-end">@if($q < 0)<span class="ms-out">-{{ $qty(-$q) }}</span>@endif</td>
                            @if($showBalance)<td class="text-end fw-semibold">{{ $qty($m->balance_after) }}</td>@endif
                            <td>{{ $m->user?->name ?? 'Other PC' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No stock moved in this period.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
                <div class="mt-3 d-print-none">{{ $movements->links('pagination::bootstrap-5') }}</div>
            </div></div>
        </div>
        <div class="col-lg-3">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">By type</h5>
                <table class="table table-sm mb-0"><tbody>
                    @forelse($totals['by_type'] as $t)
                        <tr>
                            <td><a href="{{ request()->fullUrlWithQuery(['type' => $t->type, 'page' => null]) }}">{{ $t->label }}</a> <span class="text-muted">({{ $t->n }})</span></td>
                            <td class="text-end">
                                @if($t->in > 0)<span class="ms-in">+{{ $qty($t->in) }}</span>@endif
                                @if($t->out > 0)<span class="ms-out">-{{ $qty($t->out) }}</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="text-muted">Nothing yet.</td></tr>
                    @endforelse
                </tbody></table>
            </div></div>
            @if($product)
            <div class="card"><div class="card-body small">
                <strong class="d-block mb-1">{{ $product->name }}</strong>
                <span class="text-muted">In stock now:</span> {{ $qty($product->quantity) }} {{ $unit }}<br>
                @can('products.view')<a href="{{ route('products.show', $product->id) }}">Product details</a> ·@endcan
                <a href="{{ request()->fullUrlWithQuery(['product_id' => null, 'page' => null]) }}">All products</a>
            </div></div>
            @endif
        </div>
    </div>
</div></div>
@endsection
