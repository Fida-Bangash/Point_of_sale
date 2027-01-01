@extends('layouts.app')

@section('title', __('Print Labels'))

@push('styles')
<style>
	.lb-sub { display: block; color: #6b7280; font-size: 12px; }
	.lb-none { color: #b42318; font-size: 12px; font-weight: 600; }
	.lb-qty { max-width: 90px; margin-left: auto; text-align: right; }
	.lb-bar { position: sticky; bottom: 0; z-index: 5; background: #fff; border-top: 1px solid #edf0f4; padding: 12px 0; }
</style>
@endpush

@section('content')
@php $noBarcode = $products->whereNull('barcode'); @endphp
<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show" role="alert">
			{{ session('status') }}
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
		</div>
		@endif
		@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Print Labels') }}</h4>
				<h6>{{ __('Barcode and QR stickers for products and shelves') }}</h6>
			</div>
		</div>

		<div class="card"><div class="card-body">
			<form method="GET" action="{{ route('labels') }}" class="row g-2 align-items-end">
				<div class="col-sm-4">
					<label class="form-label">{{ __('Category') }}</label>
					<select name="category_id" class="form-select">
						<option value="">{{ __('All categories') }}</option>
						@include('partials.category-options', ['selected' => $filters['category_id']])
					</select>
				</div>
				<div class="col-sm-5">
					<label class="form-label">{{ __('Search') }}</label>
					<input type="text" name="q" class="form-control" data-scan-search value="{{ $filters['q'] }}" placeholder="{{ __('Name, SKU or scan a barcode') }}">
				</div>
				<input type="hidden" name="type" value="{{ $filters['type'] }}">
				<div class="col-sm-3"><button type="submit" class="btn btn-primary w-100">{{ __('Show') }}</button></div>
			</form>
		</div></div>

		@if($noBarcode->isNotEmpty())
		<div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
			<span>{!! $noBarcode->count() === 1 ? ($noBarcode->count() === 1 ? __('<strong>:no_barcode</strong> product has no barcode, so no label can be printed for it.', ['no_barcode' => e($noBarcode->count())]) : __('<strong>:no_barcode</strong> product has no barcode, so no label can be printed for them.', ['no_barcode' => e($noBarcode->count())])) : ($noBarcode->count() === 1 ? __('<strong>:no_barcode</strong> products have no barcode, so no label can be printed for it.', ['no_barcode' => e($noBarcode->count())]) : __('<strong>:no_barcode</strong> products have no barcode, so no label can be printed for them.', ['no_barcode' => e($noBarcode->count())])) !!}</span>
			@if($canAssign)
			<form method="POST" action="{{ route('labels.assign') }}">
				@csrf
				@foreach($noBarcode as $p)<input type="hidden" name="ids[]" value="{{ $p->id }}">@endforeach
				<button type="submit" class="btn btn-sm btn-warning">{{ __('Give them barcodes') }}</button>
			</form>
			@endif
		</div>
		@endif

		<form method="GET" action="{{ route('labels.print') }}" target="_blank" id="lb-form">
			<div class="card"><div class="card-body">
				<div class="row g-3">
					<div class="col-md-3">
						<label class="form-label">{{ __('Label type') }}</label>
						<select name="type" class="form-select">
							<option value="barcode" @selected($filters['type'] === 'barcode')>{{ __('Barcode') }}</option>
							<option value="qr" @selected($filters['type'] === 'qr')>{{ __('QR code') }}</option>
							<option value="both" @selected($filters['type'] === 'both')>{{ __('Barcode + QR') }}</option>
						</select>
					</div>
					<div class="col-md-5">
						<label class="form-label">{{ __('Label size') }}</label>
						<select name="size" class="form-select">
							@foreach($sizes as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
						</select>
					</div>
					<div class="col-md-4 d-flex align-items-end gap-3">
						<div class="form-check"><input class="form-check-input" type="checkbox" name="name" value="1" id="lb-name" checked><label class="form-check-label" for="lb-name">{{ __('Product name') }}</label></div>
						<div class="form-check"><input class="form-check-input" type="checkbox" name="price" value="1" id="lb-price" checked><label class="form-check-label" for="lb-price">{{ __('Price') }}</label></div>
					</div>
				</div>
			</div></div>

			<div class="card"><div class="card-body">
				<div class="d-flex gap-2 mb-2">
					<button type="button" class="btn btn-sm btn-outline-primary" data-fill="1">{{ __('1 label each') }}</button>
					<button type="button" class="btn btn-sm btn-outline-primary" data-fill="stock">{{ __('One per item in stock') }}</button>
					<button type="button" class="btn btn-sm btn-outline-secondary" data-fill="0">{{ __('Clear') }}</button>
				</div>
				<div class="table-responsive"><table class="table">
					<thead><tr><th>{{ __('Product') }}</th><th>{{ __('Barcode') }}</th><th class="text-end">{{ __('Price') }}</th><th class="text-end">{{ __('In stock') }}</th><th class="text-end">{{ __('Labels') }}</th></tr></thead>
					<tbody>
					@forelse($products as $p)
						<tr>
							<td>{{ $p->name }}@if($p->sku)<span class="lb-sub">{{ $p->sku }}</span>@endif</td>
							<td>@if($p->barcode){{ $p->barcode }}@else<span class="lb-none">{{ __('No barcode') }}</span>@endif</td>
							<td class="text-end">{{ number_format((float) $p->selling_price, 2) }}</td>
							<td class="text-end">{{ $p->qty() }} {{ $p->unit?->short_name }}</td>
							<td class="text-end">
								<input type="number" min="0" max="500" step="1" class="form-control lb-qty" name="items[{{ $p->id }}]" value="0"
									data-stock="{{ max(0, (int) floor((float) $p->quantity)) }}" @disabled(! $p->barcode)>
							</td>
						</tr>
					@empty
						<tr><td colspan="5" class="text-center text-muted">{{ __('No products match.') }}</td></tr>
					@endforelse
					</tbody>
				</table></div>
				<div class="lb-bar d-flex justify-content-between align-items-center">
					<span id="lb-total" class="text-muted">{{ __('0 labels') }}</span>
					<button type="submit" class="btn btn-primary">{{ __('Print labels') }}</button>
				</div>
			</div></div>
		</form>

	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const inputs = [...document.querySelectorAll('.lb-qty:not([disabled])')];
	const total  = document.getElementById('lb-total');
	const sum = () => {
		const n = inputs.reduce((s, i) => s + (parseInt(i.value, 10) || 0), 0);
		total.textContent = n === 1 ? __('1 label') : __(':count labels', { count: n });
		return n;
	};
	document.querySelectorAll('[data-fill]').forEach(b => b.addEventListener('click', () => {
		inputs.forEach(i => { i.value = b.dataset.fill === 'stock' ? Math.min(500, i.dataset.stock) : b.dataset.fill; });
		sum();
	}));
	inputs.forEach(i => i.addEventListener('input', sum));
	document.getElementById('lb-form').addEventListener('submit', (e) => {
		if (sum() === 0) { e.preventDefault(); (window.posAlert || alert)(__('Enter how many labels to print for at least one product.')); return; }
		// Send only the products with labels, so the address stays short.
		inputs.forEach(i => { i.disabled = (parseInt(i.value, 10) || 0) === 0; });
		setTimeout(() => inputs.forEach(i => { i.disabled = false; }), 0);
	});
	sum();
})();
</script>
@endpush
