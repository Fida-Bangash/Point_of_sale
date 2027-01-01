@extends('layouts.app')

@section('title', __('Accounting'))

@push('styles')
<style>
	.ac-sub { display: block; color: #6b7280; font-size: 12px; }
	.ac-type { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; background: #f3f4f6; color: #374151; }
	.ac-type.asset { background: #e8f1fd; color: #175cd3; }
	.ac-type.liability { background: #fde8e8; color: #b42318; }
	.ac-type.equity { background: #f1e8fd; color: #6941c6; }
	.ac-type.income { background: #e7f6ec; color: #067647; }
	.ac-type.expense { background: #fff4e5; color: #b54708; }
	.ac-rev { text-decoration: line-through; color: #9aa1ad; }
</style>
@endpush

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$h      = $editHead;
	$active = $heads->filter(fn ($r) => $r->head->is_active);
	$kind   = old('kind', 'receive');
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Accounting') }}</h4>
				<h6>{{ __('Heads (capital, loans, assets, other income / expenses) and entries. Sales, purchases, credit and expenses are counted by themselves.') }}</h6>
			</div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('balance-sheet') }}" class="btn btn-outline-primary">{{ __('Balance sheet') }}</a>
				<a href="{{ route('accounts') }}" class="btn btn-outline-secondary">{{ __('Money accounts') }}</a>
			</div>
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Accounting entries are made on the office PC. This counter PC only shows them.') }}</div>
		@endif

		<div class="row g-3">
			<div class="col-lg-5">
				@unless($counterPc)
				<div class="card"><div class="card-body">
					<h5 class="mb-3">{{ __('New entry') }}</h5>
					@if($active->isEmpty())
					<p class="text-muted mb-0">{{ __('Add a head first (e.g. "Owner capital", "Loan from Ali", "Furniture").') }}</p>
					@else
					<form method="POST" action="{{ route('accounting.entries.store') }}" class="row g-2" id="ac-entry">
						@csrf
						<div class="col-12">
							<div class="btn-group w-100" role="group">
								@foreach(array_map('__', \App\Models\JournalEntry::KINDS) as $k => $l)
								<input type="radio" class="btn-check" name="kind" id="ac-k-{{ $k }}" value="{{ $k }}" @checked($kind === $k)>
								<label class="btn btn-outline-primary btn-sm" for="ac-k-{{ $k }}">{{ $l }}</label>
								@endforeach
							</div>
						</div>
						<div class="col-12" data-kind="pay journal"><label class="form-label">{{ __('Debit (paid for / goes to)') }}</label>
							<select name="debit_head_id" class="form-select"><option value="">{{ __('Choose head…') }}</option>
								@foreach($active as $r)<option value="{{ $r->head->id }}" @selected((int) old('debit_head_id') === $r->head->id)>{{ $r->head->name }} ({{ $r->head->typeLabel() }})</option>@endforeach
							</select></div>
						<div class="col-12" data-kind="receive journal"><label class="form-label">{{ __('Credit (came from)') }}</label>
							<select name="credit_head_id" class="form-select"><option value="">{{ __('Choose head…') }}</option>
								@foreach($active as $r)<option value="{{ $r->head->id }}" @selected((int) old('credit_head_id') === $r->head->id)>{{ $r->head->name }} ({{ $r->head->typeLabel() }})</option>@endforeach
							</select></div>
						<div class="col-12" data-kind="receive pay"><label class="form-label">{{ __('Money account') }}</label>
							<select name="money_account_id" class="form-select">@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((int) old('money_account_id') === $a->id)>{{ $a->name }}</option>@endforeach</select></div>
						<div class="col-6"><label class="form-label">{{ __('Amount') }}</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}"></div>
						<div class="col-6"><label class="form-label">{{ __('Date') }}</label><input type="date" name="entry_date" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('entry_date', now()->toDateString()) }}"></div>
						<div class="col-12"><label class="form-label">{{ __('Description') }}</label><input type="text" name="description" maxlength="500" class="form-control" value="{{ old('description') }}"></div>
						<div class="col-12"><button class="btn btn-primary w-100">{{ __('Save entry') }}</button></div>
						<small class="text-muted">{{ __('Money received: e.g. owner put Rs 50,000 in the bank, a loan came in. Money paid: loan repaid, furniture bought, owner took money. Journal: no money moves (e.g. part of a loan turned into capital).') }}</small>
					</form>
					@endif
				</div></div>

				<div class="card"><div class="card-body">
					<h5 class="mb-3">{{ $h ? __('Edit head') : __('New head') }}</h5>
					<form method="POST" action="{{ $h ? route('accounting.heads.update', $h) : route('accounting.heads.store') }}" class="row g-2">
						@csrf
						@if($h) @method('PUT') @endif
						<div class="col-12"><label class="form-label">{{ __('Name') }}</label><input type="text" name="name" maxlength="100" class="form-control" required value="{{ old('name', $h?->name) }}"></div>
						<div class="col-7"><label class="form-label">{{ __('Type') }}</label>
							<select name="type" class="form-select">@foreach(array_map('__', \App\Models\LedgerHead::TYPES) as $k => $l)<option value="{{ $k }}" @selected(old('type', $h?->type) === $k)>{{ $l }}</option>@endforeach</select></div>
						<div class="col-5"><label class="form-label">{{ __('Opening balance') }}</label><input type="number" step="0.01" name="opening_balance" class="form-control" value="{{ old('opening_balance', $h ? (float) $h->opening_balance : 0) }}"></div>
						<div class="col-12"><label class="form-label">{{ __('Note') }}</label><input type="text" name="note" maxlength="255" class="form-control" value="{{ old('note', $h?->note) }}"></div>
						@if($h)<div class="col-12"><input type="hidden" name="is_active" value="0"><label class="form-check"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($h->is_active)> <span class="form-check-label">{{ __('In use') }}</span></label></div>@endif
						<div class="col-12 d-flex gap-2">
							@if($h)<a href="{{ route('accounting') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>@endif
							<button class="btn btn-outline-primary flex-fill">{{ $h ? __('Save head') : __('Add head') }}</button>
						</div>
					</form>
				</div></div>
				@endunless
			</div>

			<div class="col-lg-7">
				<div class="card"><div class="card-body">
					<h5 class="mb-3">{{ __('Heads and balances') }}</h5>
					<div class="table-responsive"><table class="table table-sm mb-0">
						<thead><tr><th>{{ __('Head') }}</th><th>{{ __('Type') }}</th><th class="text-end">{{ __('Debits') }}</th><th class="text-end">{{ __('Credits') }}</th><th class="text-end">{{ __('Balance') }}</th><th></th></tr></thead>
						<tbody>
						@forelse($heads as $r)
							<tr class="{{ $r->head->is_active ? '' : 'text-muted' }}">
								<td><a href="{{ route('accounting', ['head' => $r->head->id]) }}">{{ $r->head->name }}</a>@if($r->head->note)<span class="ac-sub">{{ $r->head->note }}</span>@endif</td>
								<td><span class="ac-type {{ $r->head->type }}">{{ $r->head->typeLabel() }}</span></td>
								<td class="text-end">{{ $money($r->debits) }}</td>
								<td class="text-end">{{ $money($r->credits) }}</td>
								<td class="text-end fw-semibold">{{ $money($r->balance) }}</td>
								<td>@unless($counterPc)<a href="{{ route('accounting', ['edit_head' => $r->head->id]) }}" class="btn btn-sm btn-link p-0">{{ __('Edit') }}</a>@endunless</td>
							</tr>
						@empty
							<tr><td colspan="6" class="text-center text-muted py-3">{{ __('No heads yet.') }}</td></tr>
						@endforelse
						</tbody>
					</table></div>
				</div></div>

				<div class="card"><div class="card-body">
					<div class="d-flex justify-content-between align-items-center mb-2">
						<h5 class="mb-0">{{ __('Entries') }} @if($filterHead)<small class="text-muted">· {{ $heads->firstWhere('head.id', $filterHead)?->head->name }}</small>@endif</h5>
						@if($filterHead)<a href="{{ route('accounting') }}" class="small">{{ __('Show all') }}</a>@endif
					</div>
					<div class="table-responsive"><table class="table table-sm mb-0">
						<thead><tr><th>{{ __('Date') }}</th><th>{{ __('No.') }}</th><th>{{ __('Debit') }}</th><th>{{ __('Credit (ledger)') }}</th><th class="text-end">{{ __('Amount') }}</th><th></th></tr></thead>
						<tbody>
						@forelse($entries as $e)
							@php $isReversed = in_array($e->uuid, $reversed, true); @endphp
							<tr>
								<td class="text-nowrap">{{ $e->entry_date->translatedFormat('d M Y') }}</td>
								<td class="{{ $isReversed ? 'ac-rev' : '' }}">{{ $e->entry_no }}<span class="ac-sub">{{ $e->kindLabel() }}{{ $e->description ? ' · ' . $e->description : '' }}</span></td>
								<td>{{ $e->debitName() }}</td>
								<td>{{ $e->creditName() }}</td>
								<td class="text-end">{{ $money($e->amount) }}</td>
								<td>
									@if(! $counterPc && ! $isReversed && ! $e->reverses_uuid)
									<form method="POST" action="{{ route('accounting.entries.reverse', $e) }}" data-confirm="{{ __('Reverse :entry_no? An opposite entry is written; the money moves back.', ['entry_no' => $e->entry_no]) }}">@csrf
										<button class="btn btn-sm btn-outline-danger">{{ __('Reverse') }}</button></form>
									@elseif($isReversed)<span class="ac-sub">{{ __('reversed') }}</span>@endif
								</td>
							</tr>
						@empty
							<tr><td colspan="6" class="text-center text-muted py-3">{{ __('No entries yet.') }}</td></tr>
						@endforelse
						</tbody>
					</table></div>
					<div class="mt-2">{{ $entries->links() }}</div>
				</div></div>
			</div>
		</div>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const form = document.getElementById('ac-entry');
	if (!form) return;
	const show = () => {
		const k = form.querySelector('input[name=kind]:checked').value;
		form.querySelectorAll('[data-kind]').forEach(el => el.style.display = el.dataset.kind.split(' ').includes(k) ? '' : 'none');
	};
	form.querySelectorAll('input[name=kind]').forEach(r => r.addEventListener('change', show));
	show();
})();
</script>
@endpush
