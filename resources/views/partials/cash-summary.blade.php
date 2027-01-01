@php
    $lines = [
        [__('Opening cash'),                      $summary['opening'],           '+'],
        [__('Cash sales (received - change)'),    $summary['cash_sales'],        '+'],
        [__('Customer payments (cash)'), $summary['customer_payments'], '+'],
        [__('Cash in (manual)'),                  $summary['cash_in'],           '+'],
        [__('Cash refunds and exchange payouts'), $summary['cash_refunds'],      '-'],
        [__('Cancelled customer payments'),       $summary['payments_reversed'], '-'],
        [__('Cash out (manual)'),                 $summary['cash_out'],          '-'],
    ];
@endphp

<table class="table table-sm mb-0">
    <tbody>
    @foreach ($lines as [$label, $value, $sign])
        <tr>
            <td>{{ $label }}</td>
            <td class="text-end {{ $sign === '-' ? 'text-danger' : '' }}">{{ $sign === '-' ? '-' : '' }} {{ $shop->money($value) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr class="fw-bold border-top">
            <td>{{ __('Expected cash in drawer') }}</td>
            <td class="text-end">{{ $shop->money($summary['expected']) }}</td>
        </tr>
    </tfoot>
</table>