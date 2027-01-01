@extends('layouts.app')

@section('title', __('Quotations'))

@section('content')
<div class="page-wrapper">
	<div class="content">
		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Quotations') }}</h4>
				<h6>{{ __('Rate quotes that can be turned into a bill') }}</h6>
			</div>
			@can('quotations.manage')
			<div class="page-btn">
				<a href="{{ route('quotations.create') }}" class="btn btn-added">{{ __('New Quotation') }}</a>
			</div>
			@endcan
		</div>

		@if(session('status'))
		<div class="alert alert-success">{{ session('status') }}</div>
		@endif
		@if($errors->any())
		<div class="alert alert-danger">{{ $errors->first() }}</div>
		@endif

		<div class="card">
			<div class="card-body">
				<form method="GET" action="{{ route('quotation-list') }}" class="row g-2 mb-3">
					<div class="col-md-8">
						<input type="text" name="q" value="{{ $q }}" class="form-control"
							placeholder="{{ __('Search by quotation number or customer name, then press Enter') }}">
					</div>
					<div class="col-md-4">
						<select name="status" class="form-select" onchange="this.form.submit()">
							<option value="">{{ __('All statuses') }}</option>
							@foreach($statuses as $key => $label)
							<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
				</form>

				<div class="table-responsive">
					<table class="table">
						<thead>
							<tr>
								<th>{{ __('Quotation') }}</th>
								<th>{{ __('Date') }}</th>
								<th>{{ __('Customer') }}</th>
								<th>{{ __('Items') }}</th>
								<th>{{ __('Valid until') }}</th>
								<th>{{ __('Status') }}</th>
								<th class="text-end">{{ __('Total') }}</th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							@forelse($quotations as $quotation)
							<tr>
								<td>{{ $quotation->quotation_no }}</td>
								<td>{{ $quotation->quoted_at?->translatedFormat('d M Y') }}</td>
								<td>{{ $quotation->customer_name ?: __('Walk-in') }}</td>
								<td>{{ $quotation->items_count }}</td>
								<td>{{ $quotation->valid_until?->translatedFormat('d M Y') ?? '-' }}</td>
								<td><span class="badge {{ $quotation->statusBadgeClass() }}">{{ $quotation->statusLabel() }}</span></td>
								<td class="text-end">{{ $shop->money($quotation->total) }}</td>
								<td class="text-end text-nowrap">
									<a href="{{ route('quotations.print', $quotation) }}" target="_blank"
										class="btn btn-sm btn-outline-secondary">{{ __('Print') }}</a>

									@if($quotation->isConvertible())
									@can('quotations.convert')
									<button type="button" class="btn btn-sm btn-success js-convert"
										data-bs-toggle="modal" data-bs-target="#convert-modal"
										data-action="{{ route('quotations.convert', $quotation) }}"
										data-no="{{ $quotation->quotation_no }}"
										data-total="{{ $quotation->total }}"
										data-total-label="{{ $shop->money($quotation->total) }}">{{ __('Convert to Bill') }}</button>
									@endcan
									@endif

									@if($quotation->sale_id)
									<a href="{{ route('sales.receipt', $quotation->sale_id) }}" target="_blank"
										class="btn btn-sm btn-outline-success">{{ __('View Bill') }}</a>
									@endif

									@if($quotation->isEditable())
									@can('quotations.manage')
									<a href="{{ route('quotations.edit', $quotation) }}"
										class="btn btn-sm btn-outline-primary">{{ __('Edit') }}</a>

									<div class="dropdown d-inline-block">
										<button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle"
											data-bs-toggle="dropdown" aria-expanded="false">{{ __('Status') }}</button>
										<ul class="dropdown-menu dropdown-menu-end">
											@foreach(\App\Models\Quotation::MANUAL_STATUSES as $s)
											@continue($s === $quotation->status)
											<li>
												<form method="POST" action="{{ route('quotations.status', $quotation) }}">
													@csrf
													<input type="hidden" name="status" value="{{ $s }}">
													<button type="submit" class="dropdown-item">{{ __('Mark as :statuses', ['statuses' => __(\App\Models\Quotation::STATUSES[$s])]) }}</button>
												</form>
											</li>
											@endforeach
										</ul>
									</div>

									<form method="POST" action="{{ route('quotations.destroy', $quotation) }}" class="d-inline"
										data-confirm="{{ __('Delete quotation :quotation_no?', ['quotation_no' => $quotation->quotation_no]) }}">
										@csrf
										@method('DELETE')
										<button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button>
									</form>
									@endcan
									@endif
								</td>
							</tr>
							@empty
							<tr><td colspan="8" class="text-center text-muted">{{ __('No quotations yet.') }}</td></tr>
							@endforelse
						</tbody>
					</table>
				</div>

				{{ $quotations->links('pagination::bootstrap-5') }}
			</div>
		</div>
	</div>
</div>

{{-- Convert to bill --}}
<div class="modal fade" id="convert-modal" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog">
		<form method="POST" id="convert-form" class="modal-content">
			@csrf
			<div class="modal-header">
				<h5 class="modal-title">{{ __('Convert') }} <span id="convert-no"></span> {{ __('to Bill') }}</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
			</div>
			<div class="modal-body">
				<p>{{ __('Bill total') }}: <strong id="convert-total"></strong><br>
					<span class="text-muted">{{ __('The quoted rates are kept. Stock is checked and reduced when the bill is created.') }}</span></p>

				<div class="mb-3">
					<label class="form-label" for="convert-method">{{ __('Payment method') }}</label>
					<select name="payment_method" id="convert-method" class="form-select">
						@foreach($methods as $key => $label)
						<option value="{{ $key }}">{{ $label }}</option>
						@endforeach
					</select>
				</div>

				<div class="mb-3">
					<label class="form-label" for="convert-paid">{{ __('Amount received now') }}</label>
					<input type="number" name="paid" id="convert-paid" class="form-control" min="0" step="0.01" required>
					<small class="text-muted">{{ __('Any shortfall is put on the customer\'s account (a registered customer is required).') }}</small>
				</div>

				@can('credit.override_limit')
				<div class="form-check">
					<input class="form-check-input" type="checkbox" name="override_credit_limit" value="1" id="convert-override">
					<label class="form-check-label" for="convert-override">{{ __('Allow this bill to pass the credit limit') }}</label>
				</div>
				@endcan
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
				<button type="submit" class="btn btn-success">{{ __('Create Bill') }}</button>
			</div>
		</form>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	var form   = document.getElementById('convert-form');
	var method = document.getElementById('convert-method');
	var paid   = document.getElementById('convert-paid');
	var total  = '0';

	document.querySelectorAll('.js-convert').forEach(function (btn) {
		btn.addEventListener('click', function () {
			form.action = btn.dataset.action;
			total = btn.dataset.total;
			document.getElementById('convert-no').textContent = btn.dataset.no;
			document.getElementById('convert-total').textContent = btn.dataset.totalLabel;
			method.value = 'cash';
			paid.value = total;
		});
	});

	// "Credit" means nothing is received now; every other method defaults to the full amount.
	method.addEventListener('change', function () {
		paid.value = method.value === 'credit' ? '0' : total;
	});
})();
</script>
@endpush