<div class="row g-3 mb-3"><div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($data['owed']) }}</h3><p>{{ $owedLabel }}</p></div></div></div>
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Phone') }}</th><th>{{ __('City') }}</th><th class="text-end">{{ __('Balance') }}</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td>{{ $r['name'] }}@unless($r['is_active']) <span class="badge bg-secondary">{{ __('Inactive') }}</span>@endunless</td>
                <td>{{ $r['phone'] ?? '-' }}</td><td>{{ $r['city'] ?? '-' }}</td>
                <td class="text-end">{{ $money(abs($r['balance'])) }}@if($r['balance'] < 0)<span class="sv-sub">{{ __('Paid in advance') }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">{{ __('Nothing found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div></div>
