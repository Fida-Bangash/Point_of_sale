@extends('layouts.app')

@section('title', __('PIN Settings'))

@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>{{ __('PIN Settings') }}</h4>
                <h6>{{ __('Set a 4 to 6 digit PIN to unlock the screen quickly. Leave the new PIN empty to remove it.') }}</h6>
            </div>
        </div>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        @foreach ($users as $user)
            <form method="POST" action="{{ route('pin.update', $user) }}" class="card card-body pin-manage">
                @csrf
                @method('PUT')
                <div class="pin-manage-head">
                    <span class="pin-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                    <span class="pin-user-text">
                        <b>{{ $user->name }}</b>
                        <small>{{ $user->roleLabel() }}</small>
                    </span>
                    <span class="pin-state {{ $user->pin_hash ? 'is-set' : '' }}">
                        <i class="fas {{ $user->pin_hash ? 'fa-check' : 'fa-minus' }}"></i> {{ $user->pin_hash ? __('PIN set') : __('No PIN') }}
                    </span>
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label for="pin-{{ $user->id }}">{{ __('New PIN') }}</label>
                        <input type="password" id="pin-{{ $user->id }}" name="pin" class="form-control pin-field" inputmode="numeric" maxlength="6" autocomplete="off">
                    </div>
                    <div class="col-md-3">
                        <label for="pin-confirm-{{ $user->id }}">{{ __('Confirm PIN') }}</label>
                        <input type="password" id="pin-confirm-{{ $user->id }}" name="pin_confirmation" class="form-control pin-field" inputmode="numeric" maxlength="6" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label for="pin-password-{{ $user->id }}">{{ __('Your account password') }}</label>
                        <input type="password" id="pin-password-{{ $user->id }}" name="password" class="form-control" autocomplete="current-password" required>
                    </div>
                    <div class="col-md-2"><button class="btn btn-primary w-100">{{ __('Save') }}</button></div>
                </div>
            </form>
        @endforeach
    </div>
</div>
@endsection
