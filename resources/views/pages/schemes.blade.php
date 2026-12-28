@extends('layouts.app')

@section('title', 'Company Schemes')

@push('styles')
<style>
	.sc-sub { display: block; color: #6b7280; font-size: 12px; }
	.sc-due { color: #b42318; font-weight: 700; }
</style>
@endpush

@section('content')
@php
	$s      = $editing;
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$scope  = old('scope', $s?->scope ?? 'product');
	$totalDue = collect($figures)->sum(fn ($f) => max($f['due'], 0));
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>Company Schemes</h4>
				<h6>A company's offer to the shop: so much per unit (or a %) on what you sell or buy, claimed back from the company</h6>
			</div>
		</div>

		<div class="row g-3 mb-3">
			<div class="col-md-4"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">Companies still owe you</div><h3 class="mb-0 sc-due">{{ $money($totalDue) }}</h3></div></div></div>
			<div class="col-md-4"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">Running schemes</div><h3 class="mb-0">{{ $schemes->filter->isRunning()->count() }}</h3></div></div></div>
			<div class="col-md-4"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">Claims received</div><h3 class="mb-0">{{ $money(collect($figures)->sum('claimed')) }}</h3></div></div></div>
		</div>

		@unless($counterPc)
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ $s ? 'Edit scheme' : 'New scheme' }}</h5>
			<form method="POST" action="{{ $s ? route('schemes.update', $s) : route('schemes.store') }}">
				@csrf
				@if($s) @method('PUT') @endif
				<div class="row g-3">
					<div class="col-lg-3"><label class="form-label">Scheme name <span class="text-danger">*</span></label>
						<input type="text" name="name" maxlength="100" class="form-control" required value="{{ old('name', $s?->name) }}" placeholder="e.g. December tea scheme"></div>
					<div class="col-lg-3"><label class="form-label">Company</label>
						<input type="text" name="company" maxlength="100" class="form-control" value="{{ old('company', $s?->company) }}" placeholder="e.g. Tapal"></div>
					<div class="col-lg-3"><label class="form-label">Claim paid by (supplier)</label>
						<select name="supplier_id" class="form-select"><option value="">— not a supplier —</option>
							@foreach($suppliers as $x)<option value="{{ $x->id }}" @selected((int) old('supplier_id', $s?->supplier_id) === $x->id)>{{ $x->name }}</option>@endforeach
						</select><small class="text-muted">Lets a claim be taken off their account</small></div>
					<div class="col-lg-3"><label class="form-label">On</label>
						<select name="basis" class="form-select">@foreach(\App\Models\CompanyScheme::BASES as $k => $l)<option value="{{ $k }}" @selected(old('basis', $s?->basis ?? 'sale') === $k)>{{ $l }}</option>@endforeach</select></div>

					<div class="col-lg-2"><label class="form-label">For</label>
						<select name="scope" id="sc-scope" class="form-select">@foreach(\App\Models\CompanyScheme::SCOPES as $k => $l)<option value="{{ $k }}" @selected($scope === $k)>{{ $l }}</option>@endforeach</select></div>
					<div class="col-lg-4" data-scope="product"><label class="form-label">Product</label>
						<select name="product_id" class="form-select"><option value="">Choose…</option>@foreach($products as $x)<option value="{{ $x->id }}" @selected((int) old('product_id', $s?->product_id) === $x->id)>{{ $x->name }}</option>@endforeach</select></div>
					<div class="col-lg-4" data-scope="category"><label class="form-label">Category</label>
						<select name="category_id" class="form-select"><option value="">Choose…</option>@include('partials.category-options', ['selected' => old('scope') ? (old('subcategory_id') ? 's' . old('subcategory_id') : old('category_id')) : $s?->categoryChoice()])</select></div>
					<div class="col-lg-4" data-scope="brand"><label class="form-label">Brand</label>
						<select name="brand_id" class="form-select"><option value="">Choose…</option>@foreach($brands as $x)<option value="{{ $x->id }}" @selected((int) old('brand_id', $s?->brand_id) === $x->id)>{{ $x->name }}</option>@endforeach</select></div>
					<div class="col-lg-2"><label class="form-label">Claim</label>
						<select name="claim_type" class="form-select">@foreach(\App\Models\CompanyScheme::CLAIMS as $k => $l)<option value="{{ $k }}" @selected(old('claim_type', $s?->claim_type ?? 'per_unit') === $k)>{{ $l }}</option>@endforeach</select></div>
					<div class="col-lg-2"><label class="form-label">Value <span class="text-danger">*</span></label>
						<input type="number" step="0.01" min="0.01" name="claim_value" class="form-control" required value="{{ old('claim_value', $s ? (float) $s->claim_value : '') }}"></div>
					<div class="col-lg-2"><label class="form-label">From <span class="text-danger">*</span></label>
						<input type="date" name="starts_on" class="form-control" required value="{{ old('starts_on', $s?->starts_on?->toDateString() ?? now()->startOfMonth()->toDateString()) }}"></div>
					<div class="col-lg-2"><label class="form-label">To <span class="text-danger">*</span></label>
						<input type="date" name="ends_on" class="form-control" required value="{{ old('ends_on', $s?->ends_on?->toDateString() ?? now()->endOfMonth()->toDateString()) }}"></div>
					<div class="col-lg-6"><label class="form-label">Note</label>
						<input type="text" name="note" maxlength="500" class="form-control" value="{{ old('note', $s?->note) }}" placeholder="e.g. claim with the sales sheet every month"></div>
					<div class="col-lg-2 d-flex align-items-end"><label class="form-check"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked(old('is_active', $s?->is_active ?? true))> <span class="form-check-label">Switched on</span></label></div>
					<div class="col-lg-2 d-flex align-items-end justify-content-end gap-2">
						@if($s)<a href="{{ route('schemes') }}" class="btn btn-outline-secondary">Cancel</a>@endif
						<button class="btn btn-primary">{{ $s ? 'Save' : 'Save scheme' }}</button>
					</div>
				</div>
			</form>
		</div></div>
		@endunless

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>Scheme</th><th>For</th><th>Claim</th><th>Dates</th><th class="text-end">Qty</th><th class="text-end">Earned</th><th class="text-end">Received</th><th class="text-end">Still due</th><th></th></tr></thead>
				<tbody>
				@forelse($schemes as $x)
					@php $f = $figures[$x->id]; @endphp
					<tr>
						<td>{{ $x->name }}<span class="sc-sub">{{ $x->company }}{{ $x->supplier ? ' · ' . $x->supplier->name : '' }}</span></td>
						<td>{{ $x->scopeText() }}</td>
						<td>{{ $x->claimText($symbol) }}</td>
						<td class="text-nowrap">{{ $x->starts_on->format('d M') }} – {{ $x->ends_on->format('d M Y') }}
							<span class="sc-sub">{{ $x->isRunning() ? 'Running' : ($x->is_active ? ($x->ends_on->lt(today()) ? 'Ended' : 'Not started') : 'Off') }}</span></td>
						<td class="text-end">{{ \App\Models\Product::trimNumber($f['quantity']) }}</td>
						<td class="text-end">{{ $money($f['earned']) }}</td>
						<td class="text-end">{{ $money($f['claimed']) }}</td>
						<td class="text-end {{ $f['due'] > 0 ? 'sc-due' : '' }}">{{ $money($f['due']) }}</td>
						<td class="text-nowrap">
							<a href="{{ route('schemes.show', $x) }}" class="btn btn-sm btn-outline-primary">Open</a>
							@unless($counterPc)<a href="{{ route('schemes', ['edit' => $x->id]) }}" class="btn btn-sm btn-outline-secondary">Edit</a>@endunless
						</td>
					</tr>
				@empty
					<tr><td colspan="9" class="text-center text-muted py-4">No schemes yet.</td></tr>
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
	const scope = document.getElementById('sc-scope');
	if (!scope) return;
	const show = () => document.querySelectorAll('[data-scope]').forEach(el => el.style.display = el.dataset.scope === scope.value ? '' : 'none');
	scope.addEventListener('change', show);
	show();
})();
</script>
@endpush
