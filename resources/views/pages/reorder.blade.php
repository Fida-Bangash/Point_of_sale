@extends('layouts.app')

@section('title', __('What to Order'))

@push('styles')
<style>
	.ro-table td { vertical-align: middle; }
	.ro-sub { display: block; color: #6b7280; font-size: 12px; }
	.ro-why { display: inline-block; padding: 2px 9px; border-radius: 20px; font-size: 12px; font-weight: 600; white-space: nowrap; }
	.ro-why.out { background: #fde8e8; color: #b42318; }
	.ro-why.low { background: #fff4e5; color: #b54708; }
	.ro-why.soon { background: #e8f1fd; color: #175cd3; }
	.ro-why.asked { background: #f1e8fd; color: #6941c6; }
	.ro-table input[type=number] { width: 100px; }
</style>
@endpush

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$qty    = fn ($v) => \App\Models\Product::trimNumber($v);
	$why    = ['out' => __('Out of stock'), 'low' => __('Low stock'), 'soon' => __('Runs out soon'), 'asked' => __('Staff asked')];
	$count  = $rows->countBy('reason');
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('What to Order') }}</h4>
				<h6>{{ __('Products that are out, low, running out at the pace they sell, or that staff asked for') }}</h6>
			</div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('purchase-orders') }}" class="btn btn-outline-secondary">{{ __('Purchase orders') }}</a>
				<button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
			</div>
		</div>

		<div class="row g-3 mb-3">
			@foreach($why as $k => $label)
			<div class="col-6 col-md-3"><div class="card mb-0"><div class="card-body py-3"><span class="ro-why {{ $k }}">{{ $label }}</span><h3 class="mt-2 mb-0">{{ $count[$k] ?? 0 }}</h3></div></div></div>
			@endforeach
		</div>

		<div class="card"><div class="card-body">
			<form method="GET" class="row g-2 align-items-center">
				<div class="col-auto"><label class="form-label mb-0">{{ __('Order enough for') }}</label></div>
				<div class="col-auto"><select name="cover" class="form-select" onchange="this.form.submit()" aria-label="{{ __('Days') }}">
					@foreach([7, 14, 30, 60] as $d)<option value="{{ $d }}" @selected($cover === $d)>{{ __(':value days of sales', ['value' => $d]) }}</option>@endforeach
				</select></div>
				<div class="col-auto form-check ms-2">
					<input type="hidden" name="soon" value="0">
					<input type="checkbox" class="form-check-input" id="ro-soon" name="soon" value="1" @checked($soon) onchange="this.form.submit()">
					<label class="form-check-label" for="ro-soon">{{ __('Also show what will run out soon') }}</label>
				</div>
			</form>
			<small class="text-muted d-block mt-2">{{ __('The suggested quantity covers the chosen days at the pace of the last 30 days of sales, plus the alert level, less what is in stock and what is already on order. Change it as you like.') }}</small>
		</div></div>

		<form method="POST" action="{{ route('purchase-orders.from-reorder') }}">
			@csrf
			<div class="card"><div class="card-body">
				<div class="table-responsive"><table class="table ro-table">
					<thead><tr>
						@if($canManage)<th style="width:30px"><input type="checkbox" class="form-check-input" id="ro-all" aria-label="{{ __('Tick all') }}"></th>@endif
						<th>{{ __('Product') }}</th><th>{{ __('Why') }}</th><th class="text-end">{{ __('In stock') }}</th><th class="text-end">{{ __('Sold (30 days)') }}</th>
						<th class="text-end">{{ __('On order') }}</th><th>{{ __('Order qty') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Rate') }}</th>
					</tr></thead>
					<tbody>
					@forelse($rows as $r)
						@php $p = $r->product; $old = old('rows.' . $p->id, []); @endphp
						<tr>
							@if($canManage)<td><input type="checkbox" class="form-check-input ro-pick" name="rows[{{ $p->id }}][pick]" value="1" @checked(! empty($old['pick']))></td>@endif
							<td>{{ $p->name }}<span class="ro-sub">{{ $p->sku ?: $p->barcode }}</span></td>
							<td><span class="ro-why {{ $r->reason }}">{{ $why[$r->reason] }}</span>
								@if($r->days_left !== null && $r->reason !== 'out')<span class="ro-sub">{{ __('~:days_left day(s) left', ['days_left' => $r->days_left]) }}</span>@endif
								@if($r->requests)<span class="ro-sub">{{ __(':requests request(s)', ['requests' => $r->requests]) }}</span>@endif</td>
							<td class="text-end {{ $r->stock <= 0 ? 'text-danger fw-bold' : '' }}">{{ $qty($r->stock) }} <span class="ro-sub">{{ __('alert :alert', ['alert' => $qty($r->alert)]) }}</span></td>
							<td class="text-end">{{ $qty($r->sold) }}<span class="ro-sub">{{ __(':per_day/day', ['per_day' => $r->per_day]) }}</span></td>
							<td class="text-end">{{ $r->on_order > 0 ? $qty($r->on_order) : '-' }}</td>
							@if($canManage)
							<td><input type="number" step="0.001" min="0" class="form-control form-control-sm" name="rows[{{ $p->id }}][quantity]" value="{{ $old['quantity'] ?? $r->suggest }}"></td>
							<td><select name="rows[{{ $p->id }}][supplier_id]" class="form-select form-select-sm" style="min-width:150px" aria-label="{{ __('Supplier') }}">
								<option value="">{{ __('Choose…') }}</option>
								@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) ($old['supplier_id'] ?? $r->supplier_id) === $s->id)>{{ $s->name }}</option>@endforeach
							</select></td>
							<td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="rows[{{ $p->id }}][unit_cost]" value="{{ $old['unit_cost'] ?? $r->last_cost }}"></td>
							@else
							<td>{{ $qty($r->suggest) }}</td>
							<td>{{ $suppliers->firstWhere('id', $r->supplier_id)?->name ?? '-' }}</td>
							<td>{{ $money($r->last_cost) }}</td>
							@endif
						</tr>
					@empty
						<tr><td colspan="9" class="text-center text-muted py-4">{{ __('Nothing to order right now. Every product is above its alert level.') }}</td></tr>
					@endforelse
					</tbody>
				</table></div>

				@if($canManage && $rows->isNotEmpty())
				<div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
					<small class="text-muted">{{ __('Ticked products become one purchase order per supplier. Staff requests for them are marked "Ordered".') }}</small>
					<button class="btn btn-primary">{{ __('Make purchase order(s)') }}</button>
				</div>
				@endif
			</div></div>
		</form>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const all = document.getElementById('ro-all');
	if (all) all.addEventListener('change', () => document.querySelectorAll('.ro-pick').forEach(b => b.checked = all.checked));
})();
</script>
@endpush
