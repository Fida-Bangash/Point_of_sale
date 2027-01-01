@extends('layouts.app')

@section('title', __('Balance Sheet'))

@push('styles')
@include('partials.report-styles')
@endpush

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$money  = fn ($v) => $symbol . ' ' . number_format((float) $v, 2);
	$pl     = $b['pl'];
@endphp
<div class="page-wrapper">
	<div class="content">
		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Balance Sheet') }}</h4>
				<h6>{{ $shop->shop_name }} · {{ __('what the business owns and owes today · profit for :filters to :filters2', ['filters' => \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y'), 'filters2' => \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y')]) }}</h6>
			</div>
			<div class="page-btn d-flex gap-2 d-print-none">
				<a href="{{ route('accounting') }}" class="btn btn-outline-secondary">{{ __('Accounting') }}</a>
				<button type="button" class="btn btn-outline-primary" onclick="window.print()">{{ __('Print') }}</button>
			</div>
		</div>

		<div class="card d-print-none"><div class="card-body">
			<form class="row g-2">
				<div class="col-md-4"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="{{ __('From') }}"></div>
				<div class="col-md-4"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="{{ __('To') }}"></div>
				<div class="col-md-4 d-grid"><button class="btn btn-primary">{{ __('Show') }}</button></div>
			</form>
			@include('partials.report-quick-dates')
		</div></div>

		<div class="row g-3 mb-3">
			<div class="col-md-4"><div class="rp-stat"><h3>{{ $money($b['total_assets']) }}</h3><p>{{ __('Everything the business owns') }}</p></div></div>
			<div class="col-md-4"><div class="rp-stat"><h3 class="rp-bad">{{ $money($b['total_liabilities']) }}</h3><p>{{ __('Everything it owes') }}</p></div></div>
			<div class="col-md-4"><div class="rp-stat"><h3 class="{{ $b['net_worth'] < 0 ? 'rp-bad' : 'rp-good' }}">{{ $money($b['net_worth']) }}</h3><p>{{ __('Owner\'s worth (owns − owes)') }}</p></div></div>
		</div>

		<div class="row g-3">
			<div class="col-lg-6">
				<div class="card"><div class="card-body">
					<h5>{{ __('What the business owns (assets)') }}</h5>
					<table class="table table-sm mb-0"><tbody>
						@forelse($b['assets'] as $r)<tr><td>{{ $r['name'] }}</td><td class="text-end">{{ $money($r['amount']) }}</td></tr>
						@empty<tr><td class="text-muted">{{ __('Nothing yet.') }}</td></tr>@endforelse
						<tr class="fw-bold"><td>{{ __('Total assets') }}</td><td class="text-end">{{ $money($b['total_assets']) }}</td></tr>
					</tbody></table>
				</div></div>
			</div>
			<div class="col-lg-6">
				<div class="card"><div class="card-body">
					<h5>{{ __('What it owes (liabilities)') }}</h5>
					<table class="table table-sm mb-0"><tbody>
						@forelse($b['liabilities'] as $r)<tr><td>{{ $r['name'] }}</td><td class="text-end">{{ $money($r['amount']) }}</td></tr>
						@empty<tr><td class="text-muted">{{ __('Nothing owed.') }}</td></tr>@endforelse
						<tr class="fw-bold"><td>{{ __('Total liabilities') }}</td><td class="text-end">{{ $money($b['total_liabilities']) }}</td></tr>
					</tbody></table>
				</div></div>
				<div class="card"><div class="card-body">
					<h5>{{ __('Owner\'s share (capital)') }}</h5>
					<table class="table table-sm mb-0"><tbody>
						@foreach($b['capital'] as $r)<tr><td>{{ $r['name'] }}</td><td class="text-end">{{ $money($r['amount']) }}</td></tr>@endforeach
						<tr><td>{{ __('Profit kept in the business (and anything not entered)') }}</td><td class="text-end">{{ $money($b['retained']) }}</td></tr>
						<tr class="fw-bold"><td>{{ __('Total owner\'s share') }}</td><td class="text-end">{{ $money($b['net_worth']) }}</td></tr>
					</tbody></table>
					<small class="text-muted">{{ __('Liabilities + owner\'s share = assets. Put the owner\'s money in as an "Owner\'s capital" head so the profit line shows the real profit.') }}</small>
				</div></div>
			</div>
		</div>

		<div class="card"><div class="card-body">
			<h5>{{ __('Profit for the period') }}</h5>
			<table class="table table-sm mb-0"><tbody>
				<tr><td>{{ __('Net sales') }}</td><td class="text-end">{{ $money($pl['net_sales']) }}</td></tr>
				<tr><td>{{ __('Less: cost of goods sold') }}</td><td class="text-end">- {{ $money($pl['cost_of_goods']) }}</td></tr>
				<tr><td>{{ __('Less: shop expenses') }}</td><td class="text-end">- {{ $money($pl['expenses']) }}</td></tr>
				<tr class="fw-semibold"><td>{{ __('Shop profit (Profit & Loss)') }}</td><td class="text-end">{{ $money($pl['net_profit']) }}</td></tr>
				@foreach($b['other_income'] as $r)<tr><td>{{ __('Add') }}: {{ $r['name'] }}</td><td class="text-end">{{ $money($r['amount']) }}</td></tr>@endforeach
				@foreach($b['other_costs'] as $r)<tr><td>{{ __('Less') }}: {{ $r['name'] }}</td><td class="text-end">- {{ $money($r['amount']) }}</td></tr>@endforeach
				<tr class="fw-bold"><td>{{ __('Result') }}</td><td class="text-end {{ $b['result'] < 0 ? 'rp-bad' : 'rp-good' }}">{{ $money($b['result']) }}</td></tr>
			</tbody></table>
		</div></div>
	</div>
</div>
@endsection
