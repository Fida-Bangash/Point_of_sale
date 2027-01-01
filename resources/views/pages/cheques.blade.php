@extends('layouts.app')

@section('title', __('Cheque Register'))

@push('styles')
<style>
	.cq-sub { display: block; color: #6b7280; font-size: 12px; }
	.cq-late { color: #b42318; font-weight: 600; }
</style>
@endpush

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$dir    = old('direction', 'in');
	$party  = old('party', 'customer');
	$bankId = $accounts->firstWhere('type', 'bank')?->id;
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Cheque Register') }}</h4>
				<h6>{{ __('Cheques received and issued. Money and balances change only when a cheque clears.') }}</h6>
			</div>
		</div>

		<div class="row g-3 mb-3">
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('To receive (in hand / deposited)') }}</div><h3 class="mb-0 text-success">{{ $money($totals['in']) }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Issued, not yet cleared') }}</div><h3 class="mb-0 text-danger">{{ $money($totals['out']) }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Due today or overdue') }}</div><h3 class="mb-0">{{ $totals['due'] }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Bounced') }}</div><h3 class="mb-0 {{ $totals['bounced'] ? 'text-danger' : '' }}">{{ $totals['bounced'] }}</h3></div></div></div>
		</div>

		@unless($counterPc)
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ __('Add a cheque') }}</h5>
			<form method="POST" action="{{ route('cheques.store') }}" class="row g-3" id="cq-form">
				@csrf
				<div class="col-lg-2"><label class="form-label">{{ __('Cheque') }}</label>
					<select name="direction" id="cq-dir" class="form-select">
						<option value="in" @selected($dir === 'in')>{{ __('Received') }}</option>
						<option value="out" @selected($dir === 'out')>{{ __('Issued (given)') }}</option>
					</select></div>
				<div class="col-lg-2"><label class="form-label">{{ __('From / to') }}</label>
					<select name="party" id="cq-party" class="form-select">
						<option value="customer" data-dir="in" @selected($party === 'customer')>{{ __('Customer') }}</option>
						<option value="supplier" data-dir="out" @selected($party === 'supplier')>{{ __('Supplier') }}</option>
						<option value="other" @selected($party === 'other')>{{ __('Someone else') }}</option>
					</select></div>
				<div class="col-lg-3" data-party="customer"><label class="form-label">{{ __('Customer') }}</label>
					<select name="customer_id" class="form-select"><option value="">{{ __('Choose…') }}</option>
						@foreach($customers as $c)<option value="{{ $c->id }}" @selected((int) old('customer_id') === $c->id)>{{ $c->name }}{{ $c->phone ? ' · ' . $c->phone : '' }}</option>@endforeach
					</select></div>
				<div class="col-lg-3" data-party="supplier"><label class="form-label">{{ __('Supplier') }}</label>
					<select name="supplier_id" class="form-select"><option value="">{{ __('Choose…') }}</option>
						@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) old('supplier_id') === $s->id)>{{ $s->name }}</option>@endforeach
					</select></div>
				<div class="col-lg-3" data-party="other"><label class="form-label">{{ __('Name') }}</label>
					<input type="text" name="party_name" maxlength="255" class="form-control" value="{{ old('party_name') }}"></div>
				<div class="col-lg-2"><label class="form-label">{{ __('Cheque no') }} <span class="text-danger">*</span></label><input type="text" name="cheque_no" maxlength="40" class="form-control" required value="{{ old('cheque_no') }}"></div>
				<div class="col-lg-3"><label class="form-label">{{ __('Bank') }}</label><input type="text" name="bank_name" maxlength="100" class="form-control" value="{{ old('bank_name') }}" placeholder="{{ __('e.g. HBL Saddar') }}"></div>
				<div class="col-lg-2"><label class="form-label">{{ __('Amount') }}</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}"></div>
				<div class="col-lg-2"><label class="form-label">{{ __('Cheque date') }}</label><input type="date" name="cheque_date" class="form-control" required value="{{ old('cheque_date', now()->toDateString()) }}"></div>
				<div class="col-lg-3"><label class="form-label">{{ __('Bank account') }} <small class="text-muted">{{ __('(yours)') }}</small></label>
					<select name="money_account_id" class="form-select"><option value="">{{ __('Choose later') }}</option>
						@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((int) old('money_account_id', $bankId) === $a->id)>{{ $a->name }}</option>@endforeach
					</select></div>
				<div class="col-lg-4"><label class="form-label">{{ __('Note') }}</label><input type="text" name="note" maxlength="500" class="form-control" value="{{ old('note') }}"></div>
				<div class="col-lg-2 d-flex align-items-end"><button class="btn btn-primary w-100">{{ __('Add cheque') }}</button></div>
			</form>
		</div></div>
		@endunless

		<div class="card"><div class="card-body">
			<div class="d-flex gap-2 mb-3 flex-wrap">
				@foreach(['open' => __('Open'), 'pending' => __('In hand'), 'deposited' => __('Deposited'), 'cleared' => __('Cleared'), 'bounced' => __('Bounced'), 'cancelled' => __('Cancelled'), 'all' => __('All')] as $k => $l)
				<a href="{{ route('cheques', array_filter(['status' => $k, 'direction' => $filters['direction'] ?? null])) }}" class="btn btn-sm {{ $status === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
				@endforeach
				<span class="mx-2"></span>
				@foreach(['' => __('Both'), 'in' => __('Received'), 'out' => __('Issued')] as $k => $l)
				<a href="{{ route('cheques', array_filter(['status' => $status, 'direction' => $k])) }}" class="btn btn-sm {{ ($filters['direction'] ?? '') === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $l }}</a>
				@endforeach
			</div>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('Cheque date') }}</th><th>{{ __('Cheque') }}</th><th>{{ __('From / to') }}</th><th class="text-end">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
				<tbody>
				@forelse($cheques as $q)
					<tr>
						<td class="text-nowrap {{ $q->isDue() ? 'cq-late' : '' }}">{{ $q->cheque_date->translatedFormat('d M Y') }}
							@if($q->isDue())<span class="cq-sub">{{ $q->cheque_date->isToday() ? __('Due today') : __(':time overdue', ['time' => $q->cheque_date->diffForHumans(today(), ['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE])]) }}</span>@endif</td>
						<td>#{{ $q->cheque_no }} <span class="badge {{ $q->direction === 'in' ? 'bg-success' : 'bg-danger' }}">{{ $q->direction === 'in' ? __('Received') : __('Issued') }}</span>
							<span class="cq-sub">{{ $q->bank_name }}{{ $q->account ? ' → ' . $q->account->name : '' }}</span></td>
						<td>{{ $q->partyLabel() }}<span class="cq-sub">{{ __(ucfirst($q->party)) }}{{ $q->note ? ' · ' . $q->note : '' }}</span></td>
						<td class="text-end">{{ $money($q->amount) }}</td>
						<td><span class="badge {{ $q->statusClass() }}">{{ $q->direction === 'out' && $q->status === 'pending' ? __('Issued') : $q->statusLabel() }}</span>
							@unless($q->isOpen())<span class="cq-sub">{{ $q->status_at?->translatedFormat('d M Y') }}</span>@endunless</td>
						<td class="text-nowrap">
							@if(! $counterPc && $q->isOpen())
							<form method="POST" action="{{ route('cheques.status', $q) }}" class="d-inline-flex gap-1 align-items-center">@csrf
								@if($q->party !== 'customer')
								<select name="money_account_id" class="form-select form-select-sm" style="width:auto" aria-label="{{ __('Bank account') }}">
									@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(($q->money_account_id ?? $bankId) === $a->id)>{{ $a->name }}</option>@endforeach
								</select>
								@endif
								@if($q->direction === 'in' && $q->status === 'pending')
								<button name="status" value="deposited" class="btn btn-sm btn-outline-info">{{ __('Deposited') }}</button>
								@endif
								<button name="status" value="cleared" class="btn btn-sm btn-success" data-confirm-danger="no" data-confirm="{{ __('Mark cheque #:cheque_no cleared? :account', ['cheque_no' => $q->cheque_no, 'account' => $q->party === 'customer' ? __('It is counted as the customer\'s payment.') : ($q->party === 'supplier' ? __('It is counted as a payment to the supplier.') : __('It is counted on the bank account.'))]) }}">{{ __('Cleared') }}</button>
								<button name="status" value="bounced" class="btn btn-sm btn-outline-danger" data-confirm="{{ __('Mark cheque #:cheque_no bounced?', ['cheque_no' => $q->cheque_no]) }}">{{ __('Bounced') }}</button>
								<button name="status" value="cancelled" class="btn btn-sm btn-outline-secondary" data-confirm="{{ __('Cancel cheque #:cheque_no?', ['cheque_no' => $q->cheque_no]) }}">{{ __('Cancel') }}</button>
							</form>
							@elseif($q->status === 'bounced' && $q->party === 'customer' && $q->customer_id)
							<a href="{{ route('account-notes', ['party' => 'customer', 'kind' => 'debit', 'customer_id' => $q->customer_id]) }}" class="btn btn-sm btn-outline-secondary">{{ __('Bank charges → debit note') }}</a>
							@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="6" class="text-center text-muted py-4">{{ __('No cheques here.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<div class="mt-2">{{ $cheques->links() }}</div>
			<small class="text-muted">{{ __('A customer\'s cheque that clears goes to their account as a bank payment (into the bank chosen for the cheque; if that one is switched off, into the account that takes bank payments).') }}</small>
		</div></div>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const dir = document.getElementById('cq-dir'), party = document.getElementById('cq-party');
	if (!dir) return;
	const show = () => {
		party.querySelectorAll('option[data-dir]').forEach(o => o.disabled = o.dataset.dir !== dir.value);
		if (party.selectedOptions[0].disabled) party.value = dir.value === 'in' ? 'customer' : 'supplier';
		document.querySelectorAll('[data-party]').forEach(el => el.style.display = el.dataset.party === party.value ? '' : 'none');
	};
	dir.addEventListener('change', show); party.addEventListener('change', show);
	show();
})();
</script>
@endpush
