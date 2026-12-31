@extends('layouts.app')
@section('title', 'Accounts')
@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>Accounts</h4>
                <h6>Where the money is: till, bank and mobile wallets</h6>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- ===== Balances ===== --}}
        <div class="row mb-3">
            <div class="col-md-3">
                <div class="card border-primary h-100"><div class="card-body">
                    <div class="text-muted small">Total money</div>
                    <h4 class="mb-0">{{ $shop->money($total) }}</h4>
                    <div class="text-muted small mt-1">Across {{ count($balances) }} active accounts</div>
                </div></div>
            </div>
            @foreach ($balances as $b)
                <div class="col-md-3">
                    <div class="card h-100"><div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="text-muted small">{{ $b['account']->name }}</div>
                            <span class="badge bg-light text-dark">{{ $types[$b['account']->type] ?? $b['account']->type }}</span>
                        </div>
                        <h4 class="mb-1 {{ $b['balance'] < 0 ? 'text-danger' : '' }}">{{ $shop->money($b['balance']) }}</h4>
                        <a href="{{ route('accounts.show', $b['account']) }}" class="small">View statement</a>
                    </div></div>
                </div>
            @endforeach
        </div>

        @can('accounts.entry')
        <div class="row">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Transfer money</h5></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('accounts.transfer') }}" class="row g-2">
                            @csrf
                            <div class="col-md-6">
                                <label class="form-label">From</label>
                                <select name="from_account_id" class="form-select" required>
                                    @foreach ($balances as $b)
                                        <option value="{{ $b['account']->id }}" @selected(old('from_account_id') == $b['account']->id)>{{ $b['account']->name }} ({{ $shop->money($b['balance']) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">To</label>
                                <select name="to_account_id" class="form-select" required>
                                    @foreach ($balances as $b)
                                        <option value="{{ $b['account']->id }}" @selected(old('to_account_id', $balances[1]['account']->id ?? null) == $b['account']->id)>{{ $b['account']->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="Amount" value="{{ old('amount') }}" required>
                            </div>
                            <div class="col-md-5">
                                <input type="text" name="note" maxlength="200" class="form-control" placeholder="Note (e.g. bank deposit)" value="{{ old('note') }}">
                            </div>
                            <div class="col-md-3 d-grid"><button class="btn btn-primary">Transfer</button></div>
                        </form>
                        <div class="form-text mt-2">Moving cash in or out of the till needs an open day, so the drawer stays correct.</div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Record an expense</h5></div>
                    <div class="card-body">
                        @if ($counterPc)
                        <p class="text-muted mb-0">Expenses are recorded on the office PC. On this counter PC use Cash out in the cash drawer.</p>
                        @else
                        <form method="POST" action="{{ route('accounts.expense') }}" class="row g-2">
                            @csrf
                            <div class="col-md-6">
                                <label class="form-label">Paid from</label>
                                <select name="account_id" class="form-select" required>
                                    @foreach ($balances as $b)
                                        <option value="{{ $b['account']->id }}" @selected(old('account_id') == $b['account']->id)>{{ $b['account']->name }} ({{ $shop->money($b['balance']) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Category</label>
                                <select name="category" class="form-select" required>
                                    <option value="">Select category</option>
                                    @foreach ($categories as $c)<option @selected(old('category') === $c)>{{ $c }}</option>@endforeach
                                </select>
                                @if ($categories->isEmpty())
                                    <small class="text-muted">Add categories on the <a href="{{ url('/expense-category') }}">Expense Categories</a> page first.</small>
                                @endif
                            </div>
                            <div class="col-md-4">
                                <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="Amount" required>
                            </div>
                            <div class="col-md-5">
                                <input type="text" name="note" maxlength="255" class="form-control" placeholder="Note (optional)">
                            </div>
                            <div class="col-md-3 d-grid"><button class="btn btn-outline-primary">Save expense</button></div>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        @endcan

        {{-- ===== Recent activity ===== --}}
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Recent entries</h5></div>
            <div class="card-body table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr><th>Date</th><th>Account</th><th>Type</th><th>Details</th><th>By</th><th class="text-end">Amount</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($recent as $e)
                        <tr>
                            <td>{{ $e->entry_date->format('d M Y, h:i A') }}</td>
                            <td>{{ $e->account?->name }}</td>
                            <td>{{ $e->typeLabel() }}</td>
                            <td>{{ $e->category ? $e->category . ($e->note ? ': ' . $e->note : '') : $e->note }}</td>
                            <td>{{ $e->user?->name }}</td>
                            <td class="text-end {{ (float) $e->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $shop->money($e->amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted text-center">No transfers or expenses yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ===== Manage accounts ===== --}}
        @can('accounts.manage')
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Manage accounts</h5></div>
            <div class="card-body">
                <div class="alert alert-info small">
                    Set each account's <strong>opening balance</strong> once: how much money it holds today. Only sales,
                    payments and entries made after the opening date are counted from then on.
                </div>

                @foreach ($allAccounts as $a)
                    <details class="border rounded p-3 mb-2">
                        <summary class="fw-semibold">
                            {{ $a->name }}
                            <span class="text-muted small">({{ $types[$a->type] ?? $a->type }})</span>
                            @unless ($a->is_active) <span class="badge bg-secondary">Off</span> @endunless
                        </summary>
                        <div class="mt-3">
                            @include('partials.account-form', ['account' => $a, 'types' => $types, 'methods' => $methods])
                        </div>
                    </details>
                @endforeach

                @if ($counterPc)
                <p class="text-muted mb-0">A new bank or wallet is added on the office PC. This counter PC receives it through sync.</p>
                @else
                <details class="border rounded p-3 border-primary">
                    <summary class="fw-semibold text-primary">+ Add an account</summary>
                    <div class="mt-3">
                        @include('partials.account-form', ['account' => null, 'types' => $types, 'methods' => $methods])
                    </div>
                </details>
                @endif
            </div>
        </div>
        @endcan
    </div>
</div>
@endsection
