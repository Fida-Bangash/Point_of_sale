{{--
	Shared by add-product and edit-product.
	Needs: $product (null when creating), $categories, $subcategories, $brands, $units
--}}
@php
	$isEdit = ! empty($product);
@endphp

@if($errors->any())
<div class="alert alert-danger">
	<ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

<div class="row">
	{{-- ---- Basic ---- --}}
	<div class="col-lg-6">
		<div class="input-blocks">
			<label>{{ __('Product name') }} <span class="required-star">*</span></label>
			<input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" required
				placeholder="{{ __('e.g. Pepsi 1.5L') }}" value="{{ old('name', $product?->name) }}">
		</div>
	</div>
	<div class="col-lg-3">
		<div class="input-blocks">
			<label>{{ __('SKU') }}</label>
			<input type="text" name="sku" class="form-control @error('sku') is-invalid @enderror" maxlength="100"
				placeholder="{{ __('Auto') }}" value="{{ old('sku', $product?->sku) }}">
			<span class="field-note">{{ __('Leave blank to generate one.') }}</span>
		</div>
	</div>
	<div class="col-lg-3">
		<div class="input-blocks">
			<label>{{ __('Barcode') }}</label>
			<input type="text" name="barcode" class="form-control @error('barcode') is-invalid @enderror" maxlength="100"
				placeholder="{{ __('Scan or type') }}" value="{{ old('barcode', $product?->barcode ?? (is_string(request('barcode')) ? request('barcode') : '')) }}" id="prod-barcode">
			<span class="field-note" id="prod-barcode-note"></span>
		</div>
	</div>

	{{-- ---- Classification ---- --}}
	<div class="col-lg-3 col-sm-6">
		<div class="input-blocks">
			<label>{{ __('Category') }} <span class="required-star">*</span></label>
			<select class="select" name="category_id" id="prod-category" required>
				<option value="">{{ __('Choose category') }}</option>
				@foreach($categories as $c)
				<option value="{{ $c->id }}" @selected((string) old('category_id', $product?->category_id) === (string) $c->id)>{{ $c->name }}</option>
				@endforeach
			</select>
			@if($categories->isEmpty())
			<span class="field-note text-danger">{{ __('No categories yet.') }} <a href="{{ url('/category-list') }}">{{ __('Add one first') }}</a>.</span>
			@endif
		</div>
	</div>
	<div class="col-lg-3 col-sm-6">
		<div class="input-blocks">
			<label>{{ __('Sub category') }}</label>
			<select class="select" name="subcategory_id" id="prod-subcategory" data-selected="{{ old('subcategory_id', $product?->subcategory_id) }}">
				<option value="">{{ __('No sub category') }}</option>
			</select>
			<span class="field-note" id="prod-sub-note"></span>
		</div>
	</div>
	<div class="col-lg-3 col-sm-6">
		<div class="input-blocks">
			<label>{{ __('Brand') }}</label>
			<select class="select" name="brand_id">
				<option value="">{{ __('No brand') }}</option>
				@foreach($brands as $b)
				<option value="{{ $b->id }}" @selected((string) old('brand_id', $product?->brand_id) === (string) $b->id)>{{ $b->name }}</option>
				@endforeach
			</select>
		</div>
	</div>
	<div class="col-lg-3 col-sm-6">
		<div class="input-blocks">
			<label>{{ __('Unit') }} <span class="required-star">*</span></label>
			<select class="select" name="unit_id" required>
				<option value="">{{ __('Choose unit') }}</option>
				@foreach($units as $u)
				<option value="{{ $u->id }}" @selected((string) old('unit_id', $product?->unit_id) === (string) $u->id)>{{ $u->name }} ({{ $u->short_name }})</option>
				@endforeach
			</select>
		</div>
	</div>

	{{-- ---- Price & stock ---- --}}
	<div class="col-lg-3">
		<div class="input-blocks">
			<label>{{ __('Cost price (Rs)') }} <span class="required-star">*</span></label>
			<input type="number" id="pp" name="purchase_price" class="form-control @error('purchase_price') is-invalid @enderror"
				min="0" step="0.01" required value="{{ old('purchase_price', $isEdit ? number_format((float) $product->purchase_price, 2, '.', '') : '0') }}">
		</div>
	</div>
	<div class="col-lg-3">
		<div class="input-blocks">
			<label>{{ __('Selling price (Rs)') }} <span class="required-star">*</span></label>
			<input type="number" id="sp" name="selling_price" class="form-control @error('selling_price') is-invalid @enderror"
				min="0" step="0.01" required value="{{ old('selling_price', $isEdit ? number_format((float) $product->selling_price, 2, '.', '') : '0') }}">
			<span class="field-note" id="margin-note"></span>
		</div>
	</div>
	<div class="col-lg-3">
		<div class="input-blocks">
			<label>{{ $isEdit ? __('Stock quantity') : __('Opening stock') }} <span class="required-star">*</span></label>
			<input type="number" name="quantity" class="form-control @error('quantity') is-invalid @enderror"
				min="0" step="0.001" required value="{{ old('quantity', $isEdit ? $product->qty() : '0') }}">
			<span class="field-note">{{ __('Purchases and sales will update this later.') }}</span>
		</div>
	</div>
	<div class="col-lg-3">
		<div class="input-blocks">
			<label>{{ __('Low-stock alert at') }} <span class="required-star">*</span></label>
			<input type="number" name="alert_quantity" class="form-control @error('alert_quantity') is-invalid @enderror"
				min="0" step="0.001" required value="{{ old('alert_quantity', $isEdit ? $product->alertQty() : '5') }}">
		</div>
	</div>

	{{-- ---- Extra ---- --}}
	<div class="col-lg-12">
		<div class="input-blocks">
			<label>{{ __('Description') }}</label>
			<textarea name="description" class="form-control" rows="3" maxlength="2000"
				placeholder="{{ __('Optional') }}">{{ old('description', $product?->description) }}</textarea>
		</div>
	</div>
	<div class="col-lg-6">
		<div class="input-blocks">
			<label>{{ __('Product image') }}</label>
			<input type="file" name="image" class="form-control @error('image') is-invalid @enderror"
				accept="image/png,image/jpeg,image/webp">
			<span class="field-note">{{ __('JPG, PNG or WEBP, up to 2 MB.') }}</span>
			@if($isEdit && $product->imageUrl())
			<div class="d-flex align-items-center gap-3 mt-2">
				<img src="{{ $product->imageUrl() }}" alt="" class="prod-thumb" style="width:64px;height:64px;">
				<label class="mb-0"><input type="checkbox" name="remove_image" value="1" @checked(old('remove_image'))> {{ __('Remove image') }}</label>
			</div>
			@endif
		</div>
	</div>
	<div class="col-lg-3">
		<div class="input-blocks">
			<label>{{ __('Status') }}</label>
			<select class="select" name="is_active">
				<option value="1" @selected((string) old('is_active', ($product?->is_active ?? true) ? '1' : '0') === '1')>{{ __('Active') }}</option>
				<option value="0" @selected((string) old('is_active', ($product?->is_active ?? true) ? '1' : '0') === '0')>{{ __('Inactive') }}</option>
			</select>
			<span class="field-note">{{ __('Inactive products are hidden from the POS.') }}</span>
		</div>
	</div>
