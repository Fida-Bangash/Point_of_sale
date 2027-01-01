@extends('layouts.app')

@section('title', __('Purchase Returns'))

@push('styles')
<style>
	.pr-stat { padding: 16px 20px; border: 1px solid #edf0f4; border-radius: 12px; background: #fff; height: 100%; }
	.pr-stat h3 { margin: 0; font-size: 22px; font-weight: 700; }
	.pr-stat p { margin: 2px 0 0; color: #6b7280; font-size: 13px; }
	.pr-sub { display: block; color: #6b7280; font-size: 12px; }
	.pr-reason { display: inline-block; white-space: nowrap; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; background: #f3f4f6; color: #374151; }
	.pr-reason.damaged { background: #fde8e8; color: #b42318; }
	.pr-reason.expired { background: #fff4e5; color: #b54708; }
	.pr-reason.extra { background: #e8f1fd; color: #175cd3; }
	.pr-reason.wrong_item { background: #f1e8fd; color: #6941c6; }
</style>
@endpush

@section('content')
@php
	$symbol  = $shop->currency_symbol ?: 'Rs';
	$money   = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$qty     = fn ($v) => \App\Models\Product::trimNumber($v);
	$total   = (float) $returns->sum('total');
	$refunds = (float) $returns->sum('refund');
@endphp
<div class="page-wrapper">
	<div class="content">

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Purchase Returns') }}</h4>
				<h6>{{ __('Goods sent back to suppliers: damaged, extra, wrong or expired') }}</h6>
			</div>
		</div>

		<div class="alert alert-light border">{!! __('To return goods, open the purchase they came on (Purchases → Open) and press <strong>Return goods</strong>.') !!}</div>

		<div class="card"><div class="card-body">
			<form method="GET" action="{{ route('purchase-returns') }}" class="row g-2 align-items-end">
				<div class="col-sm-2">
					<label class="form-label">{{ __('From') }}</label>
					<input type="date" name="from" class="form-control" value="{{ $filters['from'] }}">
				</div>
				<div class="col-sm-2">
					<label class="form-label">{{ __('To') }}</label>
					<input type="date" name="to" class="form-control" value="{{ $filters['to'] }}">
				</div>
				<div class="col-sm-3">
					<label class="form-label">{{ __('Supplier') }}</label>
					<select name="supplier_id" class="form-select">
						<option value="">{{ __('All suppliers') }}</option>
						@foreach($suppliers as $s)
						<option value="{{ $s->id }}" @selected((int) $filters['supplier_id'] === $s->id)>{{ $s->name }}</option>
						@endforeach
					</select>
				</div>
				<div class="col-sm-3">
					<label class="form-label">{{ __('Reason') }}</label>
					<select name="reason" class="form-select">
						<option value="">{{ __('All reasons') }}</option>
						@foreach(array_map('__', \App\Models\PurchaseReturn::REASONS) as $key => $label)
						<option value="{{ $key }}" @selected($filters['reason'] === $key)>{{ $label }}</option>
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
			<div class="col-md-4"><div class="pr-stat"><h3>{{ $returns->count() }}</h3><p>{{ __('Returns') }}</p></div></div>
			<div class="col-md-4"><div class="pr-stat"><h3>{{ $money($total) }}</h3><p>{{ __('Value of goods sent back (off the account)') }}</p></div></div>
			<div class="col-md-4"><div class="pr-stat"><h3>{{ $money($refunds) }}</h3><p>{{ __('Money received back') }}</p></div></div>
		</div>

		@if($byReason->isNotEmpty())
		<div class="card"><div class="card-body">
			<h5 class="mb-3">{{ __('By reason') }}</h5>
			<div class="row g-2">
				@foreach(array_map('__', \App\Models\PurchaseReturn::REASONS) as $key => $label)
					@continue(! $byReason->has($key))
					<div class="col-md">
						<span class="pr-reason {{ $key }}">{{ $label }}</span>
						<div class="mt-1"><strong>{{ $money($byReason[$key]['total']) }}</strong> <span class="text-muted">· {{ $byReason[$key]['count'] === 1 ? __('1 return') : __(':count returns', ['count' => $byReason[$key]['count']]) }}</span></div>
					</div>
				@endforeach
			</div>
		</div></div>
		@endif

		<div class="card"><div class="card-body">
			<div class="table-responsive"><table class="table">
				<thead><tr>
					<th>{{ __('Date') }}</th><th>{{ __('Return') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Items') }}</th>
					<th class="text-end">{{ __('Value') }}</th><th class="text-end">{{ __('Money back') }}</th><th>{{ __('By') }}</th><th></th>
				</tr></thead>
				<tbody>
				@forelse($returns as $r)
					<tr>
						<td>{{ $r->returned_at->translatedFormat('d M Y, h:i A') }}</td>
						<td>
							{{ $r->return_no }}
							@if($r->purchase)<span class="pr-sub">{{ __('From :purchase_no', ['purchase_no' => $r->purchase->purchase_no]) }}@if($r->purchase->bill_no), {{ __('bill :bill_no', ['bill_no' => $r->purchase->bill_no]) }}@endif</span>@endif
						</td>
						<td>{{ $r->supplier?->name ?: '-' }}</td>
						<td>
							<span class="pr-reason {{ $r->reason }}">{{ $r->reasonLabel() }}</span>
							@if($r->note)<span class="pr-sub">{{ \App\Support\Language::note($r->note) }}</span>@endif
						</td>
						<td>{{ $r->items->map(fn ($i) => $i->product_name . ' × ' . $qty($i->quantity))->implode(', ') }}</td>
						<td class="text-end">{{ $money($r->total) }}</td>
						<td class="text-end">{{ (float) $r->refund > 0 ? $money($r->refund) . ' (' . ($r->account?->name ?? '-') . ')' : '-' }}</td>
						<td>{{ $r->user?->name ?: '-' }}</td>
						<td>@if($r->purchase)<a href="{{ route('purchases.show', $r->purchase_id) }}" class="btn btn-sm btn-outline-primary">{{ __('Open purchase') }}</a>@endif</td>
					</tr>
				@empty
					<tr><td colspan="9" class="text-center text-muted">{{ __('No goods were returned in these dates.') }}</td></tr>
				@endforelse
				</tbody>
			</table></div>
			<small class="text-muted">{{ __('The value of returned goods comes off what you owe the supplier. Money back went into the account shown.') }}</small>
		</div></div>

	</div>
</div>
@endsection
