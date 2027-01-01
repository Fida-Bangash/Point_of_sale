@extends('layouts.app')
@section('title', __('Expense Categories'))
@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header"><div class="page-title">
        <h4>{{ __('Expense Categories') }}</h4>
        <h6>{{ __('A category that already has expenses can only be switched off. Unused ones can be renamed or deleted.') }}</h6>
    </div></div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @php($canManage = ! $counterPc && auth()->user()->can('accounts.manage'))

    <div class="card"><div class="card-body">
        @if ($counterPc)
            <p class="text-muted">{{ __('Categories are managed on the office PC.') }}</p>
        @elseif ($canManage)
        <form method="POST" action="{{ route('expense-categories.store') }}" class="row g-2 mb-3">
            @csrf
            <div class="col-md-5"><input name="name" maxlength="100" value="{{ old('name') }}" class="form-control" placeholder="{{ __('Category name') }}" required></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Add category') }}</button></div>
        </form>
        @endif

        <table class="table">
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Expenses') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($categories as $c)
                @php($count = (int) ($used[$c->name] ?? 0))
                <tr>
                    <td>
                        @if ($canManage && $count === 0)
                            <form method="POST" action="{{ route('expense-categories.update', $c) }}" class="d-flex gap-2">
                                @csrf @method('PUT')
                                <input name="name" maxlength="100" value="{{ $c->name }}" class="form-control form-control-sm" required>
                                <button class="btn btn-sm btn-outline-primary">{{ __('Rename') }}</button>
                            </form>
                        @else
                            {{ $c->name }}
                        @endif
                    </td>
                    <td><span class="badge {{ $c->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $c->is_active ? __('Active') : __('Off') }}</span></td>
                    <td class="text-end">{{ $count }}</td>
                    <td class="text-end">
                        @if ($canManage)
                        <div class="d-flex gap-2 justify-content-end">
                            <form method="POST" action="{{ route('expense-categories.toggle', $c) }}">
                                @csrf<button class="btn btn-sm btn-outline-primary">{{ $c->is_active ? __('Switch off') : __('Switch on') }}</button>
                            </form>
                            @if ($count === 0)
                            <form method="POST" action="{{ route('expense-categories.destroy', $c) }}" data-confirm="{{ __('Delete :name?', ['name' => $c->name]) }}">
                                @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button>
                            </form>
                            @endif
                        </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center">{{ __('No categories yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div></div>
@endsection
