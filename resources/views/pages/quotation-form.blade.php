@extends('layouts.app')

@section('title', $quotation ? __('Edit :quotation_no', ['quotation_no' => $quotation->quotation_no]) : __('New Quotation'))

@section('content')
<div class="page-wrapper">
	<div class="content">
		<div class="page-header">
			<div class="page-title">
				<h4>{{ $quotation ? __('Edit Quotation :quotation_no', ['quotation_no' => $quotation->quotation_no]) : __('New Quotation') }}</h4>
				<h6>{{ __('Set a rate for each product. You can bill the quotation later from the list.') }}</h6>
			</div>
			<div class="page-btn">
				<a href="{{ route('quotation-list') }}" class="btn btn-secondary">{{ __('Back to list') }}</a>
			</div>
		</div>

		@if($errors->any())
		<div class="alert alert-danger">{{ $errors->first() }}</div>
		@endif

		<form method="POST" id="q-form"
			action="{{ $quotation ? route('quotations.update', $quotation) : route('quotations.store') }}">
			@csrf
			@if($quotation) @method('PUT') @endif

			<div class="row">
				<div class="col-lg-8">
					<div class="card">
						<div class="card-body">
							<label class="form-label" for="q-search">{{ __('Add a product (name, SKU or barcode). Press Enter to add.') }}</label>
							<input type="text" id="q-search" class="form-control" autocomplete="off" placeholder="{{ __('Search products...') }}">
							<div id="q-results" class="list-group mt-1"></div>

							<div class="table-responsive mt-3">
								<table class="table">
									<thead>
										<tr>
											<th>{{ __('Product') }}</th>
											<th style="width:150px">{{ __('Rate') }}</th>
											<th style="width:130px">{{ __('Quantity') }}</th>
											<th class="text-end">{{ __('Line total') }}</th>
											<th></th>
										</tr>
									</thead>
									<tbody id="q-cart">
										<tr id="q-cart-empty"><td colspan="5" class="text-center text-muted">{{ __('No products added yet.') }}</td></tr>
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</div>

				<div class="col-lg-4">
					<div class="card">
						<div class="card-body">
							<div class="mb-3">
								<label class="form-label" for="customer_id">{{ __('Customer') }}</label>
								<select name="customer_id" id="customer_id" class="form-select">
									<option value="">{{ __('Walk-in / not registered') }}</option>
									@foreach($customers as $customer)
									<option value="{{ $customer->id }}" @selected((string) old('customer_id', $quotation?->customer_id) === (string) $customer->id)>
										{{ $customer->name }}{{ $customer->phone ? ' (' . $customer->phone . ')' : '' }}
									</option>
									@endforeach
								</select>
							</div>

							<div class="mb-3">
								<label class="form-label" for="customer_name">{{ __('Customer name (if not registered)') }}</label>
								<input type="text" name="customer_name" id="customer_name" class="form-control" maxlength="255"
									value="{{ old('customer_name', $quotation?->customer_name) }}">
							</div>

							<div class="mb-3">
								<label class="form-label" for="valid_until">{{ __('Valid until') }}</label>
								<input type="date" name="valid_until" id="valid_until" class="form-control" required
									min="{{ today()->toDateString() }}"
									value="{{ old('valid_until', $quotation?->valid_until?->toDateString() ?? today()->addDays($validDays)->toDateString()) }}">
							</div>

							<div class="mb-3">
								<label class="form-label" for="q-discount">{{ __('Discount (:currency_symbol)', ['currency_symbol' => $shop->currency_symbol]) }}</label>
								<input type="number" name="discount" id="q-discount" class="form-control" min="0" step="0.01"
									value="{{ old('discount', $quotation?->discount ?? 0) }}">
							</div>

							<div class="mb-3">
								<label class="form-label" for="note">{{ __('Note') }}</label>
								<textarea name="note" id="note" rows="2" class="form-control" maxlength="500">{{ old('note', $quotation?->note) }}</textarea>
							</div>

							<div class="d-flex justify-content-between"><span>{{ __('Subtotal') }}</span><strong id="q-subtotal"></strong></div>
							<div class="d-flex justify-content-between mb-3"><span>{{ __('Total') }}</span><strong id="q-total"></strong></div>

							<button type="submit" class="btn btn-primary w-100">{{ $quotation ? __('Update Quotation') : __('Save Quotation') }}</button>
						</div>
					</div>
				</div>
			</div>
		</form>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	var symbol       = @json($shop->currency_symbol);
	var PRODUCTS_URL = @json(route('quotations.products'));
	var cart         = @json($cart);

	var cartBody  = document.getElementById('q-cart');
	var emptyRow  = document.getElementById('q-cart-empty');
	var searchBox = document.getElementById('q-search');
	var results   = document.getElementById('q-results');
	var discount  = document.getElementById('q-discount');
	var timer     = null;

	function round2(n) { return Math.round(n * 100) / 100; }

	function money(n) {
		return symbol + ' ' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}

	function el(tag, attrs, text) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
		if (text !== undefined) { node.textContent = text; }
		return node;
	}

	function hidden(name, value) {
		return el('input', { type: 'hidden', name: name, value: value });
	}

	/* ---------- cart ---------- */
	function renderCart() {
		cartBody.innerHTML = '';

		if (!cart.length) {
			cartBody.appendChild(emptyRow);
			recalc();
			return;
		}

		cart.forEach(function (item, i) {
			var tr = el('tr');

			var name = el('td', {}, item.name);
			name.appendChild(hidden('items[' + i + '][product_id]', item.id));
			name.appendChild(hidden('items[' + i + '][name]', item.name));
			tr.appendChild(name);

			var rateCell = el('td');
			var rate = el('input', {
				type: 'number', 'class': 'form-control', name: 'items[' + i + '][unit_price]',
				min: '0', step: '0.01', value: item.price
			});
			rate.addEventListener('input', function () {
				item.price = parseFloat(rate.value) || 0;
				recalc();
			});
			rateCell.appendChild(rate);
			tr.appendChild(rateCell);

			var qtyCell = el('td');
			var qty = el('input', {
				type: 'number', 'class': 'form-control', name: 'items[' + i + '][quantity]',
				min: '0.001', step: '0.001', value: item.qty
			});
			qty.addEventListener('input', function () {
				item.qty = parseFloat(qty.value) || 0;
				recalc();
			});
			qtyCell.appendChild(qty);
			tr.appendChild(qtyCell);

			tr.appendChild(el('td', { 'class': 'text-end q-line-total' }, money(0)));

			var removeCell = el('td', { 'class': 'text-end' });
			var remove = el('button', { type: 'button', 'class': 'btn btn-sm btn-outline-danger' }, 'x');
			remove.addEventListener('click', function () {
				cart.splice(i, 1);
				renderCart();
			});
			removeCell.appendChild(remove);
			tr.appendChild(removeCell);

			cartBody.appendChild(tr);
		});

		recalc();
	}

	function addToCart(p) {
		var found = cart.find(function (c) { return c.id === p.id; });
		if (found) {
			found.qty = round2(found.qty + 1);
		} else {
			cart.push({ id: p.id, name: p.name, price: p.price, qty: 1 });
		}
		renderCart();
		results.innerHTML = '';
		searchBox.value = '';
		searchBox.focus();
	}

	/* ---------- product search ---------- */
	function search(text, pickSingle) {
		if (text.length < 1) { results.innerHTML = ''; return; }

		fetch(PRODUCTS_URL + '?' + new URLSearchParams({ q: text }), { headers: { 'Accept': 'application/json' } })
			.then(function (res) { return res.json(); })
			.then(function (list) {
				results.innerHTML = '';

				if (pickSingle && list.length === 1) { addToCart(list[0]); return; }

				list.slice(0, 8).forEach(function (p) {
					var label = p.name + '  |  ' + money(p.price) + '  |  ' + __('stock :count', { count: p.stock });
					var btn = el('button', { type: 'button', 'class': 'list-group-item list-group-item-action' }, label);
					btn.addEventListener('click', function () { addToCart(p); });
					results.appendChild(btn);
				});

				if (!list.length) {
					results.appendChild(el('div', { 'class': 'list-group-item text-muted' }, __('No product found.')));
				}
			})
			.catch(function () {
				results.innerHTML = '';
				results.appendChild(el('div', { 'class': 'list-group-item text-danger' }, __('Search failed. Try again.')));
			});
	}

	// A scan anywhere on the page adds the product; quick scans wait for each other
	var scans = Promise.resolve();
	BarcodeScan.on(function (code) {
		scans = scans.then(function () {
			return fetch(PRODUCTS_URL + '?' + new URLSearchParams({ barcode: code }), { headers: { 'Accept': 'application/json' } })
				.then(function (res) { return res.json(); })
				.then(function (list) {
					var ok = list.length === 1;
					BarcodeScan.beep(ok);
					BarcodeScan.say(ok ? list[0].name : __('No product has the barcode :code.', { code: code }), ok);
					if (ok) { addToCart(list[0]); }
				})
				.catch(function () { BarcodeScan.beep(false); BarcodeScan.say(__('Could not look up the barcode. Scan it again.'), false); });
		});
	});

	searchBox.addEventListener('input', function () {
		clearTimeout(timer);
		timer = setTimeout(function () { search(searchBox.value.trim(), false); }, 250);
	});

	searchBox.addEventListener('keydown', function (e) {
		if (e.key === 'Enter') {
			e.preventDefault(); // Enter must not submit the quotation
			search(searchBox.value.trim(), true);
		}
	});

	/* ---------- totals ---------- */
	function recalc() {
		var subtotal = 0;
		var cells = cartBody.querySelectorAll('.q-line-total');

		cart.forEach(function (item, i) {
			var line = round2((item.qty || 0) * (item.price || 0));
			if (cells[i]) { cells[i].textContent = money(line); }
			subtotal += line;
		});
		subtotal = round2(subtotal);

		var disc = Math.min(Math.max(parseFloat(discount.value) || 0, 0), subtotal);

		document.getElementById('q-subtotal').textContent = money(subtotal);
		document.getElementById('q-total').textContent    = money(round2(subtotal - disc));
	}

	discount.addEventListener('input', recalc);

	document.getElementById('q-form').addEventListener('submit', function (e) {
		if (!cart.length) {
			e.preventDefault();
			posAlert(__('Add at least one product to the quotation.'));
		}
	});

	renderCart();
})();
</script>
@endpush