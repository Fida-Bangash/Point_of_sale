@php $p = $data['profile']; $top = max(array_column($data['days'], 'total') ?: [0]); @endphp
@foreach ([[__('Today'), $data['today']], [__('This month'), $data['month']]] as [$title, $t])
<h5 class="mb-2">{{ $title }}</h5>
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($t['net']) }}</h3><p>{{ __('Sales after returns') }}</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ number_format($t['count']) }}</h3><p>{{ __('Bills') }}</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($t['received']) }}</h3><p>{{ __('Received') }}</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3 class="{{ $t['profit'] < 0 ? 'rp-bad' : 'rp-good' }}">{{ $money($t['profit']) }}</h3><p>{{ __('Profit on these bills') }}</p></div></div>
</div>
@endforeach
<div class="row g-3 mb-4">
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($data['customers_owe']) }}</h3><p>{{ __('Customers owe the shop') }}</p></div></div>
    <div class="col-xl-3 col-sm-6"><div class="rp-stat"><h3>{{ $money($data['suppliers_owed']) }}</h3><p>{{ __('The shop owes suppliers') }}</p></div></div>
    <div class="col-xl-3 col-sm-6"><a class="rp-stat d-block" href="{{ route('shops.view', [$client['id'], 'stock', 'status' => 'low']) }}"><h3>{{ number_format($data['stock']['low']) }}</h3><p>{{ __('Low stock') }}</p></a></div>
    <div class="col-xl-3 col-sm-6"><a class="rp-stat d-block" href="{{ route('shops.view', [$client['id'], 'stock', 'status' => 'out']) }}"><h3 class="{{ $data['stock']['out'] ? 'rp-bad' : '' }}">{{ number_format($data['stock']['out']) }}</h3><p>{{ __('Out of stock') }}</p></a></div>
</div>
<div class="row">
    <div class="col-lg-8"><div class="card sv-fill"><div class="card-body">
        <h5 class="mb-3">{{ __('Sales of the last 14 days') }}</h5>
        <div class="sv-chart">
            @foreach($data['days'] as $d)
            <div title="{{ $when($d['day'], 'd M Y') }}: {{ $money($d['total']) }}"><i style="height: {{ $top > 0 ? round($d['total'] / $top * 82, 1) : 0 }}%"></i><span>{{ $when($d['day'], 'd') }}</span></div>
            @endforeach
        </div>
    </div></div></div>
    <div class="col-lg-4"><div class="card sv-fill"><div class="card-body">
        <h5 class="mb-3">{{ __('Best sellers this month') }}</h5>
        <table class="table sv-small mb-0"><tbody>
            @forelse($data['top'] as $r)
            <tr><td>{{ $r['name'] }}<span class="sv-sub">{{ $money($r['amount']) }}</span></td><td class="text-end">{{ $qty($r['qty']) }}</td></tr>
            @empty
            <tr><td class="text-muted">{{ __('Nothing sold this month yet.') }}</td></tr>
            @endforelse
        </tbody></table>
    </div></div></div>
</div>
<div class="row">
    <div class="col-xl-4 col-lg-6"><div class="card sv-fill"><div class="card-body">
        <h5 class="mb-3">{{ __('Shop profile') }}</h5>
        <dl class="sv-facts">
            <dt>{{ __('Name') }}</dt><dd>{{ $p['shop_name'] }}</dd>
            <dt>{{ __('Phone') }}</dt><dd>{{ $p['phone'] ?? '-' }}</dd>
            <dt>{{ __('Email') }}</dt><dd>{{ $p['email'] ?? '-' }}</dd>
            <dt>{{ __('Address') }}</dt><dd>{{ $p['address'] ?? '-' }}</dd>
            <dt>{{ __('Client since') }}</dt><dd>{{ $when($p['created_at'], 'd M Y') }}</dd>
            <dt>{{ __('Cash day') }}</dt><dd>@forelse($data['open_days'] as $d)<div>{{ __('Open since :time', ['time' => $when($d['opened_at'])]) }}@if($d['user'])<span class="sv-sub">{{ $d['user'] }}</span>@endif</div>@empty{{ __('Closed') }}@endforelse</dd>
        </dl>
    </div></div></div>
    <div class="col-xl-4 col-lg-6"><div class="card sv-fill"><div class="card-body">
        <h5 class="mb-3">{{ __('Users') }}</h5>
        <table class="table sv-small mb-0"><tbody>
            @foreach($data['staff'] as $u)
            <tr><td>{{ $u['name'] }}<span class="sv-sub">{{ $u['email'] }}</span></td><td class="text-end">{{ __(\App\Models\User::ROLE_LABELS[$u['role']] ?? $u['role']) }}@unless($u['is_active'])<span class="sv-sub rp-bad">{{ __('Disabled') }}</span>@endunless</td></tr>
            @endforeach
        </tbody></table>
    </div></div></div>
    <div class="col-xl-4 col-lg-6"><div class="card sv-fill"><div class="card-body">
        <h5 class="mb-3">{{ __('PCs of the shop') }}</h5>
        <table class="table sv-small mb-0"><tbody>
            @forelse($data['pcs'] as $pc)
            <tr><td>{{ $pc['code'] ? __('PC :device', ['device' => $pc['code']]) : $pc['name'] }}<span class="sv-sub">{{ $pc['name'] }} · {{ $pc['role'] === 'counter' ? __('Counter') : __('Office') }}</span></td><td class="text-end">{{ $ago($pc['last_sync_at']) }}@unless($pc['is_active'])<span class="sv-sub rp-bad">{{ __('Disabled') }}</span>@endunless</td></tr>
            @empty
            <tr><td class="text-muted">{{ __('No PC has signed in yet.') }}</td></tr>
            @endforelse
        </tbody></table>
    </div></div></div>
</div>
