@extends('layouts.app')
@section('title', 'Expense Categories')
@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header"><div class="page-title"><h4>Expense Categories</h4></div></div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card"><div class="card-body">
        @can('accounts.manage')
        <form method="POST" action="{{ route('expense-categories.store') }}" class="row g-2 mb-3">
            @csrf
            <div class="col-md-5"><input name="name" maxlength="100" class="form-control" placeholder="Category name" required></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary">Add category</button></div>
        </form>
        @endcan

        <table class="table">
            <thead><tr><th>Name</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($categories as $c)
                <tr>
                    <td>{{ $c->name }}</td>
                    <td>{{ $c->is_active ? 'Active' : 'Inactive' }}</td>
                    <td class="text-end">
                        @can('accounts.manage')
                        <form method="POST" action="{{ route('expense-categories.toggle', $c) }}">
                            @csrf<button class="btn btn-sm btn-outline-primary">{{ $c->is_active ? 'Disable' : 'Enable' }}</button>
                        </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="3" class="text-center">No categories yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div></div>
@endsection