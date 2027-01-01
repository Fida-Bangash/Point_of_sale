<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Restore - :config', ['config' => config('pos.brand')]) }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/img/smartbiz/brand-icon.svg') }}">
        <link rel="shortcut icon" type="image/png" href="{{ asset('assets/img/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}?v={{ @filemtime(public_path('assets/css/style.css')) }}">
    @include('partials.auto-dismiss')
</head>
<body class="account-page">
<div class="main-wrapper">
    <div class="account-content">
        <div class="login-wrapper signin-wrap">
            <div class="login-content">

                @if (session('status'))
                    <div class="alert alert-info" data-flash>{{ session('status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <form method="POST" action="{{ route('restore.store') }}" id="restoreForm">
                    @csrf
                    <div class="login-userset">
                        <div class="login-userheading">
                            <h3>{{ __('Restore my data') }}</h3>
                            <h4>{{ __('Enter the admin email and password you used on your old computer.') }}</h4>
                        </div>

                        @if ($needsUrl)
                            <div class="form-login mb-3">
                                <label class="form-label">{{ __('Server URL') }}</label>
                                <input type="url" name="url" class="form-control"
                                    value="{{ old('url') }}" placeholder="https://your-server.com" required>
                            </div>
                        @endif

                        <div class="form-login mb-3">
                            <label class="form-label">{{ __('Admin email') }}</label>
                            <input type="email" name="email" class="form-control"
                                value="{{ old('email') }}" autocomplete="username" required>
                        </div>

                        <div class="form-login mb-3">
                            <label class="form-label">{{ __('Password') }}</label>
                            <input type="password" name="password" class="form-control"
                                autocomplete="current-password" required>
                        </div>

                        @if (session('devices'))
                            <div class="form-login mb-3">
                                <label class="form-label">{{ __('Which computer?') }}</label>
                                <select name="device_id" class="form-control" required>
                                    @foreach (session('devices') as $dev)
                                        <option value="{{ $dev['id'] }}">
                                            {{ $dev['name'] }} — {{ __('last backup') }}: {{ $dev['last_sync_at'] ?? 'never' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div class="form-login">
                            <button type="submit" class="btn btn-login" id="restoreBtn">{{ __('Restore') }}</button>
                        </div>

                        <p class="text-muted text-center mt-3 mb-0" id="restoreWait" style="display:none">
                            {{ __('Restoring... please wait, do not close the app.') }}
                        </p>

                        <div class="signinform text-center mt-3">
                            <a href="{{ route('signin') }}" class="hover-a">{{ __('Back to sign in') }}</a>
                        </div>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>
<script>
    document.getElementById('restoreForm').addEventListener('submit', function () {
        var b = document.getElementById('restoreBtn');
        b.disabled = true;
        b.textContent = __('Restoring...');
        document.getElementById('restoreWait').style.display = 'block';
    });
</script>
<script src="{{ asset('assets/js/popups.js') }}?v={{ @filemtime(public_path('assets/js/popups.js')) }}"></script>
</body>
</html>