@extends('layouts.app')

@section('title', 'Credit / Debit Notes')

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$party  = old('party', $prefill['party'] ?? 'customer');
	$kind   = old('kind', $prefill['kind'] ?? 'credit');
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>Credit / Debit Notes</h4>
				<h6>Change an account balance without goods or money: a price difference, short supply, a goodwill allowance, a missed charge</h6>
			</div>
		</div>

		@unless($counterPc)
		<div class="card"><div class="card-body">
			<h5 class="mb-3">Issue a note</h5>
			<form method="POST" action="{{ route('account-notes.store') }}" class="row g-3" id="nt-form">
				@csrf
				<div class="col-lg-3"><label class="form-label">For</label>
					<select name="party" id="nt-party" class="form-select">
						<option value="customer" @selected($party === 'customer')>A customer</option>
						<option value="supplier" @selected($party === 'supplier')>A supplier</option>
					</select></div>
				<div class="col-lg-4" data-party="customer"><label class="form-label">Customer</label>
					<select name="customer_id" class="form-select"><option value="">Choose…</option>
						@foreach($customers as $c)<option value="{{ $c->id }}" @selected((int) old('customer_id', $prefill['customer_id'] ?? 0) === $c->id)>{{ $c->name }}{{ $c->phone ? ' · ' . $c->phone : '' }}</option>@endforeach
					</select></div>
				<div class="col-lg-4" data-party="supplier"><label class="form-label">Supplier</label>
					<select name="supplier_id" class="form-select"><option value="">Choose…</option>
						@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) old('supplier_id', $prefill['supplier_id'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach
					</select></div>
				<div class="col-lg-5"><label class="form-label">Note</label>
					<select name="kind" id="nt-kind" class="form-select">
						<option value="credit" @selected($kind === 'credit')></option>
						<option value="debit" @selected($kind === 'debit')></option>
					</select></div>
				<div class="col-lg-2"><label class="form-label">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}"></div>
				<div class="col-lg-5"><label class="form-label">Reason <span class="text-danger">*</span></label><input type="text" name="reason" maxlength="500" class="form-control" required value="{{ old('reason') }}" placeholder="e.g. rate difference on bill 1234"></div>
				<div class="col-lg-2"><label class="form-label">Bill / invoice no</label><input type="text" name="reference" maxlength="60" class="form-control" value="{{ old('reference') }}"></div>
				<div class="col-lg-2"><label class="form-label">Date</label><input type="date" name="note_date" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('note_date', now()->toDateString()) }}"></div>
				<div class="col-lg-1 d-flex align-items-end"><button class="btn btn-primary w-100">Issue</button></div>
			</form>
		</div></div>
		@endunless

		<div class="card"><div class="card-body">
			<div class="d-flex gap-2 mb-3 flex-wrap">
				@foreach(['' => 'All', 'customer' => 'Customers', 'supplier' => 'Suppliers'] as $k => $l)
				<a href="{{ route('account-notes', array_filter(['party' => $k, 'kind' => $filters['kind'] ?? null])) }}" class="btn btn-sm {{ ($filters['party'] ?? '') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
				@endforeach
				<span class="mx-2"></span>
				@foreach(['' => 'Credit & debit', 'credit' => 'Credit notes', 'debit' => 'Debit notes'] as $k => $l)
				<a href="{{ route('account-notes', array_filter(['party' => $filters['party'] ?? null, 'kind' => $k])) }}" class="btn btn-sm {{ ($filters['kind'] ?? '') === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $l }}</a>
				@endforeach
			</div>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>Date</th><th>Note</th><th>For</th><th>Effect</th><th class="text-end">Amount</th><th>Reason</th><th></th></tr></thead>
				<tbody>
				@forelse($notes as $n)
					<tr>
						<td class="text-nowrap">{{ $n->note_date->format('d M Y') }}</td>
						<td>{{ $n->note_no }}<small class="d-block text-muted">{{ $n->kind === 'credit' ? 'Credit note' : 'Debit note' }}</small></td>
						<td>{{ $n->partyName() }}<small class="d-block text-muted">{{ ucfirst($n->party) }}</small></td>
						<td>{{ $n->effectText() }}</td>
						<td class="text-end">{{ $money($n->amount) }}</td>
						<td>{{ $n->reason }}@if($n->reference)<small class="d-block text-muted">Ref {{ $n->reference }}</small>@endif</td>
						<td><a href="{{ route('account-notes.show', $n) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
					</tr>
				@empty
					<tr><td colspan="7" class="text-center text-muted py-4">No notes yet.</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<div class="mt-2">{{ $notes->links() }}</div>
			<small class="text-muted">A note cannot be changed. To undo one, issue the opposite note for the same amount.</small>
		</div></div>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const party = document.getElementById('nt-party'), kind = document.getElementById('nt-kind');
	if (!party) return;
	const text = {
		customer: { credit: 'Credit note — the customer owes less', debit: 'Debit note — the customer owes more' },
		supplier: { credit: 'Credit note (from the supplier) — you owe more', debit: 'Debit note (to the supplier) — you owe less' },
	};
	const show = () => {
		document.querySelectorAll('[data-party]').forEach(el => el.style.display = el.dataset.party === party.value ? '' : 'none');
		kind.querySelectorAll('option').forEach(o => o.textContent = text[party.value][o.value]);
	};
	party.addEventListener('change', show);
	show();
})();
</script>
@endpush
