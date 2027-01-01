@extends('layouts.app')

@section('title', __('Discounts'))

@push('styles')
<style>
	.dc-pill { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
	.dc-on { background: #e7f6ec; color: #067647; }
	.dc-off { background: #f3f4f6; color: #6b7280; }
	.dc-wait { background: #fff4e5; color: #b54708; }
	.dc-sub { display: block; color: #6b7280; font-size: 12px; }
</style>
@endpush

@section('content')
@php
	$rule   = $editing;
	$scope  = old('scope', $rule?->scope ?? 'all');
	$type   = old('type', $rule?->type ?? 'percent');
	$num    = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
	$today  = now()->startOfDay();
@endphp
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
				<h4>{{ __('Discounts') }}</h4>
				<h6>{{ __('Offers the POS gives by itself, and regular customers\' own discount') }}</h6>
			</div>
		</div>

		<div class="alert alert-light border small mb-3">
			{!! __('<b>How a bill is worked out:</b> 1. each line gets its best running offer (offers never add up on one line), 2. a registered customer\'s own discount % comes off what is left, 3. the cashier\'s extra discount, 4. tax. Quotations keep their agreed prices: no offers are added when one becomes a bill.') !!}
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Offers are made on the office PC. This counter PC receives them through sync and only shows them here.') }}</div>
		@else
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ $rule ? __('Edit offer') : __('New offer') }}</h5>
			<form method="POST" action="{{ $rule ? route('discounts.update', $rule) : route('discounts.store') }}" id="dc-form">
				@csrf
				@if($rule) @method('PUT') @endif
				<div class="row g-3">
					<div class="col-lg-4">
						<label class="form-label">{{ __('Offer name') }} <span class="text-danger">*</span></label>
						<input type="text" name="name" maxlength="100" class="form-control" required value="{{ old('name', $rule?->name) }}" placeholder="{{ __('e.g. Ramzan offer') }}">
					</div>
					<div class="col-lg-2">
						<label class="form-label">{{ __('Discount') }}</label>
						<select name="type" id="dc-type" class="form-select">
							<option value="percent" @selected($type === 'percent')>{{ __('% of the price') }}</option>
							<option value="amount" @selected($type === 'amount')>{{ __('Rs off each unit') }}</option>
						</select>
					</div>
					<div class="col-lg-2">
						<label class="form-label" id="dc-value-label">{{ __('Value') }} <span class="text-danger">*</span></label>
						<input type="number" name="value" min="0.01" step="0.01" class="form-control" required value="{{ old('value', $rule ? (float) $rule->value : '') }}">
					</div>
					<div class="col-lg-4">
						<label class="form-label">{{ __('Applies to') }}</label>
						<select name="scope" id="dc-scope" class="form-select">
							@foreach(array_map('__', \App\Models\DiscountRule::SCOPES) as $k => $label)
							<option value="{{ $k }}" @selected($scope === $k)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-lg-4" id="dc-cat-box">
						<label class="form-label">{{ __('Category') }} <span class="text-danger">*</span></label>
						<select name="category_id" class="form-select">
							<option value="">{{ __('Choose a category') }}</option>
							@include('partials.category-options', ['selected' => old('scope') ? (old('subcategory_id') ? 's' . old('subcategory_id') : old('category_id')) : $rule?->categoryChoice()])
						</select>
					</div>
					<div class="col-lg-4" id="dc-prod-box">
						<label class="form-label">{{ __('Product') }} <span class="text-danger">*</span></label>
						<select name="product_id" id="dc-product" class="form-select">
							<option value="">{{ __('Choose a product') }}</option>
							@foreach($products as $p)
							<option value="{{ $p->id }}" @selected((int) old('product_id', $rule?->product_id) === $p->id)>{{ $p->name }}{{ $p->sku ? ' (' . $p->sku . ')' : '' }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-lg-2">
						<label class="form-label">{{ __('From quantity') }}</label>
						<input type="number" name="min_quantity" min="0" step="0.001" class="form-control" value="{{ old('min_quantity', $rule && (float) $rule->min_quantity > 0 ? $num($rule->min_quantity) : '') }}" placeholder="{{ __('Any') }}">
					</div>
					<div class="col-lg-2">
						<label class="form-label">{{ __('First day') }}</label>
						<input type="date" name="starts_on" class="form-control" value="{{ old('starts_on', $rule?->starts_on?->toDateString()) }}">
					</div>
					<div class="col-lg-2">
						<label class="form-label">{{ __('Last day') }}</label>
						<input type="date" name="ends_on" class="form-control" value="{{ old('ends_on', $rule?->ends_on?->toDateString()) }}">
					</div>
					<div class="col-lg-2 d-flex align-items-end">
						<div class="form-check mb-2">
							<input type="hidden" name="is_active" value="0">
							<input class="form-check-input" type="checkbox" name="is_active" value="1" id="dc-active" @checked(old('is_active', $rule ? (int) $rule->is_active : 1))>
							<label class="form-check-label" for="dc-active">{{ __('Switched on') }}</label>
						</div>
					</div>
					<div class="col-lg-2 d-flex align-items-end gap-2">
						<button type="submit" class="btn btn-primary w-100">{{ $rule ? __('Update') : __('Save offer') }}</button>
						@if($rule)<a href="{{ route('discounts') }}" class="btn btn-light">{{ __('Cancel') }}</a>@endif
					</div>
				</div>
				<small class="text-muted d-block mt-2">{{ __('Leave the days empty for an offer with no end. "From quantity" e.g. 5 means the line must have at least 5.') }}</small>
			</form>
		</div></div>
		@endif

		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ __('Offers') }}</h5>
			<div class="table-responsive">
				<table class="table mb-0">
					<thead><tr><th>{{ __('Offer') }}</th><th>{{ __('Discount') }}</th><th>{{ __('Applies to') }}</th><th>{{ __('From qty') }}</th><th>{{ __('Days') }}</th><th>{{ __('Status') }}</th>@unless($counterPc)<th class="text-end">{{ __('Actions') }}</th>@endunless</tr></thead>
					<tbody>
					@forelse($rules as $r)
						@php
							$state = ! $r->is_active ? ['off', __('Switched off')]
								: ($r->starts_on && $r->starts_on->gt($today) ? ['wait', __('Starts :starts_on', ['starts_on' => $r->starts_on->translatedFormat('d M')])]
								: ($r->ends_on && $r->ends_on->lt($today) ? ['off', __('Ended')] : ['on', __('Running')]));
						@endphp
						<tr>
							<td><b>{{ $r->name }}</b></td>
							<td>{{ $r->label() }}</td>
							<td>
								@if($r->scope === 'category'){{ $r->categoryLabel(__('Deleted category')) }}<span class="dc-sub">{{ __('category') }}</span>
								@elseif($r->scope === 'product'){{ $r->product?->name ?? __('Deleted product') }}<span class="dc-sub">{{ __('product') }}</span>
								@else {{ __('Every product') }} @endif
							</td>
							<td>{{ (float) $r->min_quantity > 0 ? $num($r->min_quantity) : __('Any') }}</td>
							<td>{{ $r->starts_on?->translatedFormat('d M Y') ?? __('Any day') }} – {{ $r->ends_on?->translatedFormat('d M Y') ?? __('no end') }}</td>
							<td><span class="dc-pill dc-{{ $state[0] }}">{{ $state[1] }}</span></td>
							@unless($counterPc)
							<td class="text-end text-nowrap">
								<a href="{{ route('discounts', ['edit' => $r->id]) }}" class="btn btn-sm btn-light">{{ __('Edit') }}</a>
								<form method="POST" action="{{ route('discounts.toggle', $r) }}" class="d-inline">@csrf
									<button class="btn btn-sm btn-light">{{ $r->is_active ? __('Switch off') : __('Switch on') }}</button></form>
								<form method="POST" action="{{ route('discounts.destroy', $r) }}" class="d-inline" data-confirm="{{ __('Delete this offer? Old bills keep their discount.') }}">@csrf @method('DELETE')
									<button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button></form>
							</td>
							@endunless
						</tr>
					@empty
						<tr><td colspan="7" class="text-center text-muted py-4">{{ __('No offers yet.') }}</td></tr>
					@endforelse
					</tbody>
				</table>
			</div>
		</div></div>

		<div class="card"><div class="card-body">
			<h5 class="mb-1">{{ __('Customer discounts') }}</h5>
			<p class="text-muted small">{{ __('A regular customer gets this % off every bill when the cashier selects them on the POS.') }}</p>
			@unless($counterPc)
			<form method="POST" action="{{ route('discounts.customer') }}" class="row g-2 align-items-end mb-3" id="dc-customer-form">
				@csrf
				<div class="col-md-5">
					<label class="form-label">{{ __('Customer') }}</label>
					<select name="customer_id" id="dc-customer" class="form-select" required>
						<option value="">{{ __('Choose a customer') }}</option>
						@foreach($allCustomers as $c)
						<option value="{{ $c->id }}" data-pct="{{ (float) $c->discount_percent }}">{{ $c->name }} · {{ $c->phone }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-2">
					<label class="form-label">{{ __('Discount %') }}</label>
					<input type="number" name="discount_percent" id="dc-customer-pct" min="0" max="100" step="0.01" class="form-control" required>
				</div>
				<div class="col-md-3 d-flex gap-2">
					<button type="submit" class="btn btn-primary flex-fill" id="dc-customer-save">{{ __('Save') }}</button>
					<button type="button" class="btn btn-light" id="dc-customer-cancel" hidden>{{ __('Cancel') }}</button>
				</div>
			</form>
			@endunless
			<div class="table-responsive">
				<table class="table mb-0">
					<thead><tr><th>{{ __('Customer') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Discount') }}</th>@unless($counterPc)<th class="text-end">{{ __('Actions') }}</th>@endunless</tr></thead>
					<tbody>
					@forelse($customers as $c)
						<tr>
							<td>{{ $c->name }}</td><td>{{ $c->phone }}</td><td><span class="dc-pill dc-on">{{ __(':discount_text off', ['discount_text' => $c->discountText()]) }}</span></td>
							@unless($counterPc)
							<td class="text-end text-nowrap">
								<button type="button" class="btn btn-sm btn-light dc-customer-edit" data-id="{{ $c->id }}">{{ __('Edit') }}</button>
								<form method="POST" action="{{ route('discounts.customer') }}" class="d-inline" data-confirm="{{ __('Remove the discount of :name? The customer and old bills stay as they are.', ['name' => $c->name]) }}">@csrf
									<input type="hidden" name="customer_id" value="{{ $c->id }}"><input type="hidden" name="discount_percent" value="0">
									<button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button></form>
							</td>
							@endunless
						</tr>
					@empty
						<tr><td colspan="4" class="text-center text-muted py-4">{{ __('No customer has a discount yet.') }}</td></tr>
					@endforelse
					</tbody>
				</table>
			</div>
		</div></div>
	</div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/plugins/select2/js/select2.min.js') }}"></script>
<script>
(function () {
	const scope = document.getElementById('dc-scope');
	const type = document.getElementById('dc-type');
	function show() {
		if (!scope) return;
		document.getElementById('dc-cat-box').style.display = scope.value === 'category' ? '' : 'none';
		document.getElementById('dc-prod-box').style.display = scope.value === 'product' ? '' : 'none';
		document.getElementById('dc-value-label').firstChild.textContent = type.value === 'percent' ? __('Value (%)') + ' ' : __('Rs off each') + ' ';
	}
	if (scope) { scope.addEventListener('change', show); type.addEventListener('change', show); show(); }

	const cust = document.getElementById('dc-customer');
	if (!cust) return;
	const pct = document.getElementById('dc-customer-pct');
	const fill = () => { const o = cust.selectedOptions[0]; pct.value = o && o.value ? o.dataset.pct : ''; };
	if (window.jQuery && jQuery.fn.select2) {
		jQuery(cust).select2({ width: '100%' }).on('change', fill);
		if (document.getElementById('dc-product')) jQuery('#dc-product').select2({ width: '100%' });
	} else {
		cust.addEventListener('change', fill);
	}

	// Edit in the table: the customer comes up in the form above, ready for a new %
	const cancel = document.getElementById('dc-customer-cancel');
	function choose(id) {
		cust.value = id;
		cust.dispatchEvent(new Event('change', { bubbles: true }));
		if (window.jQuery && jQuery.fn.select2) jQuery(cust).trigger('change');
		fill();
		document.getElementById('dc-customer-save').textContent = id ? __('Update') : __('Save');
		cancel.hidden = !id;
	}
	document.querySelectorAll('.dc-customer-edit').forEach(b => b.addEventListener('click', () => {
		choose(b.dataset.id);
		document.getElementById('dc-customer-form').scrollIntoView({ block: 'center' });
		pct.focus({ preventScroll: true });
		pct.select();
	}));
	cancel.addEventListener('click', () => choose(''));
})();
</script>
@endpush
