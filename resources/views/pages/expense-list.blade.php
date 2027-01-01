@extends('layouts.app')
@section('title', __('Expenses'))
@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Expenses') }}</h4>
            <h6>{{ __('Total for :filters to :filters2: :total (voided expenses not counted)', ['filters' => \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y'), 'filters2' => \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y'), 'total' => $shop->money($total)]) }}</h6>
        </div>
        <div class="page-btn d-flex gap-2">
            @can('reports.view')
                <a href="{{ route('expense-report', array_filter($filters)) }}" class="btn btn-outline-primary">{{ __('Report') }}</a>
            @endcan
            <a href="{{ route('expenses.export', array_filter($filters)) }}" class="btn btn-outline-secondary">{{ __('Export CSV') }}</a>
        </div>
    </div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @can('accounts.entry')
    <div class="card"><div class="card-body">
        @if ($counterPc)
            <p class="text-muted mb-0">{{ __('Expenses are recorded on the office PC. On this counter PC use Cash out in the cash drawer.') }}</p>
        @else
        <form method="POST" action="{{ route('expenses.store') }}" class="row g-2">
            @csrf
            <div class="col-md-3"><select name="account_id" class="form-select" required>
                @foreach ($accounts->where('is_active', true) as $a)<option value="{{ $a->id }}" @selected(old('account_id') == $a->id)>{{ $a->name }}</option>@endforeach
            </select></div>
            <div class="col-md-3"><select name="category" class="form-select" required>
                <option value="">{{ __('Select category') }}</option>
                @foreach ($categories->where('is_active', true) as $c)<option @selected(old('category') === $c->name)>{{ $c->name }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" class="form-control" placeholder="{{ __('Amount') }}" required></div>
            <div class="col-md-3"><input name="note" maxlength="255" value="{{ old('note') }}" class="form-control" placeholder="{{ __('Note') }}"></div>
            <div class="col-md-1 d-grid"><button class="btn btn-primary">{{ __('Save') }}</button></div>
            @if ($categories->where('is_active', true)->isEmpty())
                <div class="col-12"><small class="text-muted">{{ __('Add a category on the') }} <a href="{{ route('expense-category') }}">{{ __('Expense Categories') }}</a> {{ __('page first.') }}</small></div>
            @endif
        </form>
        @endif
    </div></div>
    @endcan

    <div class="card"><div class="card-body">
        <form class="row g-2 mb-3">
            <div class="col-md-3"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"></div>
            <div class="col-md-3"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"></div>
            <div class="col-md-3"><select name="category" class="form-select">
                <option value="">{{ __('All categories') }}</option>
                @foreach ($categories as $c)<option @selected($filters['category'] === $c->name)>{{ $c->name }}</option>@endforeach
            </select></div>
            <div class="col-md-2"><select name="account_id" class="form-select">
                <option value="">{{ __('All accounts') }}</option>
                @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($filters['account_id'] == $a->id)>{{ $a->name }}</option>@endforeach
            </select></div>
            <div class="col-md-1 d-grid"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
        </form>

        <div class="table-responsive"><table class="table">
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Category') }}</th><th>{{ __('Account') }}</th><th>{{ __('Note') }}</th><th>{{ __('By') }}</th><th class="text-end">{{ __('Amount') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($entries as $e)
                @php($isVoided = in_array($e->uuid, $voided, true))
                <tr @class(['text-muted' => $isVoided])>
                    <td>{{ $e->entry_date?->translatedFormat('d M Y, h:i A') }}</td>
                    <td>{{ $e->category }}</td>
                    <td>{{ $e->account?->name }}</td>
                    <td>{{ \App\Support\Language::note($e->note) }}</td>
                    <td>{{ $e->user?->name }}</td>
                    <td class="text-end">@if ($isVoided)<s>{{ $shop->money(-1 * (float) $e->amount) }}</s>@else{{ $shop->money(-1 * (float) $e->amount) }}@endif</td>
                    <td class="text-end">
                        @if ($isVoided)
                            <span class="badge bg-secondary">{{ __('Voided') }}</span>
                        @elseif (! $counterPc && auth()->user()->can('accounts.manage'))
                            <form method="POST" action="{{ route('expenses.void', $e) }}" data-confirm="{{ __('Void this expense? The money goes back to :account.', ['account' => $e->account?->name]) }}">
                                @csrf<button class="btn btn-sm btn-outline-danger">{{ __('Void') }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center">{{ __('No expenses found.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        {{ $entries->links() }}
    </div></div>
</div></div>
@endsection
