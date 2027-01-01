@extends('layouts.app')

@section('title', __('Shops'))

@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>{{ __('Shops') }}</h4>
                <h6>{{ __('Create clients and manage their Admin accounts') }}</h6>
            </div>
        </div>

        @if (session('status')) <div class="alert alert-success">{{ session('status') }}</div> @endif
        @if ($error) <div class="alert alert-danger" data-stay>{{ $error }}</div> @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach
            </div>
        @endif

        <div class="card mb-3">
            <div class="card-body">
                <h5 class="mb-3">{{ __('New shop and Admin account') }}</h5>
                <form method="POST" action="{{ route('shops.store') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label">{{ __('Shop name') }}</label>
                            <input class="form-control" name="shop_name" value="{{ old('shop_name') }}" required></div>
                        <div class="col-md-3"><label class="form-label">{{ __('Shop code') }}</label>
                            <input class="form-control" name="shop_code" value="{{ old('shop_code') }}" placeholder="SULTAN-01" required></div>
                        <div class="col-md-3"><label class="form-label">{{ __('Admin name') }}</label>
                            <input class="form-control" name="admin_name" value="{{ old('admin_name') }}" required></div>
                        <div class="col-md-3"><label class="form-label">{{ __('Admin phone') }}</label>
                            <input class="form-control" name="admin_phone" value="{{ old('admin_phone') }}" placeholder="03XXXXXXXXX"></div>
                        <div class="col-md-3"><label class="form-label">{{ __('Admin email') }}</label>
                            <input type="email" class="form-control" name="admin_email" value="{{ old('admin_email') }}" required></div>
                        <div class="col-md-3"><label class="form-label">{{ __('Password') }}</label>
                            <input type="password" class="form-control" name="admin_password" minlength="8" required></div>
                        <div class="col-md-3"><label class="form-label">{{ __('Confirm password') }}</label>
                            <input type="password" class="form-control" name="admin_password_confirmation" required></div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button class="btn btn-primary w-100">{{ __('Create shop') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body table-responsive">
                <table class="table">
                    <thead>
                        <tr><th>{{ __('Shop') }}</th><th>{{ __('Admin') }}</th><th>{{ __('Accounts') }}</th><th>{{ __('Status') }}</th><th>{{ __('Actions') }}</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($shops as $shop)
                        <tr>
                            <td><strong>{{ $shop['name'] }}</strong><br><small>{{ $shop['code'] }}</small></td>
                            <td>
                                @if ($shop['admin'])
                                    {{ $shop['admin']['name'] }}<br><small>{{ $shop['admin']['email'] }}</small>
                                @else
                                    <small class="text-muted">{{ __('No Admin') }}</small>
                                @endif
                            </td>
                            <td>{{ $shop['accounts_count'] }}</td>
                            <td>
                                <span class="badge {{ $shop['is_active'] ? 'bg-success' : 'bg-danger' }}">
                                    {{ $shop['is_active'] ? __('Active') : __('Disabled') }}
                                </span>
                                {{-- Not sent by a server from before this was added --}}
                                @if (array_key_exists('last_sync_at', $shop))
                                    <small class="d-block mt-1 text-muted">{{ __('Last data received') }}:<br>{{ $shop['last_sync_at'] ? \Illuminate\Support\Carbon::parse($shop['last_sync_at'])->diffForHumans() : __('Never') }}</small>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('shops.view', $shop['id']) }}" class="btn btn-sm btn-primary mb-2"><i data-feather="eye" class="feather-14 me-1"></i>{{ __('Open shop') }}</a>
                                <form method="POST" action="{{ route('shops.toggle', $shop['id']) }}" class="mb-2">
                                    @csrf
                                    <button class="btn btn-sm {{ $shop['is_active'] ? 'btn-danger' : 'btn-success' }}">
                                        {{ $shop['is_active'] ? __('Disable') : __('Enable') }}
                                    </button>
                                </form>
                                @if ($shop['admin'])
                                    <details>
                                        <summary>{{ __('Reset Admin password') }}</summary>
                                        <form method="POST" action="{{ route('shops.password', $shop['id']) }}" class="mt-2">
                                            @csrf @method('PUT')
                                            <input type="password" class="form-control mb-2" name="password" placeholder="{{ __('New password') }}" minlength="8" required>
                                            <input type="password" class="form-control mb-2" name="password_confirmation" placeholder="{{ __('Confirm') }}" required>
                                            <button class="btn btn-sm btn-primary">{{ __('Save') }}</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">{{ __('No shops.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection