@extends('layouts.app')

@section('title', __('Credit / Debit Notes'))

@push('styles')
<style>
	.nt-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
	.nt-switch { display: inline-flex; padding: 4px; border-radius: 10px; background: #f1f3f6; }
	.nt-switch label { margin: 0; cursor: pointer; }
	.nt-switch input, .nt-kind input { position: absolute; opacity: 0; pointer-events: none; }
	.nt-switch span { display: block; padding: 7px 20px; border-radius: 8px; font-size: 13.5px; font-weight: 650; color: #5b6472; }
	.nt-switch input:checked + span { background: #fff; color: #0e1628; box-shadow: 0 1px 3px rgba(15, 23, 42, .15); }
	.nt-switch input:focus-visible + span, .nt-kind input:focus-visible + .nt-kind-box { outline: 2px solid var(--pp-gold-bg, #8a6420); outline-offset: 2px; }
	.nt-kinds { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; margin-bottom: 20px; }
	.nt-kind { margin: 0; cursor: pointer; }
	.nt-kind-box { display: flex; align-items: center; gap: 14px; height: 100%; padding: 14px 16px; border: 1.5px solid #e5e7eb; border-radius: 12px; background: #fff; }
	.nt-kind-box b, .nt-kind-box strong, .nt-kind-box small { display: block; }
	.nt-kind-box b { font-size: 15px; color: #0e1628; }
	.nt-kind-box strong { font-size: 13px; font-weight: 650; }
	.nt-kind-box small { color: #6b7280; font-size: 12px; }
	.nt-ico { display: flex; align-items: center; justify-content: center; flex: 0 0 42px; height: 42px; border-radius: 10px; }
	.nt-ico svg { width: 20px; height: 20px; }
	.nt-kind.credit .nt-ico { background: #e7f6ec; color: #067647; }
	.nt-kind.debit .nt-ico { background: #fff4e5; color: #b54708; }
	.nt-kind.credit strong { color: #067647; }
	.nt-kind.debit strong { color: #b54708; }
	.nt-kind.credit input:checked + .nt-kind-box { border-color: #067647; background: #f3fbf6; }
	.nt-kind.debit input:checked + .nt-kind-box { border-color: #b54708; background: #fffaf2; }
	.nt-check { display: none; align-items: center; justify-content: center; flex: 0 0 24px; height: 24px; margin-left: auto; border-radius: 50%; background: #e7f6ec; color: #067647; font-weight: 700; }
	.nt-kind.debit .nt-check { background: #fff4e5; color: #b54708; }
	.nt-kind input:checked + .nt-kind-box .nt-check { display: flex; }
	.nt-amount { position: relative; }
	.nt-amount span { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #6b7280; font-weight: 650; }
	.nt-amount input { padding-left: 46px; font-weight: 700; }
	.nt-tag { display: inline-block; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 650; white-space: nowrap; }
	.nt-tag.credit { background: #e7f6ec; color: #067647; }
	.nt-tag.debit { background: #fff4e5; color: #b54708; }
	.nt-filters { display: flex; flex-wrap: wrap; gap: 8px 20px; margin-bottom: 16px; }
	.nt-filters > div { display: flex; flex-wrap: wrap; gap: 6px; }
</style>
@endpush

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
				<h4>{{ __('Credit / Debit Notes') }}</h4>
				<h6>{{ __('Change an account balance without goods or money: a price difference, short supply, a goodwill allowance, a missed charge') }}</h6>
			</div>
		</div>

		@unless($counterPc)
		<div class="card"><div class="card-body">
			<form method="POST" action="{{ route('account-notes.store') }}" id="nt-form">
				@csrf
				<div class="nt-top">
					<h5 class="mb-0">{{ __('Issue a note') }}</h5>
					<div class="nt-switch" role="radiogroup" aria-label="{{ __('For') }}">
						@foreach(['customer' => __('Customer'), 'supplier' => __('Supplier')] as $k => $l)
						<label><input type="radio" name="party" value="{{ $k }}" @checked($party === $k)><span>{{ $l }}</span></label>
						@endforeach
					</div>
				</div>

				<div class="nt-kinds" role="radiogroup" aria-label="{{ __('Note') }}">
					@foreach(['credit' => __('Credit note'), 'debit' => __('Debit note')] as $k => $l)
					<label class="nt-kind {{ $k }}">
						<input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k)>
						<span class="nt-kind-box">
							<span class="nt-ico"><i data-feather="{{ $k === 'credit' ? 'minus-circle' : 'plus-circle' }}"></i></span>
							<span><b>{{ $l }}</b><strong data-effect="{{ $k }}"></strong><small data-example="{{ $k }}"></small></span>
							<span class="nt-check" aria-hidden="true">✓</span>
						</span>
					</label>
					@endforeach
				</div>

				<div class="row g-3">
					<div class="col-lg-5 col-md-6" data-party="customer"><label class="form-label">{{ __('Customer') }} <span class="text-danger">*</span></label>
						<select name="customer_id" class="form-select"><option value="">{{ __('Choose…') }}</option>
							@foreach($customers as $c)<option value="{{ $c->id }}" @selected((int) old('customer_id', $prefill['customer_id'] ?? 0) === $c->id)>{{ $c->name }}{{ $c->phone ? ' · ' . $c->phone : '' }}</option>@endforeach
						</select></div>
					<div class="col-lg-5 col-md-6" data-party="supplier"><label class="form-label">{{ __('Supplier') }} <span class="text-danger">*</span></label>
						<select name="supplier_id" class="form-select"><option value="">{{ __('Choose…') }}</option>
							@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) old('supplier_id', $prefill['supplier_id'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach
						</select></div>
					<div class="col-lg-3 col-md-6"><label class="form-label">{{ __('Amount') }} <span class="text-danger">*</span></label>
						<div class="nt-amount"><span>{{ $symbol }}</span><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}" placeholder="0.00"></div></div>
					<div class="col-lg-2 col-md-6"><label class="form-label">{{ __('Date') }}</label><input type="date" name="note_date" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('note_date', now()->toDateString()) }}"></div>
					<div class="col-lg-2 col-md-6"><label class="form-label">{{ __('Bill / invoice no') }}</label><input type="text" name="reference" maxlength="60" class="form-control" value="{{ old('reference') }}" placeholder="{{ __('Optional') }}"></div>
					<div class="col-lg-9"><label class="form-label">{{ __('Reason') }} <span class="text-danger">*</span></label><input type="text" name="reason" maxlength="500" class="form-control" required value="{{ old('reason') }}" placeholder="{{ __('e.g. rate difference on bill 1234') }}"></div>
					<div class="col-lg-3 d-flex align-items-end"><button class="btn btn-primary w-100" id="nt-submit">{{ __('Issue note') }}</button></div>
				</div>
			</form>
		</div></div>
		@endunless

		<div class="card"><div class="card-body">
			<div class="nt-filters"><div>
				@foreach(['' => __('All'), 'customer' => __('Customers'), 'supplier' => __('Suppliers')] as $k => $l)
				<a href="{{ route('account-notes', array_filter(['party' => $k, 'kind' => $filters['kind'] ?? null])) }}" class="btn btn-sm {{ ($filters['party'] ?? '') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
				@endforeach
				</div><div>
				@foreach(['' => __('Both'), 'credit' => __('Credit notes'), 'debit' => __('Debit notes')] as $k => $l)
				<a href="{{ route('account-notes', array_filter(['party' => $filters['party'] ?? null, 'kind' => $k])) }}" class="btn btn-sm {{ ($filters['kind'] ?? '') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
				@endforeach
			</div></div>
			<div class="table-responsive"><table class="table">
				<thead><tr><th>{{ __('Date') }}</th><th>{{ __('Note') }}</th><th>{{ __('For') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Effect') }}</th><th class="text-end">{{ __('Amount') }}</th><th></th></tr></thead>
				<tbody>
				@forelse($notes as $n)
					<tr>
						<td class="text-nowrap">{{ $n->note_date->translatedFormat('d M Y') }}</td>
						<td><span class="nt-tag {{ $n->kind }}">{{ $n->kind === 'credit' ? __('Credit note') : __('Debit note') }}</span><small class="d-block text-muted mt-1">{{ $n->note_no }}</small></td>
						<td><b>{{ $n->partyName() }}</b><small class="d-block text-muted">{{ __(ucfirst($n->party)) }}</small></td>
						<td>{{ $n->reason }}@if($n->reference)<small class="d-block text-muted">{{ __('Bill :reference', ['reference' => $n->reference]) }}</small>@endif</td>
						<td>{{ $n->effectText() }}</td>
						<td class="text-end text-nowrap fw-bold">{{ $money($n->amount) }}</td>
						<td><a href="{{ route('account-notes.show', $n) }}" class="btn btn-sm btn-outline-primary">{{ __('View') }}</a></td>
					</tr>
				@empty
					<tr><td colspan="7" class="text-center text-muted py-4">{{ __('No notes yet.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			{{ $notes->links() }}
			<small class="d-block mt-2 text-muted">{{ __('A note cannot be changed. To undo one, issue the opposite note for the same amount.') }}</small>
		</div></div>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const form = document.getElementById('nt-form');
	if (!form) return;
	const text = {
		customer: {
			credit: [__('The customer owes less'), __('Price reduced, damaged item kept, goodwill')],
			debit: [__('The customer owes more'), __('A charge that was missed on a bill')],
		},
		supplier: {
			debit: [__('You owe the supplier less'), __('Short supply, rate difference')],
			credit: [__('You owe the supplier more'), __('A charge the supplier missed on a bill')],
		},
	};
	const show = () => {
		const party = form.elements.party.value, kind = form.elements.kind.value;
		form.querySelectorAll('[data-party]').forEach(el => { el.style.display = el.dataset.party === party ? '' : 'none'; });
		form.querySelectorAll('[data-effect]').forEach(el => { el.textContent = text[party][el.dataset.effect][0]; });
		form.querySelectorAll('[data-example]').forEach(el => { el.textContent = text[party][el.dataset.example][1]; });
		document.getElementById('nt-submit').textContent = kind === 'credit' ? __('Issue credit note') : __('Issue debit note');
	};
	form.addEventListener('change', show);
	show();
})();
</script>
@endpush
