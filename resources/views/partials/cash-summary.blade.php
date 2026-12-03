@php
    $lines = [
        ['Opening cash',                      $summary['opening'],           '+'],
        ['Cash sales (received - change)',    $summary['cash_sales'],        '+'],
        ['Customer payments (wasooli, cash)', $summary['customer_payments'], '+'],
        ['Cash in (manual)',                  $summary['cash_in'],           '+'],
        ['Cash refunds and exchange payouts', $summary['cash_refunds'],      '-'],
        ['Cancelled customer payments',       $summary['payments_reversed'], '-'],
        ['Cash out (manual)',                 $summary['cash_out'],          '-'],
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
            <td>Expected cash in drawer</td>
            <td class="text-end">{{ $shop->money($summary['expected']) }}</td>
        </tr>
    </tfoot>
</table>