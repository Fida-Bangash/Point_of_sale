@extends('layouts.app')
@section('title', $account->name)
@section('content')
@php
    $lines = [
        [__('Opening balance'), $statement['opening']],
        [__('Sales received'), $statement['sales']],
        [__('Customer payments'), $statement['customer_payments']],
        [__('Cancelled customer payments'), -$statement['payments_reversed']],
        [__('Refunds paid out'), -$statement['refunds']],
    ];
    if ($account->holdsCash()) {
        $lines[] = [__('Cash drawer in / out'), $statement['drawer']];
    }
    $lines[] = [__('Transfers in'), $statement['transfers_in']];
    $lines[] = [__('Transfers out'), $statement['transfers_out']];
    $lines[] = [__('Expenses'), $statement['expenses']];
    $lines[] = [__('Corrections'), $statement['corrections']];
    $lines[] = [__('Suppliers (paid / refunds)'), $statement['suppliers'] ?? 0];
    $lines[] = [__('Accounting, scheme claims, cheques'), $statement['journal'] ?? 0];
@endphp
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>{{ $account->name }}</h4>
                <h6>{{ __('Counted since :opening_date', ['opening_date' => $account->opening_date->translatedFormat('d M Y, h:i A')]) }}</h6>
            </div>
            <a href="{{ route('accounts') }}" class="btn btn-outline-primary">{{ __('All accounts') }}</a>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="row">
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ __('Balance') }}</h5></div>
                    <div class="card-body">
                        <table class="table table-sm mb-0">
                            @foreach ($lines as [$label, $value])
                                @continue($value == 0 && $label !== __('Opening balance'))
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td class="text-end {{ $value < 0 ? 'text-danger' : '' }}">{{ $shop->money($value) }}</td>
                                </tr>
                            @endforeach
                            <tr class="fw-bold border-top">
                                <td>{{ __('Balance now') }}</td>
                                <td class="text-end {{ $statement['balance'] < 0 ? 'text-danger' : '' }}">{{ $shop->money($statement['balance']) }}</td>
                            </tr>
                        </table>
                        <div class="text-muted small mt-2">
                            {{ __('Pays in through') }}:
                            {{ collect($account->methodList())->map(fn ($m) => isset(\App\Models\MoneyAccount::METHODS[$m]) ? __(\App\Models\MoneyAccount::METHODS[$m]) : $account->name)->join(', ') ?: __('nothing yet') }}
                        </div>
                    </div>
                </div>

                @can('accounts.manage')
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ __('Correct the balance') }}</h5></div>
                    <div class="card-body">
                        <p class="text-muted small">{{ __('Entries are never edited. Use + if money turned up, - if money is missing.') }}</p>
                        <form method="POST" action="{{ route('accounts.adjust', $account) }}" class="row g-2">
                            @csrf
                            <div class="col-md-4"><input type="number" step="0.01" name="amount" class="form-control" placeholder="{{ __('Amount (+/-)') }}" required></div>
                            <div class="col-md-5"><input type="text" name="reason" maxlength="200" class="form-control" placeholder="{{ __('Reason (required)') }}" required></div>
                            <div class="col-md-3 d-grid"><button class="btn btn-outline-primary">{{ __('Save') }}</button></div>
                        </form>
                    </div>
                </div>
                @endcan
            </div>

            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ __('Entries') }}</h5></div>
                    <div class="card-body">
                        <form class="row g-2 mb-3" method="GET">
                            <div class="col-auto"><input type="date" name="from" value="{{ request('from') }}" class="form-control"></div>
                            <div class="col-auto"><input type="date" name="to" value="{{ request('to') }}" class="form-control"></div>
                            <div class="col-auto"><button class="btn btn-primary">{{ __('Filter') }}</button></div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Details') }}</th><th>{{ __('By') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                                <tbody>
                                @forelse ($entries as $e)
                                    <tr>
                                        <td>{{ $e->entry_date->translatedFormat('d M Y, h:i A') }}</td>
                                        <td>{{ $e->typeLabel() }}</td>
                                        <td>{{ $e->category ? $e->category . ($e->note ? ': ' . $e->note : '') : \App\Support\Language::note($e->note) }}</td>
                                        <td>{{ $e->user?->name }}</td>
                                        <td class="text-end {{ (float) $e->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $shop->money($e->amount) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">{{ __('No entries for this account.') }}</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        {{ $entries->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
