@extends('layouts.app')

@section('title', __('Stock Adjustment'))

@push('styles')
<style>
	.sa-stat { padding: 16px 20px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
	.sa-stat h3 { margin: 0; font-size: 22px; font-weight: 700; }
	.sa-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
	.sa-sub { display: block; color: #6b7280; font-size: 12px; }
	.sa-in { color: #067647; font-weight: 600; }
	.sa-out { color: #b42318; font-weight: 600; }
	.sa-reason { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; background: #f3f4f6; color: #374151; }
	.sa-reason.damaged, .sa-reason.lost { background: #fde8e8; color: #b42318; }
	.sa-reason.expired { background: #fff4e5; color: #b54708; }
	.sa-reason.found { background: #e7f6ec; color: #067647; }
	.sa-reason.count { background: #e8f1fd; color: #175cd3; }
	.sa-reason.own_use { background: #f1e8fd; color: #6941c6; }
	.sa-modes .btn-check:checked + .btn { color: #fff; }
	#sa-preview { min-height: 22px; }
</style>
@endpush

@section('content')
@php
	$reasons  = array_map(fn ($r) => [__($r[0]), $r[1]], \App\Models\StockAdjustment::REASONS);
	$qty      = fn ($v) => \App\Models\Product::trimNumber($v);
	$lost     = (float) $adjustments->where('value', '<', 0)->sum('value');
	$added    = (float) $adjustments->where('value', '>', 0)->sum('value');
@endphp
<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show" role="alert">
			{{ session('status') }}
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
		</div>
		@endif

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Stock Adjustment') }}</h4>
				<h6>{{ __('Take out damaged, expired or lost stock, or set the stock to what you counted') }}</h6>
			</div>
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Stock is adjusted on the office PC. This counter PC can only view adjustments.') }}</div>
		@endif

		@if($canAdjust)
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ __('New adjustment') }}</h5>
			@if($errors->any() && old('_form') === 'stock-adjust')
			<div class="alert alert-danger">{{ $errors->first() }}</div>
			@endif
			<form method="POST" action="{{ route('stock-adjustment.store') }}" id="sa-form">
				@csrf
				<input type="hidden" name="_form" value="stock-adjust">
				<div class="row g-3">
					<div class="col-lg-4">
						<label class="form-label">{{ __('Product') }} <span class="text-danger">*</span></label>
						<select name="product_id" id="sa-product" class="form-select" required>
							<option value="">{{ __('Choose a product') }}</option>
							@foreach($products as $p)
							<option value="{{ $p->id }}" data-qty="{{ (float) $p->quantity }}" data-unit="{{ $p->unit?->short_name }}" data-barcode="{{ $p->barcode }}" data-sku="{{ $p->sku }}" data-name="{{ $p->name }}"
								@selected((int) old('product_id', $productId) === $p->id)>{{ $p->name . ($p->sku ? ' (' . $p->sku . ')' : '') . ' · ' . __('in stock :qty', ['qty' => $p->qty()]) }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-lg-4">
						<label class="form-label">{{ __('What to do') }}</label>
						<div class="btn-group w-100 sa-modes" role="group">
							@foreach(['out' => __('Take out'), 'in' => __('Add'), 'count' => __('Set to count')] as $k => $label)
							<input type="radio" class="btn-check" name="mode" id="sa-mode-{{ $k }}" value="{{ $k }}" @checked(old('mode', 'out') === $k)>
							<label class="btn btn-outline-{{ $k === 'out' ? 'danger' : ($k === 'in' ? 'success' : 'primary') }}" for="sa-mode-{{ $k }}">{{ $label }}</label>
							@endforeach
						</div>
					</div>
					<div class="col-lg-4">
						<label class="form-label" id="sa-qty-label">{{ __('Quantity') }} <span class="text-danger">*</span></label>
						<input type="number" step="0.001" min="0" name="quantity" id="sa-qty" class="form-control" value="{{ old('quantity', request('quantity')) }}" required>
					</div>
					<div class="col-lg-4">
						<label class="form-label">{{ __('Reason') }} <span class="text-danger">*</span></label>
						<select name="reason" id="sa-reason" class="form-select" required>
							<option value="">{{ __('Choose a reason') }}</option>
							@foreach($reasons as $k => [$label, $way])
							<option value="{{ $k }}" data-way="{{ $way }}" @selected(old('reason', request('reason')) === $k)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-lg-6">
						<label class="form-label">{{ __('Note') }}</label>
						<input type="text" name="note" maxlength="500" class="form-control" value="{{ old('note', request('note')) }}" placeholder="{{ __('e.g. 2 bottles broken while unloading') }}">
					</div>
					<div class="col-lg-2 d-flex align-items-end">
						<button type="submit" class="btn btn-primary w-100">{{ __('Save') }}</button>
					</div>
				</div>
				<div id="sa-preview" class="mt-2 text-muted"></div>
			</form>
		</div></div>
		@endif

		<div class="card"><div class="card-body">
			<form method="GET" action="{{ route('stock-adjustment') }}" class="row g-2 align-items-end">
				<div class="col-sm-2">
					<label class="form-label">{{ __('From') }}</label>
					<input type="date" name="from" class="form-control" value="{{ $filters['from'] }}">
				</div>
				<div class="col-sm-2">
					<label class="form-label">{{ __('To') }}</label>
					<input type="date" name="to" class="form-control" value="{{ $filters['to'] }}">
				</div>
				<div class="col-sm-3">
					<label class="form-label">{{ __('Reason') }}</label>
					<select name="reason" class="form-select">
						<option value="">{{ __('All reasons') }}</option>
						@foreach($reasons as $k => [$label])
						<option value="{{ $k }}" @selected($filters['reason'] === $k)>{{ $label }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-sm-3">
					<label class="form-label">{{ __('Product') }}</label>
					<input type="text" name="q" class="form-control" value="{{ $filters['q'] }}" placeholder="{{ __('Product name') }}">
				</div>
				<div class="col-sm-2">
					<button type="submit" class="btn btn-primary w-100">{{ __('Show') }}</button>
				</div>
			</form>
			@if($errors->any() && old('_form') !== 'stock-adjust')<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
		</div></div>

		<div class="row g-3 mb-3">
			<div class="col-md-4"><div class="sa-stat"><h3>{{ $adjustments->count() }}</h3><p>{{ __('Adjustments') }}</p></div></div>
			@if($showValue)
			<div class="col-md-4"><div class="sa-stat"><h3 class="sa-out">{{ $shop->money(-$lost) }}</h3><p>{{ __('Stock lost (at purchase rate)') }}</p></div></div>
			<div class="col-md-4"><div class="sa-stat"><h3 class="sa-in">{{ $shop->money($added) }}</h3><p>{{ __('Stock added back') }}</p></div></div>
			@endif
		</div>

		@if($showValue && $byReason->isNotEmpty())
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ __('By reason') }}</h5>
			<div class="row g-2">
				@foreach($reasons as $k => [$label])
					@continue(! $byReason->has($k))
					<div class="col-md">
						<span class="sa-reason {{ $k }}">{{ $label }}</span>
						<div class="mt-1"><strong class="{{ $byReason[$k]['value'] < 0 ? 'sa-out' : 'sa-in' }}">{{ $shop->money($byReason[$k]['value']) }}</strong>
							<span class="text-muted">· {{ $byReason[$k]['count'] }}</span></div>
					</div>
				@endforeach
			</div>
		</div></div>
		@endif

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr>
					<th>{{ __('Date') }}</th><th>{{ __('No.') }}</th><th>{{ __('Product') }}</th><th class="text-end">{{ __('Change (difference)') }}</th><th>{{ __('Reason') }}</th>
					@if($showValue)<th class="text-end">{{ __('Value') }}</th>@endif
					<th>{{ __('By') }}</th>
				</tr></thead>
				<tbody>
				@forelse($adjustments as $a)
					<tr>
						<td>{{ $a->adjusted_at->translatedFormat('d M Y, h:i A') }}</td>
						<td>{{ $a->adjustment_no }}</td>
						<td>{{ $a->product_name }}</td>
						<td class="text-end {{ (float) $a->quantity < 0 ? 'sa-out' : 'sa-in' }}">{{ (float) $a->quantity > 0 ? '+' : '' }}{{ $qty($a->quantity) }} {{ $a->product?->unit?->short_name }}</td>
						<td><span class="sa-reason {{ $a->reason }}">{{ $a->reasonLabel() }}</span>@if($a->note)<span class="sa-sub">{{ \App\Support\Language::note($a->note) }}</span>@endif</td>
						@if($showValue)<td class="text-end">{{ $shop->money($a->value) }}</td>@endif
						<td>{{ $a->user?->name ?: '-' }}</td>
					</tr>
				@empty
					<tr><td colspan="{{ $showValue ? 7 : 6 }}" class="text-center text-muted">{{ __('No stock adjustments in these dates.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<small class="text-muted">{{ __('An adjustment cannot be edited or deleted. To undo a mistake, make another one the other way.') }}</small>
		</div></div>

	</div>
</div>
@endsection

@if($canAdjust)
@push('scripts')
<script src="{{ asset('assets/plugins/select2/js/select2.min.js') }}"></script>
<script>
(function () {
	const product = document.getElementById('sa-product');
	const qty     = document.getElementById('sa-qty');
	const reason  = document.getElementById('sa-reason');
	const label   = document.getElementById('sa-qty-label');
	const preview = document.getElementById('sa-preview');
	const trim    = (n) => String(Math.round(n * 1000) / 1000);

	const mode = () => (document.querySelector('input[name="mode"]:checked') || {}).value || 'out';

	const update = () => {
		const m = mode();
		label.firstChild.textContent = m === 'count' ? __('Counted quantity') + ' ' : __('Quantity') + ' ';

		// Only offer reasons that fit the direction (damaged etc. only take out, found only adds).
		[...reason.options].forEach(o => {
			const way = o.dataset.way;
			o.hidden = !!way && ((m === 'in' && way === 'out') || (m === 'out' && way === 'in'));
		});
		if (reason.selectedOptions[0] && reason.selectedOptions[0].hidden) reason.value = '';

		const opt = product.selectedOptions[0];
		const q   = parseFloat(qty.value);
		if (!opt || !opt.value || isNaN(q)) { preview.textContent = ''; return; }

		const now   = parseFloat(opt.dataset.qty) || 0;
		const after = m === 'out' ? now - q : (m === 'in' ? now + q : q);
		const unit  = opt.dataset.unit ? ' ' + opt.dataset.unit : '';
		preview.textContent = __('Stock now :now → after saving :after', { now: trim(now) + unit, after: trim(after) + unit })
			+ (m === 'count' ? ' (' + (after - now >= 0 ? '+' : '') + trim(after - now) + ')' : '');
		preview.className = 'mt-2 ' + (after < 0 ? 'text-danger' : 'text-muted');
	};

	document.querySelectorAll('input[name="mode"]').forEach(r => r.addEventListener('change', update));
	qty.addEventListener('input', update);
	product.addEventListener('change', update);
	if (window.jQuery && jQuery.fn.select2) {
		jQuery(product).select2({ width: '100%' }).on('change', update);
	}
	update();

	// Scanning chooses the product; scanning the same one again counts 1 more
	const list = [...product.options].filter(o => o.value).map(o => ({ id: o.value, name: o.dataset.name, barcode: o.dataset.barcode, sku: o.dataset.sku }));
	BarcodeScan.pick(list, p => {
		if (product.value === p.id) {
			qty.value = trim((parseFloat(qty.value) || 0) + 1);
		} else {
			product.value = p.id;
			qty.value = 1;
			product.dispatchEvent(new Event('change', { bubbles: true }));
			if (window.jQuery && jQuery.fn.select2) jQuery(product).trigger('change.select2');
		}
		update();
		qty.focus();
	});
})();
</script>
@endpush
@endif
