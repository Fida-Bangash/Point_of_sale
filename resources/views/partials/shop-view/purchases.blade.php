<div class="row g-3 mb-3">
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($data['totals']['total']) }}</h3><p>{{ __('Purchases') }} ({{ number_format($data['totals']['count']) }})</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($data['totals']['paid']) }}</h3><p>{{ __('Paid') }}</p></div></div>
</div>
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>{{ __('Purchase') }}</th><th>{{ __('Time') }}</th><th>{{ __('Supplier') }}</th><th class="text-end">{{ __('Total') }}</th><th class="text-end">{{ __('Paid') }}</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr class="{{ $r['is_void'] ? 'sv-void' : '' }}">
                <td>{{ $r['purchase_no'] }}@if($r['is_void'])<span class="sv-sub rp-bad">{{ __('Cancelled or corrected') }}</span>@endif</td>
                <td class="text-nowrap">{{ $when($r['purchased_at']) }}</td><td>{{ $r['supplier'] ?? '-' }}</td>
                <td class="text-end">{{ $money($r['total']) }}</td><td class="text-end">{{ $money($r['paid']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div></div>
