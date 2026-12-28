@php
    $selectedId = (int) old('user_id', auth()->id());
    if (! $users->contains('id', $selectedId)) {
        $selectedId = $users->first()->id;
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Unlock - {{ config('pos.brand') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/img/smartbiz/brand-icon.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/fontawesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/pos-pro.css') }}?v={{ @filemtime(public_path('assets/css/pos-pro.css')) }}">
    @include('partials.zoom')
    @include('partials.auto-dismiss')
</head>
<body class="pin-screen">
    <main class="pin-box">
        <img class="pin-logo" src="{{ asset('assets/img/smartbiz/brand-logo-dark.svg') }}" alt="{{ config('pos.brand') }}">

        <div class="pin-card">
            <form method="POST" action="{{ route('pin.unlock') }}" id="pin-form">
                @csrf
                <h1>Enter your PIN</h1>

                <div class="pin-users {{ $users->count() === 1 ? 'is-single' : '' }}" role="radiogroup" aria-label="User">
                    @foreach ($users as $user)
                        <label class="pin-user">
                            <input type="radio" name="user_id" value="{{ $user->id }}" @checked($selectedId === $user->id) required>
                            <span class="pin-user-body">
                                <span class="pin-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                                <span class="pin-user-text">
                                    <b>{{ $user->name }}</b>
                                    <small>{{ $user->roleLabel() }}</small>
                                </span>
                            </span>
                        </label>
                    @endforeach
                </div>

                <div class="pin-entry {{ $errors->any() ? 'is-error' : '' }}">
                    <input type="password" name="pin" id="pin" inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6"
                           autocomplete="off" aria-label="PIN, 4 to 6 digits" aria-describedby="pin-message" required autofocus>
                    <div class="pin-dots" aria-hidden="true">
                        @for ($i = 0; $i < 6; $i++)
                            <span @class(['is-extra' => $i >= 4])></span>
                        @endfor
                    </div>
                </div>
                <p class="pin-message" id="pin-message" role="alert" data-clear-message>{{ $errors->first() }}</p>

                <div class="pin-pad">
                    @foreach (range(1, 9) as $digit)
                        <button type="button" data-digit="{{ $digit }}">{{ $digit }}</button>
                    @endforeach
                    <button type="button" class="is-tool" data-clear>Clear</button>
                    <button type="button" data-digit="0">0</button>
                    <button type="button" class="is-tool" data-back aria-label="Delete last digit"><i class="fas fa-backspace"></i></button>
                </div>

                <button type="submit" class="pin-submit"><i class="fas fa-lock-open"></i> Unlock</button>
            </form>
        </div>

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="pin-alt">Sign in with email</button>
            </form>
        @else
            <a href="{{ route('signin') }}" class="pin-alt">Sign in with email</a>
        @endauth
    </main>

    <script>
        (() => {
            const form = document.getElementById('pin-form');
            const pin = document.getElementById('pin');
            const entry = form.querySelector('.pin-entry');
            const message = document.getElementById('pin-message');
            const dots = form.querySelectorAll('.pin-dots span');
            const submit = form.querySelector('.pin-submit');

            // The on-screen keypad replaces the touch keyboard; a real keyboard still works.
            pin.inputMode = 'none';

            const draw = () => {
                dots.forEach((dot, i) => dot.classList.toggle('is-on', i < pin.value.length));
                submit.disabled = pin.value.length < 4;
            };
            const set = value => {
                pin.value = value.replace(/\D/g, '').slice(0, 6);
                entry.classList.remove('is-error');
                message.textContent = '';
                draw();
            };

            pin.addEventListener('input', () => set(pin.value));

            form.querySelector('.pin-pad').addEventListener('click', e => {
                const key = e.target.closest('button');
                if (!key) return;
                if (key.dataset.digit) set(pin.value + key.dataset.digit);
                else if ('back' in key.dataset) set(pin.value.slice(0, -1));
                else set('');
                pin.focus();
            });

            form.querySelectorAll('[name=user_id]').forEach(user => {
                user.addEventListener('change', () => set(''));
                // Mouse or touch pick: go straight to the PIN. Arrow keys keep moving between users.
                user.addEventListener('click', e => { if (e.detail) pin.focus(); });
                if (user.checked) user.closest('.pin-user').scrollIntoView({ block: 'nearest' });
            });

            // Typing a digit works wherever the focus is.
            document.addEventListener('keydown', e => {
                if (/^\d$/.test(e.key) && !e.ctrlKey && !e.altKey && !e.metaKey) pin.focus();
            });

            form.addEventListener('submit', () => { submit.disabled = true; });
            window.addEventListener('pageshow', draw);
            draw();
        })();
    </script>
</body>
</html>
