{{-- Informational splits for a day report. They never change the expected cash. --}}
@if (! empty($cashiers))
    <h6 class="mt-4">By cashier (cash only)</h6>
    <div class="table-responsive">
        <table class="table table-sm">
            <thead>
            <tr>
                <th>Cashier</th>
                <th class="text-end">Sales</th>
                <th class="text-end">Payments received</th>
                <th class="text-end">In</th>
                <th class="text-end">Refunds</th>
                <th class="text-end">Cancelled</th>
                <th class="text-end">Out</th>
                <th class="text-end">Net</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($cashiers as $c)
                <tr>
                    <td>{{ $c['name'] }}</td>
                    <td class="text-end">{{ $shop->money($c['cash_sales']) }}</td>
                    <td class="text-end">{{ $shop->money($c['customer_payments']) }}</td>
                    <td class="text-end">{{ $shop->money($c['cash_in']) }}</td>
                    <td class="text-end">{{ $shop->money($c['cash_refunds']) }}</td>
                    <td class="text-end">{{ $shop->money($c['payments_reversed']) }}</td>
                    <td class="text-end">{{ $shop->money($c['cash_out']) }}</td>
                    <td class="text-end fw-bold">{{ $shop->money($c['net']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

@if (! empty($payments['sales']) || ! empty($payments['customer_payments']) || $payments['credit_given'] > 0)
    <h6 class="mt-4">Not in the drawer (card, mobile wallet, bank, credit)</h6>
    <table class="table table-sm">
        @foreach ($payments['sales'] as $p)
            <tr>
                <td>{{ $p['label'] }} sales ({{ $p['bills'] }} bills)</td>
                <td class="text-end">{{ $shop->money($p['received']) }}</td>
            </tr>
        @endforeach
        @foreach ($payments['customer_payments'] as $p)
            <tr>
                <td>Payments received by {{ $p['label'] }}</td>
                <td class="text-end">{{ $shop->money($p['received']) }}</td>
            </tr>
        @endforeach
        @if ($payments['credit_given'] > 0)
            <tr>
                <td>Credit given</td>
                <td class="text-end">{{ $shop->money($payments['credit_given']) }}</td>
            </tr>
        @endif
    </table>
@endif
