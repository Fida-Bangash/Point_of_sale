{{-- For bills shown inside the app: the screen keeps its normal page, but Print gives the shop's bill layout.
     Push this to the "scripts" stack: @push('scripts') @include('partials.receipt.print-only', ['bill' => 'view name']) @endpush --}}
@php $size = 'a4'; $design = $shop->receiptDesign(); @endphp
<style>
@include('partials.receipt.css')
	.bill-print { display: none; }
	/* the class is repeated to win over the app's own font rule in pos-pro.css */
	.bill-print .receipt.receipt.receipt.receipt * { font-family: {!! $design['font'] === 'sans' ? 'Arial, Helvetica, sans-serif' : "'Courier New', monospace" !!} !important; }
	@media print {
		body > *:not(.bill-print) { display: none !important; }
		body, html { background: #fff !important; }
		.bill-print { display: block; }
	}
</style>
<div class="bill-print"><div class="receipt">@include($bill)</div></div>
