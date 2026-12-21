@extends('layouts.app')

@section('title', 'PIN Settings')

@section('content')
<div class="page-wrapper">
    <div class="content">
        <h4 class="mb-3">PIN Settings</h4>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        @foreach ($users as $user)
            <form method="POST" action="{{ route('pin.update', $user) }}" class="card card-body mb-2">
                @csrf
                @method('PUT')
                <strong class="mb-2">{{ $user->name }} - {{ $user->pin_hash ? 'PIN set' : 'No PIN' }}</strong>
                <div class="row g-2">
                    <div class="col-md-3"><input type="password" name="pin" class="form-control" inputmode="numeric" maxlength="6" placeholder="New PIN (empty = remove)"></div>
                    <div class="col-md-3"><input type="password" name="pin_confirmation" class="form-control" inputmode="numeric" maxlength="6" placeholder="Confirm PIN"></div>
                    <div class="col-md-4"><input type="password" name="password" class="form-control" placeholder="Your account password" required></div>
                    <div class="col-md-2"><button class="btn btn-primary w-100">Save</button></div>
                </div>
            </form>
        @endforeach
    </div>
</div>
@endsection