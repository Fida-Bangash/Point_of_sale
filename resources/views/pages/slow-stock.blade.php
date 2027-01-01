@extends('layouts.app')

@section('title', __('Slow-moving Stock'))

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$qty    = fn ($v) => \App\Models\Product::trimNumber($v);
@endphp
<div class="page-wrapper">
	<div class="content">
		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Slow-moving Stock') }}</h4>
				<h6>{{ __('Goods on the shelf that have not sold for :filters days — money stuck in stock', ['filters' => $filters['days']]) }}</h6>
			</div>
			<div class="page-btn"><a href="{{ route('slow-stock.csv', request()->query()) }}" class="btn btn-outline-primary">{{ __('Download CSV') }}</a></div>
		</div>

		<div class="card"><div class="card-body">
			<form class="row g-2 align-items-end">
				<div class="col-md-4"><label class="form-label">{{ __('No sale for') }}</label>
					<select name="days" class="form-select">@foreach(\App\Http\Controllers\StockAgeController::SLOW_DAYS as $d)<option value="{{ $d }}" @selected($filters['days'] === $d)>{{ __(':value days or more', ['value' => $d]) }}</option>@endforeach</select></div>
				<div class="col-md-4"><label class="form-label">{{ __('Category') }}</label>
					<select name="category" class="form-select"><option value="">{{ __('All categories') }}</option>@include('partials.category-options', ['selected' => $filters['category']])</select></div>
				<div class="col-md-4 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
			</form>
		</div></div>

		<div class="row g-3 mb-3">
			<div class="col-md-4"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Products not selling') }}</div><h3 class="mb-0">{{ $rows->count() }}</h3></div></div></div>
			<div class="col-md-4"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Never sold at all') }}</div><h3 class="mb-0">{{ $never }}</h3></div></div></div>
			@if($showCost)
			<div class="col-md-4"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Money stuck (at cost)') }}</div><h3 class="mb-0 text-danger">{{ $money($totalValue) }}</h3></div></div></div>
			@endif
		</div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('Product') }}</th><th class="text-end">{{ __('In stock') }}</th><th>{{ __('Last sold') }}</th><th class="text-end">{{ __('Days without a sale') }}</th><th>{{ __('Last bought') }}</th>@if($showCost)<th class="text-end">{{ __('Value at cost') }}</th>@endif<th></th></tr></thead>
				<tbody>
				@forelse($rows as $r)
					<tr>
						<td>{{ $r->product->name }}<small class="d-block text-muted">{{ $r->product->categoryLabel() }}</small></td>
						<td class="text-end">{{ $qty($r->product->quantity) }} {{ $r->product->unit?->short_name }}</td>
						<td>{{ $r->last_sold?->translatedFormat('d M Y') ?? __('Never') }}</td>
						<td class="text-end {{ ($r->days ?? 0) >= 2 * $filters['days'] ? 'text-danger fw-semibold' : '' }}">{{ $r->days ?? '-' }}</td>
						<td>@if($r->last_purchase_id)<a href="{{ route('purchases.show', $r->last_purchase_id) }}">{{ $r->last_purchase->translatedFormat('d M Y') }}</a>@else - @endif</td>
						@if($showCost)<td class="text-end">{{ $money($r->value) }}</td>@endif
						<td class="text-nowrap">
							@can('discounts.manage')<a href="{{ route('discounts') }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Put it on offer to clear it') }}">{{ __('Offer') }}</a>@endcan
						</td>
					</tr>
				@empty
					<tr><td colspan="7" class="text-center text-muted py-4">{{ __('Everything in stock has sold in the last :filters days.', ['filters' => $filters['days']]) }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<small class="text-muted">{{ __('Products bought for the first time in the last :filters days are left out: they are too new to judge. To clear stuck stock: put it on an offer, a timed price, or return it to the supplier from its purchase.', ['filters' => $filters['days']]) }}</small>
		</div></div>
	</div>
</div>
@endsection
