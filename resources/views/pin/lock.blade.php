<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Unlock - {{ config('pos.brand') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
    <div class="card shadow-sm p-4" style="width: 360px">
        <h4 class="text-center mb-3">{{ config('pos.brand') }}</h4>

        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('pin.unlock') }}">
            @csrf
            <select name="user_id" class="form-select mb-3" required>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected(old('user_id', auth()->id()) == $user->id)>
                        {{ $user->name }} ({{ $user->roleLabel() }})
                    </option>
                @endforeach
            </select>
            <input type="password" name="pin" class="form-control form-control-lg text-center mb-3"
                   inputmode="numeric" maxlength="6" placeholder="Enter PIN" autocomplete="off" required autofocus>
            <button class="btn btn-primary w-100">Unlock</button>
        </form>

        @auth
            <form method="POST" action="{{ route('logout') }}" class="text-center mt-2">
                @csrf
                <button class="btn btn-link">Sign in with email</button>
            </form>
        @else
            <a href="{{ route('signin') }}" class="btn btn-link mt-2">Sign in with email</a>
        @endauth
    </div>
</body>
</html>