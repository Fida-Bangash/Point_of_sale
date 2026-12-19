{{-- One row of rate history: $h is a PriceChange. --}}
@php
	$arrow = function ($old, $new) {
		if ($old === null || (float) $old === (float) $new) {
			return e(number_format((float) $new, 2));
		}
		$cls = (float) $new > (float) $old ? 'text-danger' : 'text-success';
		return '<span class="text-muted">' . e(number_format((float) $old, 2)) . '</span> → <strong class="' . $cls . '">' . e(number_format((float) $new, 2)) . '</strong>';
	};
@endphp
<tr>
	<td>{{ $h->changed_at->format('d M Y, h:i A') }}</td>
	<td>{{ $h->product_name }}</td>
	<td class="text-end">{!! $arrow($h->old_purchase_price, $h->new_purchase_price) !!}</td>
	<td class="text-end">{!! $arrow($h->old_selling_price, $h->new_selling_price) !!}</td>
	<td>{{ $h->sourceLabel() }}</td>
	<td>{{ $h->user?->name ?: '-' }}</td>
</tr>
