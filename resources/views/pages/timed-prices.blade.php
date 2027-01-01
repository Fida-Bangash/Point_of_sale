@extends('layouts.app')

@section('title', __('Timed Prices'))

@push('styles')
<style>
	.tp-pill { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
	.tp-now { background: #e8f1fd; color: #175cd3; }
	.tp-on { background: #e7f6ec; color: #067647; }
	.tp-off { background: #f3f4f6; color: #6b7280; }
	.tp-sub { display: block; color: #6b7280; font-size: 12px; }
	.tp-days label { margin-right: 10px; font-weight: 500; }
</style>
@endpush

@section('content')
@php
	$rule   = $editing;
	$scope  = old('scope', $rule?->scope ?? 'product');
	$mode   = old('mode', $rule?->mode ?? 'fixed');
	$days   = array_map('intval', (array) old('days', $rule?->dayList() ?? []));
	$symbol = $shop->currency_symbol ?: 'Rs';
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Timed Prices') }}</h4>
				<h6>{{ __('A different rate at certain hours or days: happy hour, night rate, weekend rate') }}</h6>
			</div>
			<div class="page-btn"><a href="{{ route('discounts') }}" class="btn btn-outline-secondary">{{ __('Discount offers') }}</a></div>
		</div>

		<div class="alert alert-light border small mb-3">
			{{ __('While a timed price runs, the POS sells at that rate instead of the normal selling price (offers and discounts still come off it). If two run at once, the one for the product wins over a sub category, that one over its category, and a category over all products. The POS checks the time again every 2 minutes and when the bill is saved.') }}
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Timed prices are made on the office PC. This counter PC receives them through sync.') }}</div>
		@else
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ $rule ? __('Edit timed price') : __('New timed price') }}</h5>
			<form method="POST" action="{{ $rule ? route('timed-prices.update', $rule) : route('timed-prices.store') }}">
				@csrf
				@if($rule) @method('PUT') @endif
				<div class="row g-3">
					<div class="col-lg-3">
						<label class="form-label">{{ __('Name') }} <span class="text-danger">*</span></label>
						<input type="text" name="name" maxlength="100" class="form-control" required value="{{ old('name', $rule?->name) }}" placeholder="{{ __('e.g. Happy hour') }}">
					</div>
					<div class="col-lg-2">
						<label class="form-label">{{ __('For') }}</label>
						<select name="scope" id="tp-scope" class="form-select">
							@foreach(array_map('__', \App\Models\TimedPrice::SCOPES) as $k => $label)<option value="{{ $k }}" @selected($scope === $k)>{{ $label }}</option>@endforeach
						</select>
					</div>
					<div class="col-lg-3" data-scope="product">
						<label class="form-label">{{ __('Product') }}</label>
						<select name="product_id" class="form-select">
							<option value="">{{ __('Choose…') }}</option>
							@foreach($products as $p)<option value="{{ $p->id }}" @selected((int) old('product_id', $rule?->product_id) === $p->id)>{{ $p->name }} — {{ $symbol }} {{ number_format((float) $p->selling_price, 2) }}</option>@endforeach
						</select>
					</div>
					<div class="col-lg-3" data-scope="category">
						<label class="form-label">{{ __('Category') }}</label>
						<select name="category_id" class="form-select">
							<option value="">{{ __('Choose…') }}</option>
							@include('partials.category-options', ['selected' => old('scope') ? (old('subcategory_id') ? 's' . old('subcategory_id') : old('category_id')) : $rule?->categoryChoice()])
						</select>
					</div>
					<div class="col-lg-2">
						<label class="form-label">{{ __('Rate') }}</label>
						<select name="mode" class="form-select">
							@foreach(array_map('__', \App\Models\TimedPrice::MODES) as $k => $label)<option value="{{ $k }}" @selected($mode === $k)>{{ $label }}</option>@endforeach
						</select>
					</div>
					<div class="col-lg-2">
						<label class="form-label">{{ __('Value') }} <span class="text-danger">*</span></label>
						<input type="number" step="0.01" name="value" class="form-control" required value="{{ old('value', $rule ? (float) $rule->value : '') }}">
						<small class="text-muted">{{ __('Price, or % like -20 / 10') }}</small>
					</div>
					<div class="col-12 tp-days">
						<label class="form-label d-block">{{ __('Days') }} <small class="text-muted">{{ __('(none ticked = every day)') }}</small></label>
						@foreach(array_map('__', \App\Models\TimedPrice::DAYS) as $n => $label)
						<label><input type="checkbox" class="form-check-input" name="days[]" value="{{ $n }}" @checked(in_array($n, $days, true))> {{ $label }}</label>
						@endforeach
					</div>
					<div class="col-6 col-lg-3">
						<label class="form-label">{{ __('From time') }}</label>
						<input type="time" name="start_time" class="form-control" value="{{ old('start_time', $rule?->start_time) }}">
					</div>
					<div class="col-6 col-lg-3">
						<label class="form-label">{{ __('To time') }}</label>
						<input type="time" name="end_time" class="form-control" value="{{ old('end_time', $rule?->end_time) }}">
						<small class="text-muted">{{ __('May cross midnight') }}</small>
					</div>
					<div class="col-6 col-lg-3">
						<label class="form-label" for="tp-starts-on">{{ __('First day') }} <small class="text-muted">{{ __('(optional)') }}</small></label>
						<input type="date" name="starts_on" id="tp-starts-on" class="form-control" value="{{ old('starts_on', $rule?->starts_on?->toDateString()) }}">
					</div>
					<div class="col-6 col-lg-3">
						<label class="form-label" for="tp-ends-on">{{ __('Last day') }} <small class="text-muted">{{ __('(optional)') }}</small></label>
						<input type="date" name="ends_on" id="tp-ends-on" class="form-control" value="{{ old('ends_on', $rule?->ends_on?->toDateString()) }}">
					</div>
					<div class="col-12 d-flex justify-content-between align-items-center">
						<label class="form-check"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked(old('is_active', $rule?->is_active ?? true))> <span class="form-check-label">{{ __('Switched on') }}</span></label>
						<div>
							@if($rule)<a href="{{ route('timed-prices') }}" class="btn btn-outline-secondary me-2">{{ __('Cancel') }}</a>@endif
							<button class="btn btn-primary">{{ $rule ? __('Save changes') : __('Save timed price') }}</button>
						</div>
					</div>
				</div>
			</form>
		</div></div>
		@endif

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('Name') }}</th><th>{{ __('For') }}</th><th>{{ __('Rate') }}</th><th>{{ __('When') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
				<tbody>
				@forelse($rules as $r)
					<tr>
						<td>{{ $r->name }}</td>
						<td>{{ match ($r->scope) { 'product' => $r->product?->name ?? '(' . __('deleted product') . ')', 'category' => __('Category') . ': ' . $r->categoryLabel(), default => __('All products') } }}
							@if($r->scope === 'product' && $r->product)<span class="tp-sub">{{ __('Normal :value :selling_price', ['value' => $symbol, 'selling_price' => number_format((float) $r->product->selling_price, 2)]) }}</span>@endif</td>
						<td>{{ $r->valueText($symbol) }}</td>
						<td>{{ $r->whenText() }}
							@if($r->starts_on || $r->ends_on)<span class="tp-sub">{{ __(':starts_on to :ends_on', ['starts_on' => $r->starts_on?->translatedFormat('d M Y') ?? '…', 'ends_on' => $r->ends_on?->translatedFormat('d M Y') ?? '…']) }}</span>@endif</td>
						<td>
							@if(in_array($r->id, $runningNow, true))<span class="tp-pill tp-now">{{ __('Running now') }}</span>
							@elseif($r->is_active)<span class="tp-pill tp-on">{{ __('On') }}</span>
							@else<span class="tp-pill tp-off">{{ __('Off') }}</span>@endif
						</td>
						<td class="text-nowrap text-end">
							@unless($counterPc)
							<a href="{{ route('timed-prices', ['edit' => $r->id]) }}" class="btn btn-sm btn-outline-primary">{{ __('Edit') }}</a>
							<form method="POST" action="{{ route('timed-prices.toggle', $r) }}" class="d-inline">@csrf
								<button class="btn btn-sm btn-outline-secondary">{{ $r->is_active ? __('Switch off') : __('Switch on') }}</button></form>
							<form method="POST" action="{{ route('timed-prices.destroy', $r) }}" class="d-inline" data-confirm="{{ __('Delete this timed price?') }}">@csrf @method('DELETE')
								<button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button></form>
							@endunless
						</td>
					</tr>
				@empty
					<tr><td colspan="6" class="text-center text-muted py-4">{{ __('No timed prices yet.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
		</div></div>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const scope = document.getElementById('tp-scope');
	if (!scope) return;
	const show = () => document.querySelectorAll('[data-scope]').forEach(el => el.style.display = el.dataset.scope === scope.value ? '' : 'none');
	scope.addEventListener('change', show);
	show();
})();
</script>
@endpush
