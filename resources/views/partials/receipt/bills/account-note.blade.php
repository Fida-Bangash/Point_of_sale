@php $party = $note->party === 'customer' ? $note->customer : $note->supplier; @endphp
@include('partials.receipt.header', ['title' => $note->title()])
@include('partials.receipt.details', ['rows' => [
	'Note no' => $note->note_no, $note->party === 'customer' ? 'Customer' : 'Supplier' => $note->partyName(),
	'Date' => $note->note_date->format('d M Y'), 'Phone' => $party?->phone,
	'About bill' => $note->reference, 'Issued by' => $note->user?->name,
]])
		<div class="b-block"><div class="b-strong">Reason</div>{{ $note->reason }}</div>
		<div class="b-side">
			<div class="b-row b-total"><span>AMOUNT</span><span>{{ $shop->money($note->amount) }}</span></div>
		</div>
		<div>{{ $note->effectText() }} by this amount.</div>
		<div class="b-sign"><span>{{ $note->party === 'customer' ? 'Customer' : 'Supplier' }}'s signature</span><span>For {{ $shop->shop_name }}</span></div>
