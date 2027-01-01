@php $s = $data['sale']; @endphp
<div class="row">
    <div class="col-lg-8"><div class="card"><div class="card-body">
        <h5 class="mb-3">{{ __('Invoice') }} {{ $s['invoice_no'] }}</h5>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>{{ __('Product') }}</th><th class="text-end">{{ __('Qty') }}</th><th class="text-end">{{ __('Price') }}</th><th class="text-end">{{ __('Discount') }}</th><th class="text-end">{{ __('Total') }}</th></tr></thead>
            <tbody>
            @foreach($data['items'] as $i)
                <tr><td>{{ $i['product_name'] }}</td><td class="text-end">{{ $qty($i['quantity']) }}</td><td class="text-end">{{ $money($i['unit_price']) }}</td><td class="text-end">{{ $money($i['discount']) }}</td><td class="text-end">{{ $money($i['line_total'] - $i['discount']) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        @if($data['returns'])
        <h5 class="mt-4 mb-2">{{ __('Returns') }}</h5>
        <table class="table mb-0"><tbody>
            @foreach($data['returns'] as $r)
            <tr><td>{{ $r['return_no'] }}<span class="sv-sub">{{ $r['reason'] }}</span></td><td>{{ $when($r['returned_at']) }}</td><td class="text-end rp-bad">{{ $money($r['refund_total']) }}</td></tr>
            @endforeach
        </tbody></table>
        @endif
    </div></div></div>
    <div class="col-lg-4"><div class="card"><div class="card-body">
        <dl class="sv-facts">
            <dt>{{ __('Time') }}</dt><dd>{{ $when($s['sold_at']) }}</dd>
            <dt>{{ __('Customer') }}</dt><dd>{{ $s['customer_name'] ?: __('Walk-in customer') }}</dd>
            <dt>{{ __('Cashier') }}</dt><dd>{{ $s['user'] ?? '-' }}</dd>
            <dt>{{ __('Payment') }}</dt><dd>{{ $s['payment_name'] ?? $method($s['payment_method']) }}</dd>
            <dt>{{ __('Subtotal') }}</dt><dd>{{ $money($s['subtotal']) }}</dd>
            <dt>{{ __('Discount') }}</dt><dd>{{ $money($s['discount']) }}</dd>
            @if($s['tax_amount'] > 0)<dt>{{ __($s['tax_name'] ?: 'Tax') }}</dt><dd>{{ $money($s['tax_amount']) }}</dd>@endif
            <dt><strong>{{ __('Total') }}</strong></dt><dd><strong>{{ $money($s['total']) }}</strong></dd>
            <dt>{{ __('Received') }}</dt><dd>{{ $money($s['paid'] - $s['change_amount']) }}</dd>
            @if($s['credit_amount'] > 0)<dt>{{ __('On credit') }}</dt><dd>{{ $money($s['credit_amount']) }}</dd>@endif
            @if($s['note'])<dt>{{ __('Note') }}</dt><dd>{{ $s['note'] }}</dd>@endif
        </dl>
    </div></div></div>
</div>
