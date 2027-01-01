@extends('layouts.app')
@section('title', __('Manage Stock'))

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
    $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
    $to   = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
    $showBalance = $product && ! $filters['type'] && ! $filters['direction'];
@endphp
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Manage Stock') }}</h4>
            <h6>{{ __('Every stock in and out, :from to :to', ['from' => $from, 'to' => $to]) }}@if($product) · {{ $product->name }}@endif</h6>
        </div>
        <div class="page-btn d-flex gap-2 d-print-none">
            <a href="{{ route('manage-stocks.csv', request()->query()) }}" class="btn btn-outline-secondary">{{ __('Download Excel (CSV)') }}</a>
            <a href="{{ route('inventory-report') }}" class="btn btn-outline-primary">{{ __('Stock report') }}</a>
            @if($canAdjust)
                <a href="{{ route('stock-adjustment', $product ? ['product_id' => $product->id] : []) }}" class="btn btn-primary">{{ __('Adjust stock') }}</a>
            @endif
        </div>
    </div>

    <div class="card d-print-none"><div class="card-body">
        <form class="row g-2">
            <div class="col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
            <div class="col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
            <div class="col-md-3"><select name="product_id" class="form-select select" aria-label="{{ __('Product') }}">
                <option value="">{{ __('All products') }}</option>
                @foreach($products as $p)<option value="{{ $p->id }}" @selected($filters['product_id'] === $p->id)>{{ $p->name }}{{ $p->sku ? ' · ' . $p->sku : '' }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="type" class="form-select" aria-label="{{ __('Type') }}">
                <option value="">{{ __('Every type') }}</option>
                @foreach($types as $k => $label)<option value="{{ $k }}" @selected($filters['type'] === $k)>{{ $label }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="direction" class="form-select" aria-label="{{ __('In or out') }}">
                <option value="">{{ __('In & out') }}</option>
                <option value="in" @selected($filters['direction'] === 'in')>{{ __('In') }}</option>
                <option value="out" @selected($filters['direction'] === 'out')>{{ __('Out') }}</option>
            </select></div>
            <div class="col-md-1 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
        </form>
        @include('partials.report-quick-dates')
        @if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
    </div></div>

    <div class="row g-3 mb-3">
        @if($product)
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $qty($balances['opening']) }} {{ $unit }}</h3><p>{{ __('Stock on :from', ['from' => $from]) }}</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">+ {{ $qty($totals['in']) }}</h3><p>{{ __('Came in') }}</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-bad">- {{ $qty($totals['out']) }}</h3><p>{{ __('Went out') }}</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $qty($balances['closing']) }} {{ $unit }}</h3><p>{{ __('Stock on :to · now', ['to' => $to]) }} {{ $qty($product->quantity) }}</p></div></div>
        @else
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $totals['count'] }}</h3><p>{{ __('Stock movements') }}</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-good">+ {{ $qty($totals['in']) }}</h3><p>{{ __('Units in') }}</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3 class="rp-bad">- {{ $qty($totals['out']) }}</h3><p>{{ __('Units out') }}</p></div></div>
            <div class="col-md-3"><div class="rp-stat"><h3>{{ $qty($totals['in'] - $totals['out']) }}</h3><p>{{ __('Net change') }}</p></div></div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-lg-9">
            <div class="card"><div class="card-body">
                <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th>{{ __('Date') }}</th>@unless($product)<th>{{ __('Product') }}</th>@endunless<th>{{ __('Type') }}</th><th>{{ __('Reference') }}</th>
                        <th class="text-end">{{ __('In') }}</th><th class="text-end">{{ __('Out') }}</th>
                        @if($showBalance)<th class="text-end">{{ __('Stock after') }}</th>@endif
                        <th>{{ __('By') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse($movements as $m)
                        @php $q = (float) $m->quantity; @endphp
                        <tr>
                            <td>{{ $m->moved_at?->translatedFormat('d M Y') }}<div class="text-muted small">{{ $m->moved_at?->format('h:i A') }}</div></td>
                            @unless($product)
                            <td><a href="{{ request()->fullUrlWithQuery(['product_id' => $m->product_id, 'page' => null]) }}">{{ $m->product?->name ?? '—' }}</a>
                                @if($m->product?->sku)<div class="text-muted small">{{ $m->product->sku }}</div>@endif</td>
                            @endunless
                            <td><span class="ms-type t-{{ $m->type }}">{{ $types[$m->type] ?? $m->type }}</span></td>
                            <td>
                                @if($m->ref_url)<a href="{{ $m->ref_url }}">{{ $m->ref_label }}</a>@endif
                                @if($m->note)<div class="text-muted small">{{ \App\Support\Language::note($m->note) }}</div>@endif
                                @if(! $m->ref_url && ! $m->note)<span class="text-muted">—</span>@endif
                            </td>
                            <td class="text-end">@if($q > 0)<span class="ms-in">+{{ $qty($q) }}</span>@endif</td>
                            <td class="text-end">@if($q < 0)<span class="ms-out">-{{ $qty(-$q) }}</span>@endif</td>
                            @if($showBalance)<td class="text-end fw-semibold">{{ $qty($m->balance_after) }}</td>@endif
                            <td>{{ $m->user?->name ?? __('Other PC') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">{{ __('No stock moved in this period.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
                <div class="mt-3 d-print-none">{{ $movements->links('pagination::bootstrap-5') }}</div>
            </div></div>
        </div>
        <div class="col-lg-3">
            <div class="card"><div class="card-body">
                <h5 class="mb-2">{{ __('By type') }}</h5>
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
                        <tr><td class="text-muted">{{ __('Nothing yet.') }}</td></tr>
                    @endforelse
                </tbody></table>
            </div></div>
            @if($product)
            <div class="card"><div class="card-body small">
                <strong class="d-block mb-1">{{ $product->name }}</strong>
                <span class="text-muted">{{ __('In stock now') }}:</span> {{ $qty($product->quantity) }} {{ $unit }}<br>
                @can('products.view')<a href="{{ route('products.show', $product->id) }}">{{ __('Product details') }}</a> ·@endcan
                <a href="{{ request()->fullUrlWithQuery(['product_id' => null, 'page' => null]) }}">{{ __('All products') }}</a>
            </div></div>
            @endif
        </div>
    </div>
</div></div>
@endsection
