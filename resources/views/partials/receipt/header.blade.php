{{-- Shop details at the top of every receipt, as set on the Receipt Design page. Optional: $title (falls back to the design's title). --}}
@php $design = $design ?? $shop->receiptDesign(); @endphp
		<div class="center">
			@if($design['show_logo'] && $shop->logoUrl())
				<img src="{{ $shop->logoUrl() }}" alt="" class="logo">
			@endif
			<div class="shop-name">{{ $shop->shop_name }}</div>
			@if($design['header_text'])<div class="header-text">{{ $design['header_text'] }}</div>@endif
			@if($design['show_address'] && $shop->fullAddress())<div>{{ $shop->fullAddress() }}</div>@endif
			@if($design['show_phone'] && $shop->phone)<div>Tel: {{ $shop->phone }}</div>@endif
			@if($design['show_tax_number'] && $shop->tax_number)<div>NTN/STRN: {{ $shop->tax_number }}</div>@endif
			@if(($title ?? $design['title']) !== '')<div class="receipt-title">{{ $title ?? $design['title'] }}</div>@endif
		</div>
