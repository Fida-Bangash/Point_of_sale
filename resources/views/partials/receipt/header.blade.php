{{-- Shop details at the top of every bill, as set on the Receipt Design page. Optional: $title (falls back to the design's title). --}}
@php
	$design  = $design ?? $shop->receiptDesign();
	$heading = $title ?? $design['title'];
	$heading = $heading === '' && ($size ?? '') === 'a4' ? __('Invoice') : $heading;
@endphp
		<div class="b-head">
			<div>
				@if($design['show_logo'] && $shop->logoUrl())
				<img src="{{ $shop->logoUrl() }}" alt="" class="logo">
				@endif
				<div class="shop-name">{{ $shop->shop_name }}</div>
				@if($design['header_text'])<div>{{ $design['header_text'] }}</div>@endif
				@if($design['show_address'] && $shop->fullAddress())<div>{{ $shop->fullAddress() }}</div>@endif
				@if($design['show_phone'] && $shop->phone)<div>{{ __('Tel') }}: {{ $shop->phone }}</div>@endif
				@if(($size ?? '') === 'a4' && $shop->email)<div>{{ $shop->email }}</div>@endif
				@if($design['show_tax_number'] && $shop->tax_number)<div>{{ __('NTN/STRN') }}: {{ $shop->tax_number }}</div>@endif
			</div>
			@if($heading !== '')<div class="receipt-title">{{ $heading }}</div>@endif
		</div>
