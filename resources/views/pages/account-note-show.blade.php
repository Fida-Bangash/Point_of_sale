@extends('layouts.app')

@section('title', $note->title() . ' ' . $note->note_no)

@push('styles')
<style>
	.nd { max-width: 820px; margin: 0 auto 24px; overflow: hidden; border: 1px solid #e5e7eb; border-top: 5px solid #067647; border-radius: 14px; background: #fff; }
	.nd.debit { border-top-color: #b54708; }
	.nd-head, .nd-foot { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 16px; padding: 26px 32px; }
	.nd-shop { display: flex; align-items: center; gap: 14px; }
	.nd-shop img { width: 54px; height: 54px; border-radius: 10px; object-fit: contain; }
	.nd-shop h3 { margin: 0; font-size: 21px; font-weight: 750; }
	.nd-muted { color: #6b7280; font-size: 12.5px; }
	.nd-title { text-align: right; }
	.nd-title span { display: inline-block; padding: 5px 16px; border-radius: 20px; background: #e7f6ec; color: #067647; font-size: 14px; font-weight: 750; letter-spacing: .06em; }
	.nd.debit .nd-title span { background: #fff4e5; color: #b54708; }
	.nd-title b { display: block; margin-top: 8px; font-size: 14.5px; }
	.nd-boxes { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; padding: 0 32px; }
	.nd-box { padding: 16px 18px; border: 1px solid #edf0f4; border-radius: 12px; background: #f9fafb; }
	.nd-label { display: block; margin-bottom: 4px; color: #6b7280; font-size: 11px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; }
	.nd-box b { display: block; font-size: 17px; }
	.nd-box.amount b { font-size: 25px; line-height: 1.2; }
	.nd-box.amount em { font-style: normal; font-size: 13px; font-weight: 650; color: #067647; }
	.nd.debit .nd-box.amount em { color: #b54708; }
	.nd-info { margin: 20px 32px 0; }
	.nd-info > div { display: flex; gap: 16px; padding: 12px 0; border-bottom: 1px solid #edf0f4; }
	.nd-info > div > span:first-child { flex: 0 0 150px; color: #6b7280; }
	.nd-info > div > span:last-child { font-weight: 600; overflow-wrap: anywhere; }
	.nd-foot { align-items: flex-end; padding-top: 60px; }
	.nd-sign { min-width: 190px; padding-top: 6px; border-top: 1px solid #9ca3af; text-align: center; color: #6b7280; font-size: 12.5px; }
	@media (max-width: 640px) { .nd-boxes { grid-template-columns: 1fr; } .nd-title { text-align: left; } .nd-info > div > span:first-child { flex-basis: 100px; } }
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
			<div class="page-title"><h4>{{ $note->kind === 'credit' ? __('Credit note') : __('Debit note') }} {{ $note->note_no }}</h4><h6>{{ $note->effectText() }}</h6></div>
			<div class="page-btn d-flex gap-2">
				<a href="{{ route('account-notes') }}" class="btn btn-outline-secondary">{{ __('All notes') }}</a>
				<a href="{{ route('account-notes', ['party' => $note->party, 'kind' => $note->kind === 'credit' ? 'debit' : 'credit', $note->party . '_id' => $note->party === 'customer' ? $note->customer_id : $note->supplier_id]) }}" class="btn btn-outline-danger">{{ __('Issue the opposite note') }}</a>
				<button type="button" class="btn btn-primary" onclick="window.print()">{{ __('Print') }}</button>
			</div>
		</div>

		<div class="nd {{ $note->kind }}">
			<div class="nd-head">
				<div class="nd-shop">
					@if($shop->logoUrl())<img src="{{ $shop->logoUrl() }}" alt="">@endif
					<div>
						<h3>{{ $shop->shop_name }}</h3>
						<div class="nd-muted">{{ collect([$shop->fullAddress(), $shop->phone])->filter()->join(' · ') }}</div>
					</div>
				</div>
				<div class="nd-title">
					<span>{{ $note->title() }}</span>
					<b>{{ $note->note_no }}</b>
					<div class="nd-muted">{{ $note->note_date->translatedFormat('d M Y') }}</div>
				</div>
			</div>

			<div class="nd-boxes">
				<div class="nd-box">
					<span class="nd-label">{{ $note->party === 'customer' ? __('Customer') : __('Supplier') }}</span>
					<b>{{ $note->partyName() }}</b>
					@if($party?->phone)<div class="nd-muted">{{ $party->phone }}</div>@endif
				</div>
				<div class="nd-box amount">
					<span class="nd-label">{{ __('Amount') }}</span>
					<b>{{ $symbol }} {{ number_format((float) $note->amount, 2) }}</b>
					<em>{{ $note->effectText() }}</em>
				</div>
			</div>

			<div class="nd-info">
				<div><span>{{ __('Reason') }}</span><span>{{ $note->reason }}</span></div>
				@if($note->reference)<div><span>{{ __('About bill / invoice') }}</span><span>{{ $note->reference }}</span></div>@endif
				<div><span>{{ __('Issued by') }}</span><span>{{ $note->user?->name ?? '-' }}</span></div>
			</div>

			<div class="nd-foot">
				<div class="nd-sign">{{ __(':party\'s signature', ['party' => $note->party === 'customer' ? __('Customer') : __('Supplier')]) }}</div>
				<div class="nd-sign">{{ __('For :shop_name', ['shop_name' => $shop->shop_name]) }}</div>
			</div>
		</div>
	</div>
</div>
@endsection

@push('scripts')
@include('partials.receipt.print-only', ['bill' => 'partials.receipt.bills.account-note'])
@endpush
