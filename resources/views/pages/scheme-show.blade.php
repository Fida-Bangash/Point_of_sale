@extends('layouts.app')

@section('title', $scheme->name)

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
@endphp
<div class="page-wrapper">
	<div class="content">
		@include('partials.flash')

		<div class="page-header">
			<div class="page-title">
				<h4>{{ $scheme->name }}</h4>
				<h6>{{ $scheme->company }} · {{ $scheme->scopeText() }} · {{ $scheme->claimText($symbol) }} · {{ $scheme->starts_on->translatedFormat('d M Y') }} {{ __('to :ends_on', ['ends_on' => $scheme->ends_on->translatedFormat('d M Y')]) }}</h6>
			</div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('schemes') }}" class="btn btn-outline-secondary">{{ __('All schemes') }}</a>
				<button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print claim') }}</button>
			</div>
		</div>

		<div class="row g-3 mb-3">
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __(':basis (less returns)', ['basis' => $scheme->basis === 'sale' ? __('Sold') : __('Bought')]) }}</div><h3 class="mb-0">{{ \App\Models\Product::trimNumber($f['quantity']) }}</h3><small class="text-muted">{{ $money($f['value']) }}</small></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Claim earned') }}</div><h3 class="mb-0">{{ $money($f['earned']) }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Received') }}</div><h3 class="mb-0 text-success">{{ $money($f['claimed']) }}</h3></div></div></div>
			<div class="col-md-3"><div class="card mb-0"><div class="card-body py-3"><div class="text-muted small">{{ __('Still due from the company') }}</div><h3 class="mb-0 {{ $f['due'] > 0 ? 'text-danger' : '' }}">{{ $money($f['due']) }}</h3></div></div></div>
		</div>

		<div class="row g-3">
			@unless($counterPc)
			<div class="col-lg-5 d-print-none">
				<div class="card"><div class="card-body">
					<h5 class="mb-3">{{ __('Record a claim received') }}</h5>
					<form method="POST" action="{{ route('schemes.receive', $scheme) }}" class="row g-2">
						@csrf
						<div class="col-6"><label class="form-label">{{ __('Amount') }}</label>
							<input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount', $f['due'] > 0 ? $f['due'] : '') }}"></div>
						<div class="col-6"><label class="form-label">{{ __('Date') }}</label>
							<input type="date" name="received_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('received_on', now()->toDateString()) }}"></div>
						<div class="col-12"><label class="form-label">{{ __('How') }}</label>
							<select name="method" id="sc-method" class="form-select">
								<option value="account">{{ __('Money received into an account') }}</option>
								@if($scheme->supplier)<option value="supplier" @selected(old('method') === 'supplier')>{{ __('Taken off what you owe :supplier', ['supplier' => $scheme->supplier->name]) }}</option>@endif
							</select></div>
						<div class="col-12" id="sc-account"><label class="form-label">{{ __('Into account') }}</label>
							<select name="money_account_id" class="form-select">@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
						<div class="col-12"><label class="form-label">{{ __('Note') }}</label><input type="text" name="note" maxlength="500" class="form-control" value="{{ old('note') }}"></div>
						<div class="col-12"><button class="btn btn-primary w-100">{{ __('Save claim') }}</button></div>
					</form>
				</div></div>
			</div>
			@endunless
			<div class="{{ $counterPc ? 'col-12' : 'col-lg-7' }}">
				<div class="card"><div class="card-body">
					<h5 class="mb-3">{{ __('Claims received') }}</h5>
					<table class="table mb-0">
						<thead><tr><th>{{ __('Date') }}</th><th>{{ __('How') }}</th><th class="text-end">{{ __('Amount') }}</th><th>{{ __('By') }}</th></tr></thead>
						<tbody>
						@forelse($scheme->claims->sortByDesc('received_at') as $c)
							<tr><td>{{ $c->received_at->translatedFormat('d M Y') }}@if($c->note)<small class="d-block text-muted">{{ \App\Support\Language::note($c->note) }}</small>@endif</td>
								<td>{{ $c->method === 'account' ? __('Into :account', ['account' => $c->account?->name ?? 'account']) : __('Off the supplier account') }}</td>
								<td class="text-end">{{ $money($c->amount) }}</td><td>{{ $c->user?->name ?? '-' }}</td></tr>
						@empty
							<tr><td colspan="4" class="text-center text-muted">{{ __('Nothing received yet.') }}</td></tr>
						@endforelse
						</tbody>
					</table>
				</div></div>
				@if($scheme->note)<div class="alert alert-light border">{{ $scheme->note }}</div>@endif
			</div>
		</div>
	</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
	const m = document.getElementById('sc-method'), a = document.getElementById('sc-account');
	if (!m) return;
	const show = () => a.style.display = m.value === 'account' ? '' : 'none';
	m.addEventListener('change', show); show();
})();
</script>
@endpush
