@php $field = [\App\Http\Controllers\ActivityLogController::class, 'fieldLabel']; @endphp
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Who') }}</th><th>{{ __('Did') }}</th><th>{{ __('What') }}</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            @php $log = (new \App\Models\ActivityLog)->forceFill($r); @endphp
            <tr>
                <td class="text-nowrap">{{ $when($r['logged_at']) }}@if($r['device'])<span class="sv-sub">{{ __('PC :device', ['device' => $r['device']]) }}</span>@endif</td>
                <td>{{ $r['user_name'] ?? __('System') }}</td>
                <td>{{ $log->actionLabel() }}</td>
                <td class="sv-wrap">{{ $log->subjectText() }}@if($r['subject_type'])<span class="sv-sub">{{ __(ucfirst($r['subject_type'])) }}</span>@endif
                    <div class="small mt-1">
                    @foreach(array_slice($log->changeList(), 0, 8, true) as $name => $change)
                    @php [$old, $new] = array_pad(array_values((array) $change), 2, null); $text = fn ($v) => is_scalar($v) ? $v : json_encode($v); @endphp
                    <div>{{ $field($name) }}: @if($old !== null && $old !== ''){{ $text($old) }} → @endif<strong>{{ $new === null || $new === '' ? '-' : $text($new) }}</strong></div>
                    @endforeach
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">{{ __('Nothing was changed in this period.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div></div>
