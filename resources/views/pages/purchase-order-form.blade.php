@extends('layouts.app')

@section('title', $order ? __('Change order') : __('New purchase order'))

@push('styles')
<style>
	.po-table td { vertical-align: middle; }
	.po-table input { min-width: 80px; }
	.po-name small { display: block; color: #6b7280; font-size: 12px; }
	.po-low { color: #b42318; }
	.po-req { border: 1px solid #edf0f4; border-radius: 8px; padding: 8px 12px; margin-bottom: 6px; display: flex; gap: 10px; align-items: flex-start; }
	.po-req small { display: block; color: #6b7280; }
</style>
@endpush

@section('content')
@php
	$symbol  = $shop->currency_symbol ?: 'Rs';
	$catalog = $products->map(fn ($p) => [
		'id' => $p->id, 'name' => $p->name, 'code' => $p->sku ?: $p->barcode, 'barcode' => $p->barcode, 'sku' => $p->sku, 'cost' => (float) $p->purchase_price,
		'qty' => (float) $p->quantity, 'alert' => (float) $p->alert_quantity,
	])->values();
	$start   = collect(old('items', $items))->filter(fn ($i) => ! empty($i['product_id']))->values();
	$picked  = array_map('intval', (array) old('request_ids', $picked));
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ $order ? __('Change order :order_no', ['order_no' => $order->order_no]) : __('New purchase order') }}</h4>
				<h6>{{ __('What you are asking the supplier to bring. Stock does not change until the goods arrive.') }}</h6>
			</div>
			<div class="page-btn"><a href="{{ route('purchase-orders') }}" class="btn btn-outline-secondary">{{ __('All orders') }}</a></div>
		</div>

		<form method="POST" action="{{ $order ? route('purchase-orders.update', $order) : route('purchase-orders.store') }}" id="po-form">
			@csrf
			@if($order) @method('PUT') @endif

			<div class="card"><div class="card-body"><div class="row g-3">
				<div class="col-md-5">
					<label class="form-label">{{ __('Supplier') }} <span class="text-danger">*</span></label>
					<select name="supplier_id" class="form-select" required>
						<option value="">{{ __('Choose supplier') }}</option>
						@foreach($suppliers as $s)
						<option value="{{ $s->id }}" @selected((int) old('supplier_id', $supplierId) === $s->id)>{{ $s->name }}{{ $s->company ? ' - ' . $s->company : '' }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-md-3">
					<label class="form-label">{{ __('Expected on') }}</label>
					<input type="date" name="expected_on" class="form-control" min="{{ now()->toDateString() }}" value="{{ old('expected_on', $order?->expected_on?->toDateString()) }}">
				</div>
				<div class="col-md-4">
					<label class="form-label">{{ __('Note for the supplier') }}</label>
					<input type="text" name="note" maxlength="500" class="form-control" value="{{ old('note', $order?->note) }}">
				</div>
			</div></div></div>

			<div class="row g-3">
				<div class="{{ $requests->isNotEmpty() ? 'col-lg-8' : 'col-12' }}">
					<div class="card"><div class="card-body">
						<label class="form-label">{{ __('Add product') }}</label>
						<select id="po-picker" class="form-select">
							<option value="">{{ __('Scan a barcode, or search by name or SKU') }}</option>
							@foreach($catalog as $p)
							<option value="{{ $p['id'] }}">{{ $p['name'] }}{{ $p['code'] ? ' (' . $p['code'] . ')' : '' }}</option>
							@endforeach
						</select>

						<div class="table-responsive mt-3"><table class="table po-table">
							<thead><tr><th>{{ __('Product') }}</th><th style="width:120px">{{ __('Quantity') }}</th><th style="width:140px">{{ __('Rate') }}</th><th class="text-end">{{ __('Amount') }}</th><th></th></tr></thead>
							<tbody id="po-rows"><tr id="po-empty"><td colspan="5" class="text-center text-muted">{{ __('No products yet. Pick one above.') }}</td></tr></tbody>
							<tfoot><tr><th colspan="3" class="text-end">{{ __('Estimate') }}</th><th class="text-end" id="po-total">{{ $symbol }} 0.00</th><th></th></tr></tfoot>
						</table></div>
						<small class="text-muted">{{ __('The rate is your expected rate. The real rate is written when the goods arrive.') }}</small>
					</div></div>
				</div>

				@if($requests->isNotEmpty())
				<div class="col-lg-4">
					<div class="card"><div class="card-body">
						<h6 class="mb-2">{{ __('Staff requests') }}</h6>
						<p class="text-muted small">{{ __('Tick the ones this order covers. They will show "Ordered" to the staff.') }}</p>
						@foreach($requests as $r)
						<label class="po-req">
							<input type="checkbox" name="request_ids[]" value="{{ $r->id }}" class="form-check-input mt-1 po-req-box" data-product="{{ $r->product_id }}" data-qty="{{ (float) $r->quantity }}" @checked(in_array($r->id, $picked, true))>
							<span><b>{{ $r->product_name }}</b>{{ $r->quantity ? ' × ' . \App\Models\Product::trimNumber($r->quantity) : '' }}
								<small>{{ $r->user?->name ?? __('Someone') }} · {{ $r->requested_at->diffForHumans() }}{{ $r->note ? ' · ' . $r->note : '' }}</small>
								@unless($r->product_id)<small class="text-danger">{{ __('Not a product yet: add it on the Products page first.') }}</small>@endunless
							</span>
						</label>
						@endforeach
					</div></div>
				</div>
				@endif
			</div>

			<div class="text-end mb-4">
				<button type="submit" class="btn btn-primary px-5" @disabled($suppliers->isEmpty())>{{ $order ? __('Save changes') : __('Save order') }}</button>
			</div>
		</form>
	</div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/plugins/select2/js/select2.min.js') }}"></script>
<script>
(function () {
	const catalog = @json($catalog);
	const start = @json($start);
	const symbol = @json($symbol);
	const byId = {};
	catalog.forEach(p => byId[p.id] = p);

	const rows = document.getElementById('po-rows');
	const empty = document.getElementById('po-empty');
	let index = 0;

	const money = v => symbol + ' ' + (Math.round(v * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	const num = v => { const n = parseFloat(v); return isNaN(n) ? 0 : n; };
	const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

	function addRow(productId, values) {
		const p = byId[productId];
		if (!p) return;
		const v = values || {};
		const existing = rows.querySelector('tr[data-product="' + p.id + '"]');
		if (existing) {
			const q = existing.querySelector('.po-qty');
			if (!values) q.value = num(q.value) + 1;
			recalc();
			return;
		}
		const i = index++;
		const tr = document.createElement('tr');
		tr.dataset.product = p.id;
		tr.innerHTML =
			'<td class="po-name">' + esc(p.name) + '<small class="' + (p.qty <= p.alert ? 'po-low' : '') + '">' + esc(__('In stock: :qty', { qty: p.qty })) + ' · ' + esc(__('alert at :qty', { qty: p.alert })) + '</small>' +
				'<input type="hidden" name="items[' + i + '][product_id]" value="' + p.id + '"></td>' +
			'<td><input type="number" step="0.001" min="0.001" required class="form-control po-qty" name="items[' + i + '][quantity]" value="' + esc(v.quantity ?? 1) + '"></td>' +
			'<td><input type="number" step="0.01" min="0" class="form-control po-cost" name="items[' + i + '][unit_cost]" value="' + esc(v.unit_cost ?? p.cost) + '"></td>' +
			'<td class="text-end po-line"></td>' +
			'<td><button type="button" class="btn btn-sm btn-outline-danger po-remove" title="Remove">&times;</button></td>';
		rows.appendChild(tr);
		recalc();
	}

	function recalc() {
		let total = 0;
		rows.querySelectorAll('tr[data-product]').forEach(tr => {
			const line = num(tr.querySelector('.po-qty').value) * num(tr.querySelector('.po-cost').value);
			total += line;
			tr.querySelector('.po-line').textContent = money(line);
		});
		document.getElementById('po-total').textContent = money(total);
		empty.style.display = rows.querySelector('tr[data-product]') ? 'none' : '';
	}

	rows.addEventListener('input', recalc);
	rows.addEventListener('click', e => { if (e.target.closest('.po-remove')) { e.target.closest('tr').remove(); recalc(); } });

	// Ticking a request adds its product
	document.querySelectorAll('.po-req-box').forEach(b => b.addEventListener('change', () => {
		if (b.checked && b.dataset.product) addRow(b.dataset.product, { quantity: num(b.dataset.qty) || 1 });
	}));

	document.getElementById('po-form').addEventListener('submit', e => {
		if (!rows.querySelector('tr[data-product]')) {
			e.preventDefault();
			posAlert(__('Add at least one product to the order.'));
		}
	});

	const picker = document.getElementById('po-picker');
	const onPick = () => { if (picker.value) { addRow(picker.value); picker.value = ''; if (window.jQuery && jQuery.fn.select2) jQuery(picker).val('').trigger('change.select2'); } };

	document.addEventListener('DOMContentLoaded', () => {
		if (window.jQuery && jQuery.fn.select2) jQuery(picker).select2({ width: '100%' }).on('select2:select', onPick);
		else picker.addEventListener('change', onPick);
		start.forEach(item => addRow(item.product_id, item));
		BarcodeScan.pick(catalog, p => addRow(p.id));   // scanning adds a row, or 1 more
		recalc();
	});
})();
</script>
@endpush
