@extends('layouts.app')

@section('title', $note->title() . ' ' . $note->note_no)

@push('styles')
<style>
	@media print { .d-print-none, .sidebar, .header { display: none !important; } .page-wrapper { margin: 0 !important; padding: 0 !important; } .card { border: 0 !important; box-shadow: none !important; } }
</style>
@endpush

@section('content')
@php
	$symbol = $shop->currency_symbol ?: 'Rs';
	$party  = $note->party === 'customer' ? $note->customer : $note->supplier;
@endphp
<div class="page-wrapper">
	<div class="content">
		<div class="d-print-none">@include('partials.flash')</div>
		<div class="page-header d-print-none">
			<div class="page-title"><h4>{{ $note->title() }} {{ $note->note_no }}</h4><h6>{{ $note->effectText() }}</h6></div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('account-notes') }}" class="btn btn-outline-secondary">All notes</a>
				<a href="{{ route('account-notes', ['party' => $note->party, 'kind' => $note->kind === 'credit' ? 'debit' : 'credit', $note->party . '_id' => $note->party === 'customer' ? $note->customer_id : $note->supplier_id]) }}" class="btn btn-outline-danger">Issue the opposite note</a>
				<button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
			</div>
		</div>

		<div class="card" style="max-width: 720px"><div class="card-body p-4">
			<div class="d-flex justify-content-between">
				<div>
					<h3 class="mb-0">{{ $shop->shop_name }}</h3>
					<div class="text-muted small">{{ $shop->address }} {{ $shop->phone ? '· ' . $shop->phone : '' }}</div>
				</div>
				<div class="text-end">
					<h4 class="mb-0">{{ $note->title() }}</h4>
					<div>No. <b>{{ $note->note_no }}</b></div>
					<div>{{ $note->note_date->format('d M Y') }}</div>
				</div>
			</div>
			<hr>
			<div class="mb-3"><span class="text-muted">{{ $note->party === 'customer' ? 'Customer' : 'Supplier' }}:</span>
				<b>{{ $note->partyName() }}</b>{{ $party?->phone ? ' · ' . $party->phone : '' }}</div>
			<table class="table">
				<tr><td>Reason</td><td>{{ $note->reason }}</td></tr>
				@if($note->reference)<tr><td>About bill / invoice</td><td>{{ $note->reference }}</td></tr>@endif
				<tr><td>Amount</td><td class="fs-5 fw-bold">{{ $symbol }} {{ number_format((float) $note->amount, 2) }}</td></tr>
				<tr><td>Effect</td><td>{{ $note->effectText() }} by this amount.</td></tr>
			</table>
			<div class="d-flex justify-content-between mt-5 text-muted small">
				<span>Issued by {{ $note->user?->name ?? '-' }}</span><span>Signature ____________________</span>
			</div>
		</div></div>
	</div>
</div>
@endsection

@push('scripts')
@include('partials.receipt.print-only', ['bill' => 'partials.receipt.bills.account-note'])
@endpush
