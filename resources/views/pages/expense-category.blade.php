@extends('layouts.app')
@section('title', 'Expense Categories')
@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header"><div class="page-title">
        <h4>Expense Categories</h4>
        <h6>A category that already has expenses can only be switched off. Unused ones can be renamed or deleted.</h6>
    </div></div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @php($canManage = ! $counterPc && auth()->user()->can('accounts.manage'))

    <div class="card"><div class="card-body">
        @if ($counterPc)
            <p class="text-muted">Categories are managed on the office PC.</p>
        @elseif ($canManage)
        <form method="POST" action="{{ route('expense-categories.store') }}" class="row g-2 mb-3">
            @csrf
            <div class="col-md-5"><input name="name" maxlength="100" value="{{ old('name') }}" class="form-control" placeholder="Category name" required></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">Add category</button></div>
        </form>
        @endif

        <table class="table">
            <thead><tr><th>Name</th><th>Status</th><th class="text-end">Expenses</th><th></th></tr></thead>
            <tbody>
            @forelse ($categories as $c)
                @php($count = (int) ($used[$c->name] ?? 0))
                <tr>
                    <td>
                        @if ($canManage && $count === 0)
                            <form method="POST" action="{{ route('expense-categories.update', $c) }}" class="d-flex gap-2">
                                @csrf @method('PUT')
                                <input name="name" maxlength="100" value="{{ $c->name }}" class="form-control form-control-sm" required>
                                <button class="btn btn-sm btn-outline-primary">Rename</button>
                            </form>
                        @else
                            {{ $c->name }}
                        @endif
                    </td>
                    <td>{!! $c->is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Off</span>' !!}</td>
                    <td class="text-end">{{ $count }}</td>
                    <td class="text-end">
                        @if ($canManage)
                        <div class="d-flex gap-2 justify-content-end">
                            <form method="POST" action="{{ route('expense-categories.toggle', $c) }}">
                                @csrf<button class="btn btn-sm btn-outline-primary">{{ $c->is_active ? 'Switch off' : 'Switch on' }}</button>
                            </form>
                            @if ($count === 0)
                            <form method="POST" action="{{ route('expense-categories.destroy', $c) }}" onsubmit="return confirm('Delete {{ $c->name }}?')">
                                @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                            @endif
                        </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center">No categories yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div></div>
@endsection
