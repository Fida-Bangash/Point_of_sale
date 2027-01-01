@extends('layouts.app')

@section('title', __('Purchases'))

@push('styles')
<style>
	.pu-stat { padding: 16px 20px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
	.pu-stat h3 { margin: 0; font-size: 22px; font-weight: 700; }
	.pu-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
	.pu-due { color: #b42318; font-weight: 600; }
	.pu-sub { display: block; color: #6b7280; font-size: 12px; }
	.pu-badge { display: inline-block; padding: 1px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; background: #e8f1fd; color: #1d4ed8; }
	.pu-badge.off { background: #6b7280; color: #fff; }
	.pu-off td { background: #f3f4f6; }
	.pu-off td.text-end { text-decoration: line-through; }
</style>
@endpush

@section('content')
@php
	$counted  = $purchases->whereNull('voided_at');   // a cancelled purchase is shown, but not counted
	$symbol   = $shop->currency_symbol ?: 'Rs';
	$money    = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$total    = (float) $counted->sum('total');
	$paid     = (float) $counted->sum('paid');
	$returned = (float) $counted->sum('returned');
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
				<h4>{{ __('Purchases') }}</h4>
				<h6>{{ __('Stock bought from suppliers') }}</h6>
			</div>
			@if($canManage)
			<div class="page-btn">
				<a href="{{ route('purchases.create') }}" class="btn btn-added"><i data-feather="plus-circle" class="me-2"></i>{{ __('New purchase') }}</a>
			</div>
			@endif
		</div>

		@if($counterPc)
		<div class="alert alert-info">{{ __('Purchases are recorded on the office PC. This counter PC can only view them.') }}</div>
		@endif

		<div class="card"><div class="card-body">
			<form method="GET" action="{{ route('purchases') }}" class="row g-2 align-items-end">
				<div class="col-sm-3">
					<label class="form-label">{{ __('From') }}</label>
					<input type="date" name="from" class="form-control" value="{{ $filters['from'] }}">
				</div>
				<div class="col-sm-3">
					<label class="form-label">{{ __('To') }}</label>
					<input type="date" name="to" class="form-control" value="{{ $filters['to'] }}">
				</div>
				<div class="col-sm-4">
					<label class="form-label">{{ __('Supplier') }}</label>
					<select name="supplier_id" class="form-select">
						<option value="">{{ __('All suppliers') }}</option>
						@foreach($suppliers as $s)
						<option value="{{ $s->id }}" @selected((int) $filters['supplier_id'] === $s->id)>{{ $s->name }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-sm-2">
					<button type="submit" class="btn btn-primary w-100">{{ __('Show') }}</button>
				</div>
			</form>
			@if($errors->any())<div class="text-danger mt-2">{{ $errors->first() }}</div>@endif
		</div></div>

		<div class="row g-3 mb-3">
			<div class="col-md-3"><div class="pu-stat"><h3>{{ $counted->count() }}</h3><p>{{ __('Purchases') }}</p></div></div>
			<div class="col-md-3"><div class="pu-stat"><h3>{{ $money($total) }}</h3><p>{{ __('Bought') }}</p></div></div>
			<div class="col-md-3"><div class="pu-stat"><h3>{{ $money($paid) }}</h3><p>{{ __('Paid at purchase') }}</p></div></div>
			<div class="col-md-3"><div class="pu-stat"><h3>{{ $money($returned) }}</h3><p>{{ __('Goods returned') }}</p></div></div>
		</div>

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr>
					<th>{{ __('Date') }}</th><th>{{ __('Purchase') }}</th><th>{{ __('Supplier') }}</th><th class="text-end">{{ __('Items') }}</th>
					<th class="text-end">{{ __('Total') }}</th><th class="text-end">{{ __('Paid') }}</th><th class="text-end">{{ __('On credit') }}</th><th>{{ __('By') }}</th><th></th>
				</tr></thead>
				<tbody>
				@forelse($purchases as $p)
					<tr @class(['pu-off' => $p->voided_at])>
						<td>{{ $p->purchased_at->translatedFormat('d M Y') }}</td>
						<td>
							{{ $p->purchase_no }}
							@if($p->voided_at)<span class="pu-badge off" title="{{ \App\Support\Language::note($p->void?->reason) }}">{{ __('Cancelled') }}</span>@elseif($p->corrects)<span class="pu-badge" title="{{ $p->corrects->reason }}">{{ __('Edited') }}</span>@endif
							@if($p->bill_no)<span class="pu-sub">{{ __('Bill :bill_no', ['bill_no' => $p->bill_no]) }}</span>@endif
							@if((float) $p->returned > 0)<span class="pu-sub">{{ __('Returned :returned', ['returned' => $money($p->returned)]) }}</span>@endif
						</td>
						<td>{{ $p->supplier?->name ?: '-' }}</td>
						<td class="text-end">{{ $p->items_count }}</td>
						<td class="text-end">{{ $money($p->total) }}</td>
						<td class="text-end">{{ $money($p->paid) }}</td>
						<td class="text-end {{ $p->due() > 0 ? 'pu-due' : '' }}">{{ $money($p->due()) }}</td>
						<td>{{ $p->user?->name ?: '-' }}</td>
						<td class="text-nowrap">
							<a href="{{ route('purchases.show', $p) }}" class="btn btn-sm btn-outline-primary">{{ __('View') }}</a>
							@if($canManage && ! $p->voided_at && (float) $p->returned <= 0)<a href="{{ route('purchases.edit', $p) }}" class="btn btn-sm btn-outline-secondary">{{ __('Edit') }}</a>@endif
						</td>
					</tr>
				@empty
					<tr><td colspan="9" class="text-center text-muted">{{ __('No purchases in these dates.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<small class="text-muted">{{ __('"On credit" is what was left unpaid at the time of the purchase. Later payments are on each supplier\'s account.') }}</small>
		</div></div>

	</div>
</div>
@endsection
