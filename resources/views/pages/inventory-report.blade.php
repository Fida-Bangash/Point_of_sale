@extends('layouts.app')

@section('title', __('Stock Report'))

@push('styles')
<style>
	.sr-stat { padding: 16px 20px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
	.sr-stat h3 { margin: 0; font-size: 22px; font-weight: 700; }
	.sr-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
	.sr-sub { display: block; color: #6b7280; font-size: 12px; }
	.sr-badge { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
	.sr-badge.in { background: #e7f6ec; color: #067647; }
	.sr-badge.low { background: #fff4e5; color: #b54708; }
	.sr-badge.out { background: #fde8e8; color: #b42318; }
	.sr-badge.active { background: #e7f6ec; color: #067647; }
	.sr-badge.inactive { background: #6b7280; color: #fff; }
	.sr-off td { background: #f3f4f6; }
	.sr-neg { color: #b42318; }
	@media print { .sr-noprint { display: none !important; } }
</style>
@endpush

@section('content')
<div class="page-wrapper">
	<div class="content">

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Stock Report') }}</h4>
				<h6>{{ $showValue ? __('What is on the shelf now and what it is worth') : __('What is on the shelf now') }}</h6>
			</div>
			<div class="page-btn sr-noprint d-flex gap-2">
				<a href="{{ route('inventory-report.csv', request()->query()) }}" class="btn btn-outline-primary">{{ __('Download CSV') }}</a>
				<button type="button" class="btn btn-outline-secondary" onclick="window.print()">{{ __('Print') }}</button>
			</div>
		</div>

		<div class="card sr-noprint"><div class="card-body">
			<form method="GET" action="{{ route('inventory-report') }}" class="row g-2 align-items-end">
				<div class="col-sm-3">
					<label class="form-label">{{ __('Search') }}</label>
					<input type="text" name="q" class="form-control" data-scan-search value="{{ $filters['q'] }}" placeholder="{{ __('Name, SKU or scan a barcode') }}">
				</div>
				<div class="col-sm-3">
					<label class="form-label">{{ __('Category') }}</label>
					<select name="category_id" class="form-select">
						<option value="">{{ __('All categories') }}</option>
						@include('partials.category-options', ['selected' => $filters['category_id']])
					</select>
				</div>
				<div class="col-sm-2">
					<label class="form-label">{{ __('Stock') }}</label>
					<select name="status" class="form-select">
						@foreach(['all' => __('All'), 'in' => __('In stock'), 'low' => __('Low'), 'out' => __('Out of stock')] as $k => $label)
						<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-sm-2">
					<div class="form-check mb-2">
						<input class="form-check-input" type="checkbox" name="inactive" value="1" id="sr-inactive" @checked($filters['inactive'])>
						<label class="form-check-label" for="sr-inactive">{{ __('Include inactive') }}</label>
					</div>
				</div>
				<div class="col-sm-2">
					<button type="submit" class="btn btn-primary w-100">{{ __('Show') }}</button>
				</div>
			</form>
			@if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
		</div></div>

		<div class="row g-3 mb-3">
			<div class="col-md"><div class="sr-stat"><h3>{{ $totals['products'] }}</h3><p>{{ __('Products') }}</p></div></div>
			@if($showValue)
			<div class="col-md"><div class="sr-stat"><h3>{{ $shop->money($totals['cost']) }}</h3><p>{{ __('Stock value (at purchase rate)') }}</p></div></div>
			<div class="col-md"><div class="sr-stat"><h3>{{ $shop->money($totals['retail']) }}</h3><p>{{ __('Value at selling price') }}</p></div></div>
			<div class="col-md"><div class="sr-stat"><h3>{{ $shop->money($totals['profit']) }}</h3><p>{{ __('Expected profit when all is sold') }}</p></div></div>
			@endif
			<div class="col-md"><div class="sr-stat"><h3><a href="{{ route('low-stocks') }}" class="text-warning">{{ $totals['low'] }}</a> / <span class="text-danger">{{ $totals['out'] }}</span></h3><p>{{ __('Low / out of stock') }}</p></div></div>
		</div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr>
					<th>{{ __('Product') }}</th>@if($filters['inactive'])<th>{{ __('Active / Inactive') }}</th>@endif<th>{{ __('Category') }}</th><th class="text-end">{{ __('In stock') }}</th><th class="text-end">{{ __('Alert at') }}</th>
					@if($showValue)
					<th class="text-end">{{ __('Purchase rate') }}</th><th class="text-end">{{ __('Stock value') }}</th><th class="text-end">{{ __('Selling rate') }}</th><th class="text-end">{{ __('At selling price') }}</th>
					@endif
					<th>{{ __('Stock status') }}</th>
				</tr></thead>
				<tbody>
				@forelse($rows as $r)
					@php $p = $r->product; @endphp
					<tr @class(['sr-off' => ! $p->is_active])>
						<td>{{ $p->name }}@if($p->sku)<span class="sr-sub">{{ $p->sku }}</span>@endif</td>
						@if($filters['inactive'])
						<td><span class="sr-badge {{ $p->is_active ? 'active' : 'inactive' }}">{{ $p->is_active ? __('Active') : __('Inactive') }}</span></td>
						@endif
						<td>{{ $p->categoryLabel() }}</td>
						<td class="text-end {{ (float) $p->quantity < 0 ? 'sr-neg' : '' }}">{{ $p->qty() }} {{ $p->unit?->short_name }}</td>
						<td class="text-end">{{ $p->alertQty() }}</td>
						@if($showValue)
						<td class="text-end">{{ $shop->money($p->purchase_price) }}</td>
						<td class="text-end">{{ $shop->money($r->cost) }}</td>
						<td class="text-end">{{ $shop->money($p->selling_price) }}</td>
						<td class="text-end">{{ $shop->money($r->retail) }}</td>
						@endif
						<td><span class="sr-badge {{ $r->status }}">{{ $r->statusLabel }}</span></td>
					</tr>
				@empty
					<tr><td colspan="{{ ($showValue ? 9 : 5) + ($filters['inactive'] ? 1 : 0) }}" class="text-center text-muted">{{ __('No products match.') }}</td></tr>
				@endforelse
				</tbody>
				@if($showValue && $rows->isNotEmpty())
				<tfoot><tr>
					<th colspan="{{ $filters['inactive'] ? 6 : 5 }}">{{ __('Total') }}</th>
					<th class="text-end">{{ $shop->money($totals['cost']) }}</th><th></th>
					<th class="text-end">{{ $shop->money($totals['retail']) }}</th><th></th>
				</tr></tfoot>
				@endif
			</table></div>
			<small class="text-muted">{{ __('Stock value = quantity × the last purchase rate. A product below zero counts as 0. "Low" means at or under its alert quantity.') }}</small>
		</div></div>

	</div>
</div>
@endsection
