<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>{{ __('Product') }}</th><th>{{ __('SKU') }}</th><th class="text-end">{{ __('Purchase price') }}</th><th class="text-end">{{ __('Selling price') }}</th><th class="text-end">{{ __('In stock') }}</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td>{{ $r['name'] }}@unless($r['is_active']) <span class="badge bg-secondary">{{ __('Inactive') }}</span>@endunless</td>
                <td>{{ $r['sku'] ?? '-' }}</td>
                <td class="text-end">{{ $money($r['purchase_price']) }}</td>
                <td class="text-end">{{ $money($r['selling_price']) }}</td>
                <td class="text-end">{{ $qty($r['quantity']) }}@if($r['is_active'] && $r['quantity'] <= 0)<span class="sv-sub rp-bad">{{ __('Out of stock') }}</span>@elseif($r['is_active'] && $r['quantity'] <= $r['alert_quantity'])<span class="sv-sub rp-bad">{{ __('Low stock') }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div></div>
