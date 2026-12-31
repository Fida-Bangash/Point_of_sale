@extends('layouts.app')

@section('title', 'Purchase ' . $purchase->purchase_no)

@push('styles')
<style>
	.ps-head { display: flex; flex-wrap: wrap; gap: 24px; justify-content: space-between; }
	.ps-sub { color: #6b7280; font-size: 13px; }
	.ps-totals { min-width: 260px; }
	.ps-totals .line { display: flex; justify-content: space-between; gap: 24px; padding: 4px 0; }
	.ps-up { color: #b42318; font-size: 12px; }
	.ps-down { color: #0d7a55; font-size: 12px; }
	.field-note { display: block; margin-top: 4px; color: #6b7280; font-size: 12px; }
	@media print { .page-btn, .alert, .d-print-none { display: none !important; } }
</style>
@endpush

@section('content')
@php
	$symbol   = $shop->currency_symbol ?: 'Rs';
	$money    = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$qty      = fn ($v) => \App\Models\Product::trimNumber($v);
	$returned = (float) $purchase->returns->sum('total');
	$left     = $purchase->items->mapWithKeys(fn ($i) => [$i->id => round((float) $i->quantity - (float) $i->returnItems->sum('quantity'), 3)]);
	$canReturn = $canManage && ! $purchase->voided_at && $left->contains(fn ($q) => $q > 0);
	$returnOld = old('_form') === 'purchase-return';
	// Opened from the expiry list: "return this lot"
	$askItem   = $canReturn && ! $returnOld ? request()->integer('return_item') : 0;
	$askQty    = $askItem && isset($left[$askItem]) ? min((float) request('return_qty'), $left[$askItem]) : null;
	$askReason = $askItem ? (string) request('return_reason', 'expired') : null;
@endphp
<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show" role="alert">
			{{ session('status') }}
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
		</div>
		@endif

		@if($errors->has('purchase') || $errors->has('items') || $errors->has('reason') || (old('_form') !== 'purchase-return' && $errors->any()))
		<div class="alert alert-danger">{{ $errors->first() }}</div>
		@endif

		@if($purchase->voided_at)
		<div class="alert alert-warning">
			@if($purchase->void?->replacement)
			This is an old version. It was corrected, and <a href="{{ route('purchases.show', $purchase->void->replacement) }}"><b>{{ $purchase->void->replacement->purchase_no }}</b></a> took its place.
			@else
			<b>This purchase is cancelled.</b> Its stock and money were taken back, and it is not counted in any report.
			@endif
			<div>{{ $purchase->voided_at->format('d M Y, h:i A') }}{{ $purchase->void?->user ? ', ' . $purchase->void->user->name : '' }}: {{ $purchase->void?->reason }}</div>
		</div>
		@endif

		<div class="page-header">
			<div class="page-title">
				<h4>Purchase {{ $purchase->purchase_no }}</h4>
				<h6>{{ $purchase->purchased_at->format('d M Y, h:i A') }}</h6>
			</div>
			<div class="page-btn d-flex gap-2">
				@if($canCorrect)
				<a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-primary">Edit</a>
				<button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#purchase-cancel">Cancel purchase</button>
				@endif
				@if($canReturn)
				<button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#purchase-return">Return goods</button>
				@endif
				@if($purchase->supplier)
				<a href="{{ route('suppliers.ledger', $purchase->supplier) }}" class="btn btn-outline-primary">Supplier account</a>
				@endif
				<a href="{{ route('purchases') }}" class="btn btn-outline-secondary">All purchases</a>
				<button type="button" class="btn btn-outline-secondary" onclick="window.print()">Print</button>
			</div>
		</div>

		<div class="card"><div class="card-body ps-head">
			<div class="ps-sub">
				<div><strong>{{ $purchase->supplier?->name }}</strong>@if($purchase->supplier?->company) - {{ $purchase->supplier->company }}@endif</div>
				@if($purchase->supplier?->phone)<div>Phone: {{ $purchase->supplier->phone }}</div>@endif
				<div>Supplier's bill no: {{ $purchase->bill_no ?: '-' }}</div>
				<div>Entered by: {{ $purchase->user?->name ?: '-' }}</div>
				@if($purchase->note)<div class="mt-1">Note: {{ $purchase->note }}</div>@endif
			</div>
			<div class="ps-totals">
				<div class="line"><span>Subtotal</span><span>{{ $money($purchase->subtotal) }}</span></div>
				<div class="line"><span>Discount</span><span>- {{ $money($purchase->discount) }}</span></div>
				<div class="line"><strong>Total</strong><strong>{{ $money($purchase->total) }}</strong></div>
				<div class="line"><span>Paid now @if($purchase->account)({{ $purchase->account->name }})@endif</span><span>{{ $money($purchase->paid) }}</span></div>
				<div class="line text-danger"><span>Went on credit</span><span>{{ $money($purchase->due()) }}</span></div>
				@if($returned > 0)
				<div class="line text-success"><span>Goods returned</span><span>- {{ $money($returned) }}</span></div>
				@endif
			</div>
		</div></div>

		<div class="card"><div class="card-body">
			<h5 class="mb-3">Items</h5>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Old rate</th><th class="text-end">Line total</th><th class="text-end">Returned</th></tr></thead>
				<tbody>
				@foreach($purchase->items as $item)
					@php $back = round((float) $item->returnItems->sum('quantity'), 3); $old = $item->previous_cost; @endphp
					<tr>
						<td>
							{{ $item->product_name }}
							@if($item->selling_price !== null)<span class="d-block ps-sub">Selling price set to {{ $money($item->selling_price) }}</span>@endif
							@if($item->expiry_date)<span class="d-block ps-sub {{ $item->expiry_date->lt(today()) ? 'text-danger' : '' }}">Expiry {{ $item->expiry_date->format('d M Y') }}{{ $item->expiry_date->lt(today()) ? ' (expired)' : '' }}</span>@endif
						</td>
						<td class="text-end">{{ $qty($item->quantity) }}</td>
						<td class="text-end">{{ $money($item->unit_cost) }}</td>
						<td class="text-end">
							{{ $old !== null ? $money($old) : '-' }}
							@if($old !== null && (float) $old != (float) $item->unit_cost)
								<span class="d-block {{ (float) $item->unit_cost > (float) $old ? 'ps-up' : 'ps-down' }}">{{ (float) $item->unit_cost > (float) $old ? 'up' : 'down' }} {{ $money(abs((float) $item->unit_cost - (float) $old)) }}</span>
							@endif
						</td>
						<td class="text-end">{{ $money($item->line_total) }}</td>
						<td class="text-end">{{ $back > 0 ? $qty($back) : '-' }}</td>
					</tr>
				@endforeach
				</tbody>
			</table></div>
		</div></div>

		@if($purchase->returns->isNotEmpty())
		<div class="card"><div class="card-body">
			<h5 class="mb-3">Goods returned to the supplier</h5>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>Date</th><th>Return</th><th>Reason</th><th>Items</th><th class="text-end">Value</th><th class="text-end">Money back</th><th>By</th></tr></thead>
				<tbody>
				@foreach($purchase->returns as $ret)
					<tr>
						<td>{{ $ret->returned_at->format('d M Y, h:i A') }}</td>
						<td>{{ $ret->return_no }}@if($ret->note)<span class="d-block ps-sub">{{ $ret->note }}</span>@endif</td>
						<td>{{ $ret->reasonLabel() }}</td>
						<td>{{ $ret->items->map(fn ($i) => $i->product_name . ' × ' . $qty($i->quantity))->implode(', ') }}</td>
						<td class="text-end">{{ $money($ret->total) }}</td>
						<td class="text-end">{{ (float) $ret->refund > 0 ? $money($ret->refund) . ' (' . ($ret->account?->name ?? '-') . ')' : '-' }}</td>
						<td>{{ $ret->user?->name ?: '-' }}</td>
					</tr>
				@endforeach
				</tbody>
			</table></div>
			<small class="text-muted">The value of returned goods comes off what you owe the supplier. Money handed back goes into the account chosen.</small>
		</div></div>
		@endif

		@if($history)
		<div class="card"><div class="card-body">
			<h5 class="mb-3">Corrections</h5>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>When</th><th>By</th><th>What was wrong</th><th>What changed</th><th class="text-end">Old total</th><th>Old version</th></tr></thead>
				<tbody>
				@foreach($history as $h)
					<tr>
						<td>{{ $h['void']->voided_at->format('d M Y, h:i A') }}</td>
						<td>{{ $h['void']->user?->name ?: '-' }}</td>
						<td>{{ $h['void']->reason }}</td>
						<td>@forelse($h['changes'] as $change)<div>{{ $change }}</div>@empty - @endforelse</td>
						<td class="text-end">{{ $money($h['old']->total) }}</td>
						<td><a href="{{ route('purchases.show', $h['old']) }}">{{ $h['old']->purchase_no }}</a></td>
					</tr>
				@endforeach
				</tbody>
			</table></div>
		</div></div>
		@endif

	</div>
</div>

@if($canCorrect)
<div class="modal fade" id="purchase-cancel" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<form method="POST" action="{{ route('purchases.cancel', $purchase) }}">
				@csrf
				<div class="modal-header">
					<h4 class="modal-title">Cancel {{ $purchase->purchase_no }}?</h4>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					<p>For a purchase that should never have been entered, such as a bill entered twice. If only something on it is wrong, use <b>Edit</b>.</p>
					<ul>
						<li>All its goods come out of the stock again.</li>
						<li>{{ $money($purchase->total) }} comes off {{ $purchase->supplier?->name }}'s account.</li>
						@if((float) $purchase->paid > 0)<li>{{ $money($purchase->paid) }} goes back into {{ $purchase->account?->name ?? 'the account' }}, dated today.</li>@endif
					</ul>
					<label class="form-label" for="pv-reason">Why? <span class="text-danger">*</span></label>
					<input type="text" name="reason" id="pv-reason" maxlength="200" required class="form-control" placeholder="e.g. entered twice">
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep it</button>
					<button type="submit" class="btn btn-danger">Cancel purchase</button>
				</div>
			</form>
		</div>
	</div>
</div>
@endif

@if($canReturn)
<div class="modal fade" id="purchase-return" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-lg">
		<div class="modal-content">
			<form method="POST" action="{{ route('purchases.returns.store', $purchase) }}">
				@csrf
				<input type="hidden" name="_form" value="purchase-return">
				<div class="modal-header">
					<h4 class="modal-title">Return goods to {{ $purchase->supplier?->name }}</h4>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
				</div>
				<div class="modal-body">
					@if($returnOld && $errors->any())
					<div class="alert alert-danger">{{ $errors->first() }}</div>
					@endif
					<table class="table">
						<thead><tr><th>Product</th><th class="text-end">Can return</th><th class="text-end">Rate paid</th><th style="width:140px">Return qty</th></tr></thead>
						<tbody>
						@foreach($purchase->items as $item)
							@continue($left[$item->id] <= 0)
							<tr>
								<td>{{ $item->product_name }}</td>
								<td class="text-end">{{ $qty($left[$item->id]) }}</td>
								<td class="text-end">{{ $money($netCost($item)) }}</td>
								<td><input type="number" step="0.001" min="0" max="{{ $left[$item->id] }}" class="form-control pr-qty" data-rate="{{ $netCost($item) }}"
									name="quantities[{{ $item->id }}]" value="{{ old('quantities.' . $item->id, $askItem === $item->id && $askQty > 0 ? $qty($askQty) : null) }}"></td>
							</tr>
						@endforeach
						</tbody>
					</table>
					<div class="d-flex justify-content-between mb-3"><span>Value of goods going back</span><strong id="pr-total">{{ $money(0) }}</strong></div>
					<span class="field-note mb-3">"Rate paid" includes this bill's discount, so the supplier gives back exactly what you paid.</span>
					@if($canPay)
					<div class="row g-3">
						<div class="col-md-6">
							<label class="form-label">Money received back now</label>
							<input type="number" step="0.01" min="0" name="refund" class="form-control" value="{{ old('refund', '0') }}">
							<span class="field-note">Leave 0 if the supplier will just take it off what you owe.</span>
						</div>
						<div class="col-md-6">
							<label class="form-label">Received into</label>
							<select name="money_account_id" class="form-select">
								@foreach($accounts as $acc)
								<option value="{{ $acc->id }}" @selected((int) old('money_account_id') === $acc->id)>{{ $acc->name }}</option>
								@endforeach
							</select>
						</div>
					</div>
					@endif
					<div class="row g-3 mt-0">
						<div class="col-md-5">
							<label class="form-label">Why is it going back? <span class="text-danger">*</span></label>
							<select name="reason" class="form-select" required>
								<option value="">Choose a reason</option>
								@foreach(\App\Models\PurchaseReturn::REASONS as $key => $label)
								<option value="{{ $key }}" @selected(old('reason', $askReason) === $key)>{{ $label }}</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-7">
							<label class="form-label">Note</label>
							<input type="text" name="note" maxlength="500" class="form-control" value="{{ old('note') }}" placeholder="e.g. 3 packets torn, batch 22B">
						</div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
					<button type="submit" class="btn btn-warning">Save return</button>
				</div>
			</form>
		</div>
	</div>
</div>
@endif
@endsection

@push('scripts')
@if($canReturn)
<script>
(function () {
	const symbol = @json($symbol);
	const total = document.getElementById('pr-total');
	const recalc = () => {
		let sum = 0;
		document.querySelectorAll('.pr-qty').forEach(i => { sum += (parseFloat(i.value) || 0) * parseFloat(i.dataset.rate); });
		total.textContent = symbol + ' ' + (Math.round(sum * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	};
	document.querySelectorAll('.pr-qty').forEach(i => i.addEventListener('input', recalc));
	recalc();
	@if(($returnOld && $errors->any()) || $askItem)
	document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('purchase-return')).show());
	@endif
})();
</script>
@endif
@endpush

@push('scripts')
@include('partials.receipt.print-only', ['bill' => 'partials.receipt.bills.purchase'])
@endpush
