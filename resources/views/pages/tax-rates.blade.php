@extends('layouts.app')

@section('title', __('Tax'))

@section('content')
@php
	$modes = array_map('__', \App\Models\ShopSetting::TAX_MODES);
	$mode  = old('tax_mode', $shop->tax_mode ?: 'off');
	$rate  = (float) old('tax_rate', $shop->tax_rate);
@endphp
<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show" role="alert">
			{{ session('status') }}
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
		</div>
		@endif

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Tax') }}</h4>
				<h6>{{ __('Set the shop\'s tax (e.g. GST 18%) and how it shows on the bill') }}</h6>
			</div>
		</div>

		<div class="row">
			<div class="col-lg-7">
				<div class="card"><div class="card-body">
					@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
					<form method="POST" action="{{ route('tax-rates.update') }}" id="tax-form">
						@csrf
						@method('PUT')
						<div class="row g-3">
							<div class="col-sm-6">
								<label class="form-label">{{ __('Tax name') }} <span class="text-danger">*</span></label>
								<input type="text" name="tax_name" maxlength="30" class="form-control" required value="{{ old('tax_name', $shop->tax_name ?: 'GST') }}" placeholder="{{ __('GST') }}">
							</div>
							<div class="col-sm-6">
								<label class="form-label">{{ __('Rate (%)') }} <span class="text-danger">*</span></label>
								<input type="number" name="tax_rate" id="tax-rate" min="0" max="100" step="0.01" class="form-control" required value="{{ $rate }}">
							</div>
							<div class="col-12">
								<label class="form-label">{{ __('How is the tax charged?') }}</label>
								@foreach($modes as $k => $label)
								<div class="form-check">
									<input class="form-check-input" type="radio" name="tax_mode" id="tax-mode-{{ $k }}" value="{{ $k }}" @checked($mode === $k)>
									<label class="form-check-label" for="tax-mode-{{ $k }}">{{ $label }}</label>
								</div>
								@endforeach
								<small class="text-muted d-block mt-1">
									{!! __('<b>Added on top:</b> a Rs 1,000 bill at 18% becomes Rs 1,180. <b>Already included:</b> the customer still pays Rs 1,000; the bill shows Rs 152.54 of it is tax.') !!}
								</small>
							</div>
							<div class="col-sm-6">
								<label class="form-label">{{ __('Tax / NTN number (printed on the bill)') }}</label>
								<input type="text" name="tax_number" maxlength="50" class="form-control" value="{{ old('tax_number', $shop->tax_number) }}">
							</div>
						</div>
						<div class="mt-3"><button type="submit" class="btn btn-primary">{{ __('Save tax settings') }}</button></div>
					</form>
				</div></div>
			</div>
			<div class="col-lg-5">
				<div class="card"><div class="card-body">
					<h5 class="mb-2">{{ __('Example bill of Rs 1,000') }}</h5>
					<table class="table table-sm mb-0" id="tax-example">
						<tr><td>{{ __('Items') }}</td><td class="text-end" id="tx-sub"></td></tr>
						<tr><td id="tx-name"></td><td class="text-end" id="tx-tax"></td></tr>
						<tr class="fw-bold"><td>{{ __('Customer pays') }}</td><td class="text-end" id="tx-total"></td></tr>
					</table>
					<p class="text-muted small mt-2 mb-0">{{ __('Old bills never change: each bill keeps the tax it was made with. Tax collected is left out of net sales in Profit & Loss, because it is not the shop\'s income.') }}</p>
				</div></div>
			</div>
		</div>
	</div>
</div>
@endsection

@push('scripts_after')
<script>
	(function () {
		const form = document.getElementById('tax-form');
		const fmt = (n) => 'Rs ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		function show() {
			const rate = parseFloat(document.getElementById('tax-rate').value) || 0;
			const mode = rate > 0 ? (form.querySelector('[name=tax_mode]:checked') || {}).value : 'off';
			const name = form.querySelector('[name=tax_name]').value || __('Tax');
			let tax = 0, total = 1000;
			if (mode === 'exclusive') { tax = Math.round(1000 * rate) / 100; total = 1000 + tax; }
			if (mode === 'inclusive') { tax = Math.round((1000 - 1000 / (1 + rate / 100)) * 100) / 100; }
			document.getElementById('tx-sub').textContent = fmt(1000);
			document.getElementById('tx-name').textContent = mode === 'off' ? __('No tax') : name + ' ' + rate + '%' + (mode === 'inclusive' ? ' (' + __('included') + ')' : '');
			document.getElementById('tx-tax').textContent = mode === 'off' ? '-' : fmt(tax);
			document.getElementById('tx-total').textContent = fmt(total);
		}
		form.addEventListener('input', show);
		show();
	})();
</script>
@endpush
