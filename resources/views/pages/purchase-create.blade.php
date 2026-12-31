@extends('layouts.app')

@section('title', isset($purchase) ? 'Edit purchase ' . $purchase->purchase_no : 'New purchase')

@push('styles')
<style>
	.pc-table td { vertical-align: middle; }
	.pc-table input { min-width: 70px; }
	.pc-table th, .pc-table td { padding-left: 6px; padding-right: 6px; }
	.pc-name small { display: block; color: #6b7280; font-size: 12px; }
	.pc-totals { max-width: 380px; margin-left: auto; }
	.pc-totals .row-line { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px dashed #edf0f4; }
	.pc-totals .row-line strong { font-size: 18px; }
	.field-note { display: block; margin-top: 4px; color: #6b7280; font-size: 12px; }
	.pc-up { color: #b42318; font-size: 12px; }
	.pc-down { color: #0d7a55; font-size: 12px; }
</style>
@endpush

@section('content')
@php
	$editing  = $purchase ?? null;
	$symbol   = $shop->currency_symbol ?: 'Rs';
	$oldItems = collect(old('items', $orderItems ?? []))->filter(fn ($i) => ! empty($i['product_id']))->values();
	$catalog  = $products->map(fn ($p) => [
		'id' => $p->id, 'name' => $p->name, 'code' => $p->sku ?: $p->barcode, 'barcode' => $p->barcode, 'sku' => $p->sku,
		'cost' => (float) $p->purchase_price, 'sell' => (float) $p->selling_price, 'qty' => (float) $p->quantity,
	])->values();
@endphp
<div class="page-wrapper">
	<div class="content">

		<div class="page-header">
			<div class="page-title">
				<h4>{{ $editing ? 'Edit purchase ' . $editing->purchase_no : 'New purchase' }}</h4>
				<h6>{{ $editing ? 'Correct what was entered wrongly' : "Stock goes up, and each product's purchase rate becomes the rate on this bill" }}</h6>
			</div>
			<div class="page-btn"><a href="{{ $editing ? route('purchases.show', $editing) : route('purchases') }}" class="btn btn-outline-secondary">{{ $editing ? 'Back without saving' : 'All purchases' }}</a></div>
		</div>

		@if($errors->any())
		<div class="alert alert-danger">{{ $errors->first() }}</div>
		@endif

		@if(! empty($order))
		<div class="alert alert-info">Receiving goods of order <a href="{{ route('purchase-orders.show', $order) }}"><b>{{ $order->order_no }}</b></a>.
			The lines below are what is still to come. Change the quantities to what really arrived, and remove what did not come.</div>
		@endif

		@if($editing)
		<div class="alert alert-info">Put the figures as they should have been. Only the difference is added to or taken from the stock,
			the supplier's account and the money. The old version stays in the history of this purchase.</div>
		@endif

		@if($suppliers->isEmpty())
		<div class="alert alert-warning">Add a supplier first on the <a href="{{ route('suppliers') }}">Suppliers</a> page.</div>
		@endif

		<form method="POST" action="{{ $editing ? route('purchases.update', $editing) : route('purchases.store') }}" id="purchase-form">
			@csrf
			@if($editing) @method('PUT') @endif
			@if(! empty($order))<input type="hidden" name="purchase_order_id" value="{{ $order->id }}">@endif
			<div class="card"><div class="card-body"><div class="row g-3">
				<div class="col-md-4">
					<label class="form-label">Supplier <span class="text-danger">*</span></label>
					<select name="supplier_id" class="form-select" required>
						<option value="">Choose supplier</option>
						@foreach($suppliers as $s)
						<option value="{{ $s->id }}" @selected((int) old('supplier_id', $supplierId) === $s->id)>{{ $s->name }}{{ $s->company ? ' - ' . $s->company : '' }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-4">
					<label class="form-label">Supplier's bill no</label>
					<input type="text" name="bill_no" maxlength="60" class="form-control" value="{{ old('bill_no', $editing?->bill_no) }}">
				</div>
				<div class="col-md-4">
					<label class="form-label">Bill date</label>
					<input type="date" name="purchased_at" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('purchased_at', ($editing?->purchased_at ?? now())->toDateString()) }}">
				</div>
			</div></div></div>

			<div class="card"><div class="card-body">
				<label class="form-label">Add product</label>
				<select id="product-picker" class="form-select">
					<option value="">Scan a barcode, or search by name or SKU</option>
					@foreach($catalog as $p)
					<option value="{{ $p['id'] }}">{{ $p['name'] }}{{ $p['code'] ? ' (' . $p['code'] . ')' : '' }}</option>
					@endforeach
				</select>

				<div class="table-responsive mt-3"><table class="table pc-table">
					<thead><tr>
						<th>Product</th><th style="width:150px">Expiry <small class="text-muted">(if any)</small></th><th style="width:110px">Quantity</th><th style="width:130px">Purchase rate</th>
						<th style="width:130px">Selling price</th><th class="text-end">Line total</th><th></th>
					</tr></thead>
					<tbody id="pc-rows">
						<tr id="pc-empty"><td colspan="7" class="text-center text-muted">No products yet. Pick one above.</td></tr>
					</tbody>
				</table></div>
				<small class="text-muted">Selling price is optional: leave it as it is to keep the current price.</small>
			</div></div>

			<div class="card"><div class="card-body"><div class="row g-4">
				<div class="col-md-6">
					<label class="form-label">Note</label>
					<textarea name="note" rows="3" maxlength="500" class="form-control">{{ old('note', $editing?->note) }}</textarea>
				</div>
				<div class="col-md-6">
					<div class="pc-totals">
						<div class="row-line"><span>Subtotal</span><span id="pc-subtotal">{{ $symbol }} 0.00</span></div>
						<div class="row-line align-items-center"><span>Discount on bill</span>
							<input type="number" step="0.01" min="0" name="discount" id="pc-discount" class="form-control form-control-sm text-end" style="max-width:140px" value="{{ old('discount', (float) ($editing?->discount ?? 0)) }}"></div>
						<div class="row-line"><span>Total</span><strong id="pc-total">{{ $symbol }} 0.00</strong></div>
						@if($canPay)
						<div class="row-line align-items-center"><span>Paid now</span>
							<input type="number" step="0.01" min="0" name="paid" id="pc-paid" class="form-control form-control-sm text-end" style="max-width:140px" value="{{ old('paid', (float) ($editing?->paid ?? 0)) }}"></div>
						<div class="row-line align-items-center" id="pc-account-line"><span>Paid from</span>
							<select name="money_account_id" class="form-select form-select-sm" style="max-width:160px">
								@foreach($accounts as $acc)
								<option value="{{ $acc->id }}" @selected((int) old('money_account_id', $editing?->money_account_id) === $acc->id)>{{ $acc->name }}</option>
								@endforeach
							</select></div>
						@else
						<input type="hidden" name="paid" id="pc-paid" value="{{ (float) ($editing?->paid ?? 0) }}">
						@if((float) ($editing?->paid ?? 0) > 0)<div class="row-line"><span>Paid with this purchase</span><span>{{ $symbol }} {{ number_format((float) $editing->paid, 2) }}</span></div>@endif
						@endif
						<div class="row-line"><span>Added to the supplier's account</span><span id="pc-due" class="text-danger fw-semibold">{{ $symbol }} 0.00</span></div>
						<span class="field-note">Paying from the Till needs an open day. Anything unpaid is added to what you owe the supplier.</span>
						@if($editing)
						<label class="form-label mt-3" for="pc-reason">What was wrong? <span class="text-danger">*</span></label>
						<input type="text" name="reason" id="pc-reason" maxlength="200" required class="form-control" value="{{ old('reason') }}" placeholder="e.g. quantity was 10, not 100">
						@endif
						<button type="submit" class="btn btn-primary w-100 mt-3" @disabled($suppliers->isEmpty())>{{ $editing ? 'Save correction' : 'Save purchase' }}</button>
					</div>
				</div>
			</div></div></div>
		</form>

	</div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/plugins/select2/js/select2.min.js') }}"></script>
<script>
(function () {
	const catalog = @json($catalog);
	const oldItems = @json($oldItems);
	const symbol = @json($symbol);
	const byId = {};
	catalog.forEach(p => byId[p.id] = p);

	const rows = document.getElementById('pc-rows');
	const empty = document.getElementById('pc-empty');
	let index = 0;

	const money = v => symbol + ' ' + (Math.round(v * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	const num = v => { const n = parseFloat(v); return isNaN(n) ? 0 : n; };
	const today = @json(now()->toDateString());
	const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

	function addRow(productId, values) {
		const p = byId[productId];
		if (!p) return;

		const existing = rows.querySelector('tr[data-product="' + p.id + '"]');
		if (existing) {
			const q = existing.querySelector('.pc-qty');
			q.value = num(q.value) + 1;
			q.focus();
			recalc();
			return;
		}

		const i = index++;
		const v = values || {};
		const tr = document.createElement('tr');
		tr.dataset.product = p.id;
		tr.innerHTML =
			'<td class="pc-name">' + esc(p.name) + '<small>In stock: ' + p.qty + ' &middot; last rate ' + money(p.cost) + '</small>' +
				'<input type="hidden" name="items[' + i + '][product_id]" value="' + p.id + '"></td>' +
			'<td><input type="date" class="form-control" min="' + (v.expiry_date && v.expiry_date < today ? v.expiry_date : today) + '" name="items[' + i + '][expiry_date]" value="' + esc(v.expiry_date ?? '') + '" aria-label="Expiry date"></td>' +
			'<td><input type="number" step="0.001" min="0.001" required class="form-control pc-qty" name="items[' + i + '][quantity]" value="' + esc(v.quantity ?? 1) + '"></td>' +
			'<td><input type="number" step="0.01" min="0" required class="form-control pc-cost" name="items[' + i + '][unit_cost]" value="' + esc(v.unit_cost ?? p.cost) + '"><span class="pc-hint"></span></td>' +
			'<td><input type="number" step="0.01" min="0" class="form-control" name="items[' + i + '][selling_price]" value="' + esc(v.selling_price ?? p.sell) + '"></td>' +
			'<td class="text-end pc-line">' + money(0) + '</td>' +
			'<td><button type="button" class="btn btn-sm btn-outline-danger pc-remove" title="Remove">&times;</button></td>';
		rows.appendChild(tr);
		empty.style.display = 'none';
		recalc();
		tr.querySelector('.pc-qty').focus();
	}

	function recalc() {
		let subtotal = 0;
		rows.querySelectorAll('tr[data-product]').forEach(tr => {
			const p = byId[tr.dataset.product];
			const cost = num(tr.querySelector('.pc-cost').value);
			const line = Math.round(num(tr.querySelector('.pc-qty').value) * cost * 100) / 100;
			subtotal += line;
			tr.querySelector('.pc-line').textContent = money(line);
			const hint = tr.querySelector('.pc-hint');
			hint.className = 'pc-hint ' + (cost > p.cost ? 'pc-up' : 'pc-down');
			hint.textContent = cost === p.cost ? '' : (cost > p.cost ? 'Rate up ' : 'Rate down ') + money(Math.abs(cost - p.cost));
		});
		const discount = num(document.getElementById('pc-discount').value);
		const total = Math.max(subtotal - discount, 0);
		const paidEl = document.getElementById('pc-paid');
		const paid = paidEl ? num(paidEl.value) : 0;
		document.getElementById('pc-subtotal').textContent = money(subtotal);
		document.getElementById('pc-total').textContent = money(total);
		document.getElementById('pc-due').textContent = money(Math.max(total - paid, 0));
		const accountLine = document.getElementById('pc-account-line');
		if (accountLine) accountLine.style.display = paid > 0 ? '' : 'none';
		empty.style.display = rows.querySelector('tr[data-product]') ? 'none' : '';
	}

	rows.addEventListener('input', recalc);
	rows.addEventListener('click', e => {
		if (e.target.closest('.pc-remove')) { e.target.closest('tr').remove(); recalc(); }
	});
	document.getElementById('pc-discount').addEventListener('input', recalc);
	const paidEl = document.getElementById('pc-paid');
	if (paidEl) paidEl.addEventListener('input', recalc);

	document.getElementById('purchase-form').addEventListener('submit', e => {
		if (!rows.querySelector('tr[data-product]')) {
			e.preventDefault();
			posAlert('Add at least one product to the purchase.');
		}
	});

	const picker = document.getElementById('product-picker');
	const onPick = () => { if (picker.value) { addRow(picker.value); picker.value = ''; if (window.jQuery && jQuery.fn.select2) jQuery(picker).val('').trigger('change.select2'); } };

	document.addEventListener('DOMContentLoaded', () => {
		if (window.jQuery && jQuery.fn.select2) {
			jQuery(picker).select2({ width: '100%' }).on('select2:select', onPick);
		} else {
			picker.addEventListener('change', onPick);
		}
		oldItems.forEach(item => addRow(item.product_id, item));
		BarcodeScan.pick(catalog, p => addRow(p.id));   // scanning adds a row, or 1 more
		recalc();
	});
})();
</script>
@endpush
