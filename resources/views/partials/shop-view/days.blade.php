<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>{{ __('Opened') }}</th><th>{{ __('Closed') }}</th><th>{{ __('Who') }}</th><th class="text-end">{{ __('Opening cash') }}</th><th class="text-end">{{ __('Expected') }}</th><th class="text-end">{{ __('Counted') }}</th><th class="text-end">{{ __('Difference') }}</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            @php $closed = $r['status'] === 'closed'; $diff = (float) $r['difference']; @endphp
            <tr>
                <td class="text-nowrap">{{ $when($r['opened_at']) }}</td>
                <td class="text-nowrap">@if($closed){{ $when($r['closed_at']) }}@else<span class="badge bg-success">{{ __('Open') }}</span>@endif</td>
                <td>{{ $r['user'] ?? '-' }}</td>
                <td class="text-end">{{ $money($r['opening_cash']) }}</td>
                <td class="text-end">{{ $closed ? $money($r['expected_cash']) : '-' }}</td>
                <td class="text-end">{{ $closed ? $money($r['counted_cash']) : '-' }}</td>
                <td class="text-end {{ $closed && $diff < 0 ? 'rp-bad' : '' }}">{{ $closed ? $money($diff) : '-' }}@if($closed && $diff != 0)<span class="sv-sub">{{ $diff < 0 ? __('Short') : __('Over') }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-4">{{ __('Nothing found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div></div>
