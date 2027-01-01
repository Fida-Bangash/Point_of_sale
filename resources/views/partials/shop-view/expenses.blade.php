<div class="row g-3 mb-3"><div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($data['spent']) }}</h3><p>{{ __('Expenses') }}</p></div></div></div>
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Category') }}</th><th>{{ __('Note') }}</th><th>{{ __('Who') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr class="{{ $r['is_void'] ? 'sv-void' : '' }}">
                <td class="text-nowrap">{{ $when($r['entry_date']) }}</td>
                <td>{{ $r['category'] }}@if($r['is_void'])<span class="sv-sub rp-bad">{{ __('Voided') }}</span>@endif</td>
                <td>{{ $r['note'] }}</td><td>{{ $r['user'] ?? '-' }}</td>
                <td class="text-end">{{ $money($r['amount']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div></div>