</div>

@push('scripts')
<script>
	// A scan anywhere on this form fills the barcode, and says at once when another product has it
	document.addEventListener('DOMContentLoaded', function () {
		var field = document.getElementById('prod-barcode'), note = document.getElementById('prod-barcode-note'), own = @json($product?->id);
		field.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });   // a scanner's Enter must not save the form
		function check() {
			var code = field.value.trim();
			note.textContent = '';
			if (!code) return Promise.resolve(true);
			return fetch(@json(route('products.by-code')) + '?' + new URLSearchParams({ code: code }), { headers: { 'Accept': 'application/json' } })
				.then(function (r) { return r.json(); })
				.then(function (p) {
					var free = !(p && p.id) || p.id === own;
					note.className = 'field-note' + (free ? '' : ' text-danger');
					note.textContent = free ? '' : __('":name" already uses this barcode.', { name: p.name });
					return free;
				}).catch(function () { return true; });
		}
		field.addEventListener('change', check);
		BarcodeScan.on(function (code) { field.value = code; check().then(BarcodeScan.beep); });
	});

	// The sub category list follows the chosen category
	document.addEventListener('DOMContentLoaded', function () {
		var SUBS = @json($subcategories), cat = document.getElementById('prod-category'), sub = document.getElementById('prod-subcategory');
		function fill(selected) {
			var list = SUBS[cat.value] || [];
			sub.length = 1;
			list.forEach(function (s) { sub.add(new Option(s.name, s.id, false, String(s.id) === String(selected))); });
			document.getElementById('prod-sub-note').textContent = !cat.value ? __('Choose the category first.') : (list.length ? '' : __('This category has none.'));
			jQuery(sub).trigger('change');
		}
		fill(sub.dataset.selected);
		jQuery(cat).on('change', function () { fill(''); });   // Select2 reports a choice through jQuery
	});
	document.addEventListener('DOMContentLoaded', function () {
		var pp = document.getElementById('pp'), sp = document.getElementById('sp'), note = document.getElementById('margin-note');
		function update() {
			var p = parseFloat(pp.value), s = parseFloat(sp.value);
			if (isNaN(p) || isNaN(s)) { note.textContent = ''; return; }
			var m = s - p;
			note.textContent = __('Profit per unit: :amount', { amount: 'Rs ' + m.toFixed(2) }) + (p > 0 ? ' (' + (m / p * 100).toFixed(1) + '%)' : '');
			note.className = 'field-note' + (m < 0 ? ' text-danger' : '');
		}
		pp.addEventListener('input', update);
		sp.addEventListener('input', update);
		update();
	});
</script>
@endpush
