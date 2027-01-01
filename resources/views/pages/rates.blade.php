@extends('layouts.app')

@section('title', __('Today\'s Rates'))

@push('styles')
<style>
	.rt-sub { display: block; color: #6b7280; font-size: 12px; }
	.rt-input { max-width: 130px; margin-left: auto; text-align: right; }
	.rt-input.changed { border-color: #b3863a; background: #fff8f1; font-weight: 600; }
	.rt-today { display: inline-block; padding: 1px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; background: #e7f6ec; color: #067647; }
	.rt-margin.neg { color: #b42318; font-weight: 600; }
	.rt-bar { position: sticky; bottom: 0; z-index: 5; background: #fff; border-top: 1px solid #edf0f4; padding: 12px 0; }
</style>
@endpush

@section('content')
@php $money = fn ($v) => number_format((float) $v, 2, '.', ''); @endphp
<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show" role="alert">
			{{ session('status') }}
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
		</div>
		@endif
		@if($errors->any())
		<div class="alert alert-danger">{{ $errors->first() }}</div>
		@endif

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Today\'s Rates') }}</h4>
				<h6>{{ __('Change the rates of many products at once (flour, sugar, ghee ...)') }}</h6>
			</div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('rates.print', request()->only(['category_id', 'q'])) }}" target="_blank" class="btn btn-outline-primary">{{ __('Print rate list') }}</a>
				<a href="{{ route('rates.history') }}" class="btn btn-outline-secondary">{{ __('Rate history') }}</a>
			</div>
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Rates are changed on the office PC. This counter PC can only view them.') }}</div>
		@endif

		<div class="card"><div class="card-body">
			<form method="GET" action="{{ route('rates') }}" class="row g-2 align-items-end">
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
				<div class="col-sm-3">
					<button type="submit" class="btn btn-primary w-100">{{ __('Show') }}</button>
				</div>
			</form>
		</div></div>

		@if($canEdit && $products->isNotEmpty())
		<div class="card"><div class="card-body">
			<h6 class="mb-2">{{ __('Change all the products below together') }}</h6>
			<div class="row g-2 align-items-end">
				<div class="col-sm-3">
					<select id="rt-bulk-col" class="form-select">
						<option value="selling">{{ __('Selling rate') }}</option>
						<option value="purchase">{{ __('Purchase rate') }}</option>
					</select>
				</div>
				<div class="col-sm-3">
					<select id="rt-bulk-way" class="form-select">
						<option value="add">{{ __('Increase by Rs') }}</option>
						<option value="sub">{{ __('Decrease by Rs') }}</option>
						<option value="addp">{{ __('Increase by %') }}</option>
						<option value="subp">{{ __('Decrease by %') }}</option>
					</select>
				</div>
				<div class="col-sm-3"><input type="number" step="0.01" min="0" id="rt-bulk-amount" class="form-control" placeholder="e.g. 10"></div>
				<div class="col-sm-3"><button type="button" id="rt-bulk-apply" class="btn btn-outline-primary w-100">{{ __('Fill in') }}</button></div>
			</div>
			<span class="field-note">{!! __('This only fills the boxes below. Nothing changes until you press <strong>Save rates</strong>.') !!}</span>
		</div></div>
		@endif

		<form method="POST" action="{{ route('rates.update', request()->only(['category_id', 'q'])) }}" id="rt-form">
			@csrf
			<div class="card"><div class="card-body">
				<div class="table-responsive"><table class="table">
					<thead><tr>
						<th>{{ __('Product') }}</th><th>{{ __('Category') }}</th><th class="text-end">{{ __('In stock') }}</th>
						<th class="text-end">{{ __('Purchase rate') }}</th><th class="text-end">{{ __('Selling rate') }}</th><th class="text-end">{{ __('Margin') }}</th>
					</tr></thead>
					<tbody>
					@forelse($products as $p)
						@php
							$oldP = old("rates.{$p->id}.purchase_price", $money($p->purchase_price));
							$oldS = old("rates.{$p->id}.selling_price", $money($p->selling_price));
						@endphp
						<tr class="rt-row">
							<td>
								{{ $p->name }} @if($changedToday->has($p->id))<span class="rt-today">{{ __('changed today') }}</span>@endif
								@if($p->sku)<span class="rt-sub">{{ $p->sku }}</span>@endif
							</td>
							<td>{{ $p->categoryLabel() }}</td>
							<td class="text-end">{{ $p->qty() }} {{ $p->unit?->short_name }}</td>
							@if($canEdit)
							<td class="text-end"><input type="number" step="0.01" min="0" class="form-control rt-input rt-purchase" name="rates[{{ $p->id }}][purchase_price]" value="{{ $oldP }}" data-orig="{{ $money($p->purchase_price) }}"></td>
							<td class="text-end"><input type="number" step="0.01" min="0" class="form-control rt-input rt-selling" name="rates[{{ $p->id }}][selling_price]" value="{{ $oldS }}" data-orig="{{ $money($p->selling_price) }}"></td>
							@else
							<td class="text-end">{{ $shop->money($p->purchase_price) }}</td>
							<td class="text-end">{{ $shop->money($p->selling_price) }}</td>
							@endif
							@php $sp = (float) $p->selling_price; @endphp
							<td class="text-end rt-margin {{ $sp < (float) $p->purchase_price ? 'neg' : '' }}">{{ $sp > 0 ? number_format(($sp - (float) $p->purchase_price) / $sp * 100, 1) . '%' : '-' }}</td>
						</tr>
					@empty
						<tr><td colspan="6" class="text-center text-muted">{{ __('No products match.') }}</td></tr>
					@endforelse
					</tbody>
				</table></div>
				@if($canEdit && $products->isNotEmpty())
				<div class="rt-bar d-flex justify-content-between align-items-center">
					<span id="rt-count" class="text-muted">{{ __('No rate changed yet.') }}</span>
					<div class="d-flex gap-2">
						<button type="button" id="rt-reset" class="btn btn-outline-secondary">{{ __('Undo changes') }}</button>
						<button type="submit" class="btn btn-primary">{{ __('Save rates') }}</button>
					</div>
				</div>
				@endif
			</div></div>
		</form>

		<div class="card"><div class="card-body">
			<div class="d-flex justify-content-between mb-2"><h5 class="mb-0">{{ __('Latest rate changes') }}</h5><a href="{{ route('rates.history') }}">{{ __('See all') }}</a></div>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('When') }}</th><th>{{ __('Product') }}</th><th class="text-end">{{ __('Purchase rate') }}</th><th class="text-end">{{ __('Selling rate') }}</th><th>{{ __('From') }}</th><th>{{ __('By') }}</th></tr></thead>
				<tbody>
				@forelse($history as $h)
					@include('partials.rate-change-row', ['h' => $h])
				@empty
					<tr><td colspan="6" class="text-center text-muted">{{ __('No rate has been changed yet.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
		</div></div>

	</div>
</div>
@endsection

@if($canEdit)
@push('scripts')
<script>
(function () {
	const rows   = [...document.querySelectorAll('.rt-row')];
	const count  = document.getElementById('rt-count');
	const num    = (v) => { const n = parseFloat(v); return isNaN(n) ? 0 : n; };
	let dirty = false;

	const refresh = () => {
		let changed = 0;
		rows.forEach(r => {
			const p = r.querySelector('.rt-purchase'), s = r.querySelector('.rt-selling'), m = r.querySelector('.rt-margin');
			let rowChanged = false;
			[p, s].forEach(i => {
				const c = num(i.value).toFixed(2) !== num(i.dataset.orig).toFixed(2);
				i.classList.toggle('changed', c);
				rowChanged = rowChanged || c;
			});
			if (rowChanged) changed++;
			const pp = num(p.value), sp = num(s.value);
			m.textContent = sp > 0 ? ((sp - pp) / sp * 100).toFixed(1) + '%' : '-';
			m.classList.toggle('neg', sp < pp);
		});
		dirty = changed > 0;
		if (count) count.textContent = changed === 0 ? __('No rate changed yet.') : (changed === 1 ? __('1 product changed: press Save rates.') : __(':count products changed: press Save rates.', { count: changed }));
	};

	document.addEventListener('input', (e) => { if (e.target.classList.contains('rt-input')) refresh(); });

	const apply = document.getElementById('rt-bulk-apply');
	if (apply) apply.addEventListener('click', () => {
		const col = document.getElementById('rt-bulk-col').value;
		const way = document.getElementById('rt-bulk-way').value;
		const amt = num(document.getElementById('rt-bulk-amount').value);
		if (amt <= 0) { posAlert(__('Enter an amount above 0.')); return; }
		rows.forEach(r => {
			const i = r.querySelector(col === 'selling' ? '.rt-selling' : '.rt-purchase');
			let v = num(i.value);
			if (way === 'add') v += amt;
			if (way === 'sub') v -= amt;
			if (way === 'addp') v += v * amt / 100;
			if (way === 'subp') v -= v * amt / 100;
			i.value = Math.max(0, Math.round(v * 100) / 100).toFixed(2);
		});
		refresh();
	});

	const reset = document.getElementById('rt-reset');
	if (reset) reset.addEventListener('click', () => {
		rows.forEach(r => r.querySelectorAll('.rt-input').forEach(i => { i.value = i.dataset.orig; }));
		refresh();
	});

	// Send only the rows that changed, so a long list stays light.
	document.getElementById('rt-form').addEventListener('submit', (e) => {
		rows.forEach(r => {
			const changed = [...r.querySelectorAll('.rt-input')].some(i => i.classList.contains('changed'));
			r.querySelectorAll('.rt-input').forEach(i => { i.disabled = !changed; });
		});
		dirty = false;
		if (!rows.some(r => !r.querySelector('.rt-input').disabled)) {
			e.preventDefault();
			rows.forEach(r => r.querySelectorAll('.rt-input').forEach(i => { i.disabled = false; }));
			posAlert(__('No rate was changed.'));
		}
	});

	// Leaving with unsaved rates: ask in our own window. (The desktop app shows no browser question: the click just did nothing.)
	document.addEventListener('click', async (e) => {
		const link = e.target.closest('a[href]');
		if (!dirty || !link || e.defaultPrevented || e.ctrlKey || link.target === '_blank' || /^(#|javascript:)/.test(link.getAttribute('href'))) return;
		e.preventDefault();
		if (await posConfirm(__('Leave without saving? The rates you changed will be lost.'), { ok: __('Leave') })) { dirty = false; location.href = link.href; }
	});
	refresh();
})();
</script>
@endpush
@endif
