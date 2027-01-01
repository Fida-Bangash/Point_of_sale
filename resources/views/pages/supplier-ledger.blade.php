@extends('layouts.app')

@section('title', __('Supplier account'))

@push('styles')
<style>
	.sl-head { display: flex; flex-wrap: wrap; gap: 16px; justify-content: space-between; align-items: flex-start; }
	.sl-balance { padding: 16px 22px; border-radius: 12px; border: 1px solid #edf0f4; background: #fff; min-width: 220px; }
	.sl-balance h3 { margin: 0; font-size: 24px; font-weight: 700; }
	.sl-balance p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
	.sl-owe { color: #b42318; }
	.sl-advance { color: #0d7a55; }
	.sl-sub { color: #6b7280; font-size: 13px; }
	.amt-up { color: #b42318; font-weight: 600; }
	.amt-down { color: #0d7a55; font-weight: 600; }
	.field-note { display: block; margin-top: 4px; color: #6b7280; font-size: 12px; }
	@media print { .sl-actions, .page-btn, .alert { display: none !important; } }
</style>
@endpush

@section('content')
@php $symbol = $shop->currency_symbol ?: 'Rs'; @endphp
<div class="page-wrapper">
	<div class="content">

		@if(session('status'))
		<div class="alert alert-success alert-dismissible fade show" role="alert">
			{{ session('status') }}
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
		</div>
		@endif

		@if($errors->any() && ! old('_form'))
		<div class="alert alert-danger">{{ $errors->first() }}</div>
		@endif

		<div class="page-header">
			<div class="page-title">
				<h4>{{ $supplier->name }}</h4>
				<h6>{{ __('Supplier account') }} @unless($supplier->is_active) <span class="badge badge-linedanger ms-1">{{ __('Inactive') }}</span> @endunless</h6>
			</div>
			<div class="page-btn d-flex gap-2 d-print-none">
				@if($canBuy)
				<a href="{{ route('purchases.create', ['supplier_id' => $supplier->id]) }}" class="btn btn-primary">{{ __('New purchase') }}</a>
				@endif
				@if($canPay)
				<button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#pay-supplier">{{ __('Pay supplier') }}</button>
				@endif
				<a href="{{ route('suppliers') }}" class="btn btn-outline-secondary">{{ __('Back to suppliers') }}</a>
				<button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
			</div>
		</div>

		<div class="card"><div class="card-body sl-head">
			<div class="sl-sub">
				@if($supplier->company)<div><strong>{{ $supplier->company }}</strong></div>@endif
				<div>{{ __('Phone') }}: {{ $supplier->phone ?: '-' }}</div>
				@if($supplier->email)<div>{{ __('Email') }}: {{ $supplier->email }}</div>@endif
				@if($supplier->city || $supplier->address)<div>{{ collect([$supplier->address, $supplier->city])->filter()->implode(', ') }}</div>@endif
				@if($supplier->notes)<div class="mt-1">{{ $supplier->notes }}</div>@endif
			</div>
			<div class="sl-balance">
				@if($balance > 0)
					<h3 class="sl-owe">{{ $symbol }} {{ number_format($balance, 2) }}</h3><p>{{ __('You owe this supplier') }}</p>
				@elseif($balance < 0)
					<h3 class="sl-advance">{{ $symbol }} {{ number_format(abs($balance), 2) }}</h3><p>{{ __('Advance paid to this supplier') }}</p>
				@else
					<h3>{{ $symbol }} 0.00</h3><p>{{ __('Nothing owed') }}</p>
				@endif
			</div>
		</div></div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Note') }}</th><th>{{ __('By') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Balance') }}</th></tr></thead>
				<tbody>
				@forelse($rows as $row)
					@php $e = $row['entry']; $amount = (float) $e->amount; @endphp
					<tr>
						<td>{{ $e->entry_date?->translatedFormat('d M Y, h:i A') }}</td>
						<td>{{ $e->typeLabel() }}</td>
						<td>
							{{ \App\Support\Language::note($e->note) ?: '-' }}
							@if($e->ref_uuid && isset($links[$e->ref_uuid]))
								<a href="{{ route('purchases.show', $links[$e->ref_uuid]) }}" class="ms-1 d-print-none">{{ __('View') }}</a>
							@endif
						</td>
						<td>{{ $e->user?->name ?: '-' }}</td>
						<td class="text-end {{ $amount >= 0 ? 'amt-up' : 'amt-down' }}">{{ $amount >= 0 ? '+' : '-' }} {{ $symbol }} {{ number_format(abs($amount), 2) }}</td>
						<td class="text-end">{{ $symbol }} {{ number_format($row['balance'], 2) }}</td>
					</tr>
				@empty
					<tr><td colspan="6" class="text-center text-muted">{{ __('No entries yet. Purchases and payments will show here.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<small class="text-muted">+ {{ __('means you owe the supplier more (opening balance, purchases, refunds received). − means you owe less (payments, goods sent back).') }}</small>
		</div></div>

	</div>
</div>

@if($canPay)
<div class="modal fade" id="pay-supplier" tabindex="-1" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<form method="POST" action="{{ route('suppliers.payments.store', $supplier) }}">
				@csrf
				<input type="hidden" name="_form" value="pay-supplier">
				<div class="modal-header">
					<h4 class="modal-title">{{ __('Pay :supplier', ['supplier' => $supplier->name]) }}</h4>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
				</div>
				<div class="modal-body">
					@if(old('_form') === 'pay-supplier' && $errors->any())
					<div class="alert alert-danger">{{ $errors->first() }}</div>
					@endif
					<div class="mb-3">
						<label class="form-label">{{ __('Amount') }} <span class="text-danger">*</span></label>
						<input type="number" step="0.01" min="0.01" name="amount" class="form-control" required
							value="{{ old('amount', $balance > 0 ? number_format($balance, 2, '.', '') : '') }}">
						<span class="field-note">{{ __('You owe :value :balance. Paying more is kept as an advance.', ['value' => $symbol, 'balance' => number_format(max($balance, 0), 2)]) }}</span>
					</div>
					<div class="mb-3">
						<label class="form-label">{{ __('Paid from') }} <span class="text-danger">*</span></label>
						<select name="money_account_id" class="form-select" required>
							@foreach($accounts as $acc)
							<option value="{{ $acc->id }}" @selected((int) old('money_account_id') === $acc->id)>{{ $acc->name }}</option>
							@endforeach
						</select>
						<span class="field-note">{{ __('The money leaves this account. Paying from the Till needs an open day.') }}</span>
					</div>
					<div class="mb-0">
						<label class="form-label">{{ __('Note') }}</label>
						<input type="text" name="note" maxlength="200" class="form-control" value="{{ old('note') }}" placeholder="{{ __('e.g. cheque no, paid to salesman') }}">
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
					<button type="submit" class="btn btn-success">{{ __('Save payment') }}</button>
				</div>
			</form>
		</div>
	</div>
</div>
@endif
@endsection

@push('scripts')
@if(old('_form') === 'pay-supplier' && $errors->any())
<script>
	document.addEventListener('DOMContentLoaded', function () {
		bootstrap.Modal.getOrCreateInstance(document.getElementById('pay-supplier')).show();
	});
</script>
@endif
@endpush
