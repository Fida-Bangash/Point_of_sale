@php $t = $data['totals']; @endphp
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($t['total']) }}</h3><p>{{ __('Sales') }} ({{ number_format($t['count']) }})</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($t['returns']) }}</h3><p>{{ __('Returns') }}</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($t['credit']) }}</h3><p>{{ __('Sold on credit') }}</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3 class="{{ $t['profit'] < 0 ? 'rp-bad' : 'rp-good' }}">{{ $money($t['profit']) }}</h3><p>{{ __('Profit on these bills') }}</p></div></div>
</div>
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Cashier') }}</th><th>{{ __('Payment') }}</th><th class="text-end">{{ __('Total') }}</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td class="text-nowrap"><a href="{{ route('shops.view.sale', [$client['id'], $r['uuid']]) }}" class="sv-link">{{ $r['invoice_no'] }}</a><span class="sv-sub">{{ $when($r['sold_at']) }}</span>@if(in_array($r['status'], ['returned', 'partially_returned'], true))<span class="sv-sub rp-bad">{{ $r['status'] === 'returned' ? __('Returned') : __('Partly returned') }}</span>@endif</td>
                <td>{{ $r['customer_name'] ?: __('Walk-in customer') }}</td>
                <td>{{ $r['user'] ?? '-' }}</td>
                <td>{{ $r['payment_name'] ?? $method($r['payment_method']) }}</td>
                <td class="text-end">{{ $money($r['total']) }}@if($r['credit_amount'] > 0)<span class="sv-sub">{{ __('On credit') }}: {{ $money($r['credit_amount']) }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div></div>
