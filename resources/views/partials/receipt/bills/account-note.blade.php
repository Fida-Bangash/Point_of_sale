@php $party = $note->party === 'customer' ? $note->customer : $note->supplier; @endphp
@include('partials.receipt.header', ['title' => $note->title()])
@include('partials.receipt.details', ['rows' => [
	__('Note no') => $note->note_no, $note->party === 'customer' ? __('Customer') : __('Supplier') => $note->partyName(),
	__('Date') => $note->note_date->translatedFormat('d M Y'), __('Phone') => $party?->phone,
	__('About bill') => $note->reference, __('Issued by') => $note->user?->name,
]])
		<div class="b-block"><div class="b-strong">{{ __('Reason') }}</div>{{ $note->reason }}</div>
		<div class="b-side">
			<div class="b-row b-total"><span>{{ __('AMOUNT') }}</span><span>{{ $shop->money($note->amount) }}</span></div>
		</div>
		<div>{{ __(':effect_text by this amount.', ['effect_text' => $note->effectText()]) }}</div>
		<div class="b-sign"><span>{{ __(':party\'s signature', ['party' => $note->party === 'customer' ? __('Customer') : __('Supplier')]) }}</span><span>{{ __('For :shop_name', ['shop_name' => $shop->shop_name]) }}</span></div>
