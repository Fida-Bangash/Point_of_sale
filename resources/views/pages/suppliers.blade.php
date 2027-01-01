@extends('layouts.app')

@section('title', __('Suppliers'))

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/dataTables.bootstrap5.min.css') }}">
<style>
	.sup-stat { display: flex; align-items: center; gap: 14px; padding: 18px 20px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
	.sup-stat .stat-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
	.sup-stat .stat-icon svg { width: 22px; height: 22px; }
	.sup-stat h3 { margin: 0; font-size: 22px; font-weight: 700; line-height: 1.1; }
	.sup-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
	.stat-total { background: #fff4e6; color: var(--pp-gold-deep, #8a6420); }
	.stat-owed { background: #fdeaea; color: #b42318; }
	.stat-clear { background: #e8f7ee; color: #0d7a55; }
	.bal-owe { color: #b42318; font-weight: 600; }
	.bal-advance { color: #0d7a55; font-weight: 600; }
	.sup-sub { display: block; color: #6b7280; font-size: 12px; }
	.page-alert { display: flex; align-items: center; gap: 10px; }
	.page-alert svg { width: 18px; height: 18px; }
	.field-note { display: block; margin-top: 4px; color: #6b7280; font-size: 12px; }
	.required-star { color: #b42318; }
	.modal-body .alert { margin-bottom: 16px; }
</style>
@endpush

@section('content')
@php
	$symbol    = $shop->currency_symbol ?: 'Rs';
	$owed      = $suppliers->filter(fn ($s) => (float) $s->balance > 0);
	$totalOwed = round((float) $owed->sum('balance'), 2);
	$addOld    = old('_form') === 'add-supplier';
	$editOld   = old('_form') === 'edit-supplier';
	$oldEdit   = \Illuminate\Support\Arr::only(old() ?? [], ['name', 'company', 'phone', 'email', 'city', 'address', 'notes']);
@endphp

<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show page-alert" role="alert">
			<i data-feather="check-circle"></i>
			<span>{{ session('status') }}</span>
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
		</div>
		@endif

		@if($errors->has('supplier'))
		<div class="alert alert-danger">{{ $errors->first('supplier') }}</div>
		@endif

		<div class="page-header">
			<div class="add-item d-flex">
				<div class="page-title">
					<h4>{{ __('Suppliers') }}</h4>
					<h6>{{ __('Who you buy stock from, and how much you owe them') }}</h6>
				</div>
			</div>
			<ul class="table-top-head">
				<li>
					<a href="{{ route('suppliers') }}" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ __('Refresh') }}"><i data-feather="rotate-ccw" class="feather-rotate-ccw"></i></a>
				</li>
				<li>
					<a href="javascript:void(0);" onclick="window.print()" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ __('Print') }}"><i data-feather="printer" class="feather-rotate-ccw"></i></a>
				</li>
			</ul>
			@if($canManage)
			<div class="page-btn">
				<a href="#" class="btn btn-added" data-bs-toggle="modal" data-bs-target="#add-supplier">
					<i data-feather="plus-circle" class="me-2"></i>{{ __('Add New Supplier') }}
				</a>
			</div>
			@endif
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Suppliers are added and edited on the office PC. This counter PC only shows them.') }}</div>
		@endif

		<div class="row g-3 mb-4">
			<div class="col-xl-4 col-sm-6">
				<div class="sup-stat">
					<div class="stat-icon stat-total"><i data-feather="truck"></i></div>
					<div><h3>{{ $suppliers->count() }}</h3><p>{{ __('Total suppliers') }}</p></div>
				</div>
			</div>
			<div class="col-xl-4 col-sm-6">
				<div class="sup-stat">
					<div class="stat-icon stat-owed"><i data-feather="trending-down"></i></div>
					<div><h3>{{ $symbol }} {{ number_format($totalOwed, 2) }}</h3><p>{{ __('Total you owe suppliers') }}</p></div>
				</div>
			</div>
			<div class="col-xl-4 col-sm-6">
				<div class="sup-stat">
					<div class="stat-icon stat-clear"><i data-feather="check-circle"></i></div>
					<div><h3>{{ $owed->count() }}</h3><p>{{ __('Suppliers you owe') }}</p></div>
				</div>
			</div>
		</div>

		<div class="card table-list-card">
			<div class="card-body">
				<div class="table-top">
					<div class="search-set">
						<div class="search-input">
							<a href="" class="btn btn-searchset"><i data-feather="search" class="feather-search"></i></a>
						</div>
					</div>
				</div>

				<div class="table-responsive">
					<table class="table datanew" data-order='[]'>
						<thead>
							<tr>
								<th>{{ __('Supplier') }}</th>
								<th>{{ __('Phone') }}</th>
								<th>{{ __('City') }}</th>
								<th>{{ __('You owe') }}</th>
								<th>{{ __('Status') }}</th>
								<th class="no-sort text-center">{{ __('Action') }}</th>
							</tr>
						</thead>
						<tbody>
							@foreach($suppliers as $supplier)
							@php $balance = round((float) ($supplier->balance ?? 0), 2); @endphp
							<tr>
								<td>
									{{ $supplier->name }}
									@if($supplier->company)<span class="sup-sub">{{ $supplier->company }}</span>@endif
								</td>
								<td>{{ $supplier->phone ?: '-' }}</td>
								<td>{{ $supplier->city ?: '-' }}</td>
								<td data-order="{{ $balance }}">
									@if($balance > 0)
										<span class="bal-owe">{{ $symbol }} {{ number_format($balance, 2) }}</span>
										<span class="sup-sub">{{ __('to pay') }}</span>
									@elseif($balance < 0)
										<span class="bal-advance">{{ $symbol }} {{ number_format(abs($balance), 2) }}</span>
										<span class="sup-sub">{{ __('advance paid') }}</span>
									@else
										<span class="text-muted">{{ $symbol }} 0.00</span>
									@endif
								</td>
								<td>
									@if($supplier->is_active)
										<span class="badge badge-linesuccess">{{ __('Active') }}</span>
									@else
										<span class="badge badge-linedanger">{{ __('Inactive') }}</span>
									@endif
								</td>
								<td class="action-table-data text-center">
									<div class="edit-delete-action">
										<a href="{{ route('suppliers.ledger', $supplier) }}" class="me-2 p-2" title="{{ __('Ledger') }}">
											<i data-feather="file-text" class="feather-file-text"></i>
										</a>
										@if($canManage)
										<a data-bs-toggle="modal" data-bs-target="#edit-supplier" title="{{ __('Edit supplier') }}" class="p-2"
											data-supplier-edit data-id="{{ $supplier->id }}"
											data-name="{{ $supplier->name }}" data-company="{{ $supplier->company }}"
											data-phone="{{ $supplier->phone }}" data-email="{{ $supplier->email }}"
											data-address="{{ $supplier->address }}" data-city="{{ $supplier->city }}"
											data-notes="{{ $supplier->notes }}" data-active="{{ $supplier->is_active ? 1 : 0 }}">
											<i data-feather="edit" class="feather-edit"></i>
										</a>
										@endif
									</div>
								</td>
							</tr>
							@endforeach
						</tbody>
					</table>
				</div>
			</div>
		</div>

	</div>
</div>

@if($canManage)
{{-- ===================== Add supplier modal ===================== --}}
<div class="modal fade" id="add-supplier" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered custom-modal-two">
		<div class="modal-content">
			<div class="page-wrapper-new p-0">
				<div class="content">
					<div class="modal-header border-0 custom-modal-header">
						<div class="page-title"><h4>{{ __('Add Supplier') }}</h4></div>
						<button type="button" class="close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
					</div>
					<div class="modal-body custom-modal-body">

						@if($addOld && $errors->any())
						<div class="alert alert-danger">
							<ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
						</div>
						@endif

						<form action="{{ route('suppliers.store') }}" method="POST">
							@csrf
							<input type="hidden" name="_form" value="add-supplier">

							<div class="row">
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Name') }} <span class="required-star">*</span></label>
										<input type="text" name="name" class="form-control" maxlength="255" required
											value="{{ $addOld ? old('name') : '' }}">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Company') }}</label>
										<input type="text" name="company" class="form-control" maxlength="255"
											value="{{ $addOld ? old('company') : '' }}">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Phone') }}</label>
										<input type="text" name="phone" class="form-control" inputmode="tel" maxlength="20"
											placeholder="03001234567" value="{{ $addOld ? old('phone') : '' }}">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Email') }}</label>
										<input type="email" name="email" class="form-control" maxlength="255"
											value="{{ $addOld ? old('email') : '' }}">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('City') }}</label>
										<input type="text" name="city" class="form-control" maxlength="100" value="{{ $addOld ? old('city') : '' }}">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Address') }}</label>
										<input type="text" name="address" class="form-control" maxlength="500" value="{{ $addOld ? old('address') : '' }}">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Opening balance (:value)', ['value' => $symbol]) }}</label>
										<input type="number" name="opening_balance" class="form-control" min="0" step="0.01"
											placeholder="0.00" value="{{ $addOld ? old('opening_balance') : '' }}">
										<span class="field-note">{{ __('What you already owe this supplier from your old records.') }}</span>
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Status') }}</label>
										<select class="select" name="is_active">
											<option value="1" @selected(! $addOld || old('is_active') === '1')>{{ __('Active') }}</option>
											<option value="0" @selected($addOld && old('is_active') === '0')>{{ __('Inactive') }}</option>
										</select>
									</div>
								</div>
								<div class="col-lg-12">
									<div class="input-blocks">
										<label>{{ __('Notes') }}</label>
										<input type="text" name="notes" class="form-control" maxlength="500" value="{{ $addOld ? old('notes') : '' }}">
									</div>
								</div>
							</div>
							<div class="modal-footer-btn">
								<button type="button" class="btn btn-cancel me-2" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
								<button type="submit" class="btn btn-submit">{{ __('Add supplier') }}</button>
							</div>
						</form>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

{{-- ===================== Edit supplier modal ===================== --}}
<div class="modal fade" id="edit-supplier" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered custom-modal-two">
		<div class="modal-content">
			<div class="page-wrapper-new p-0">
				<div class="content">
					<div class="modal-header border-0 custom-modal-header">
						<div class="page-title"><h4>{{ __('Edit Supplier') }}</h4></div>
						<button type="button" class="close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
					</div>
					<div class="modal-body custom-modal-body">

						@if($editOld && $errors->any())
						<div class="alert alert-danger">
							<ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
						</div>
						@endif

						<form id="edit-supplier-form" method="POST" action="#">
							@csrf
							@method('PUT')
							<input type="hidden" name="_form" value="edit-supplier">
							<input type="hidden" name="_id" id="edit-supplier-id" value="{{ $editOld ? old('_id') : '' }}">

							<div class="row">
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Name') }} <span class="required-star">*</span></label>
										<input type="text" name="name" id="edit-supplier-name" class="form-control" maxlength="255" required>
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Company') }}</label>
										<input type="text" name="company" id="edit-supplier-company" class="form-control" maxlength="255">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Phone') }}</label>
										<input type="text" name="phone" id="edit-supplier-phone" class="form-control" inputmode="tel" maxlength="20" placeholder="03001234567">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Email') }}</label>
										<input type="email" name="email" id="edit-supplier-email" class="form-control" maxlength="255">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('City') }}</label>
										<input type="text" name="city" id="edit-supplier-city" class="form-control" maxlength="100">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Address') }}</label>
										<input type="text" name="address" id="edit-supplier-address" class="form-control" maxlength="500">
									</div>
								</div>
								<div class="col-lg-6">
									<div class="input-blocks">
										<label>{{ __('Status') }}</label>
										<select class="select" name="is_active" id="edit-supplier-status">
											<option value="1">{{ __('Active') }}</option>
											<option value="0">{{ __('Inactive') }}</option>
										</select>
										<span class="field-note">{{ __('The balance is not changed here; it only moves through the ledger.') }}</span>
									</div>
								</div>
								<div class="col-lg-12">
									<div class="input-blocks">
										<label>{{ __('Notes') }}</label>
										<input type="text" name="notes" id="edit-supplier-notes" class="form-control" maxlength="500">
									</div>
								</div>
							</div>
							<div class="modal-footer-btn">
								<button type="button" class="btn btn-cancel me-2" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
								<button type="submit" class="btn btn-submit">{{ __('Save changes') }}</button>
							</div>
						</form>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('assets/js/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('assets/js/dataTables.bootstrap5.min.js') }}"></script>
<script src="{{ asset('assets/plugins/select2/js/select2.min.js') }}"></script>
@if($canManage)
<script>
	document.addEventListener('DOMContentLoaded', function () {
		var baseUrl = "{{ url('/suppliers') }}/";
		var fields  = ['name', 'company', 'phone', 'email', 'city', 'address', 'notes'];

		function setValue(id, value) {
			var el = document.getElementById(id);
			if (el) el.value = value == null ? '' : value;
		}

		function setStatus(value) {
			setValue('edit-supplier-status', String(value));
			if (window.jQuery) window.jQuery('#edit-supplier-status').trigger('change');
		}

		document.getElementById('add-supplier').addEventListener('hidden.bs.modal', function () {
			this.querySelector('form').reset();
		});

		// Edit icons fill the modal (works after table search or pagination too).
		document.addEventListener('click', function (e) {
			var edit = e.target.closest('[data-supplier-edit]');
			if (!edit) return;

			setValue('edit-supplier-id', edit.dataset.id);
			document.getElementById('edit-supplier-form').action = baseUrl + edit.dataset.id;
			fields.forEach(function (f) { setValue('edit-supplier-' + f, edit.dataset[f]); });
			setStatus(edit.dataset.active);
		});

		// Reopen the same modal when validation fails.
		@if ($errors->any() && in_array(old('_form'), ['add-supplier', 'edit-supplier'], true))
		var failed = document.getElementById(@json(old('_form')));
		if (failed && window.bootstrap) {
			@if (old('_form') === 'edit-supplier')
			var old = @json($oldEdit);
			document.getElementById('edit-supplier-form').action = baseUrl + @json(old('_id'));
			fields.forEach(function (f) { setValue('edit-supplier-' + f, old[f]); });
			setStatus(@json(old('is_active')));
			@endif
			new bootstrap.Modal(failed).show();
		}
		@endif
	});
</script>
@endif
@endpush
