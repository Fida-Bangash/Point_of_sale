{{-- The items. $items: list of [name, qty, rate, amount, note?, less?]; amounts are plain numbers, the currency is on the total.
     A4 has a column for each; on receipt paper "2 x 120.00" goes under the name. Optional: $rateLabel. --}}
@php $num = fn ($v) => number_format((float) $v, 2); $wide = ($size ?? '') === 'a4'; @endphp
		<table class="b-items">
			<thead>
				@if($wide)
				<tr><th>#</th><th>Item</th><th class="b-num">Qty</th><th class="b-num">{{ $rateLabel ?? 'Rate' }}</th><th class="b-num">Amount</th></tr>
				@else
				<tr><th>Item</th><th class="b-num">Amount</th></tr>
				@endif
			</thead>
			<tbody>
				@foreach($items as $item)
				@php $q = \App\Models\Product::trimNumber($item['qty']); @endphp
				@if($wide)
				<tr>
					<td style="width: 32px">{{ $loop->iteration }}</td>
					<td class="b-name">
						{{ $item['name'] }}
						@if(! empty($item['note']))<div class="b-small">{{ $item['note'] }}</div>@endif
						@if((float) ($item['less'] ?? 0) > 0)<div class="b-small">Offer - {{ $num($item['less']) }}</div>@endif
					</td>
					<td class="b-num">{{ $q }}</td>
					<td class="b-num">{{ $num($item['rate']) }}</td>
					<td class="b-num">{{ $num($item['amount']) }}</td>
				</tr>
				@else
				<tr class="b-first"><td class="b-name" colspan="2">{{ $item['name'] }}</td></tr>
				<tr class="b-second">
					<td>
						{{ $q }} x {{ $num($item['rate']) }}
						@if((float) ($item['less'] ?? 0) > 0)<div class="b-small">Offer - {{ $num($item['less']) }}</div>@endif
					</td>
					<td class="b-num">{{ $num($item['amount']) }}</td>
				</tr>
				@endif
				@endforeach
			</tbody>
		</table>
