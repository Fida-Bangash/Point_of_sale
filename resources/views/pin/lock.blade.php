<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
<head>
    @include('partials.language')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Unlock - :config', ['config' => config('pos.brand')]) }}</title>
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
                <span class="pin-lock-icon" aria-hidden="true"><i class="fas fa-lock"></i></span>
                <h1>{{ __('Enter your PIN') }}</h1>

                <div class="pin-entry {{ $errors->any() ? 'is-error' : '' }}">
                    <input type="password" name="pin" id="pin" inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6"
                           autocomplete="off" aria-label="{{ __('PIN, 4 to 6 digits') }}" aria-describedby="pin-message" required autofocus>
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
                    <button type="button" class="is-tool" data-clear>{{ __('Clear') }}</button>
                    <button type="button" data-digit="0">0</button>
                    <button type="button" class="is-tool" data-back aria-label="{{ __('Delete last digit') }}"><i class="fas fa-backspace"></i></button>
                </div>

                <button type="submit" class="pin-submit"><i class="fas fa-lock-open"></i> {{ __('Unlock') }}</button>
            </form>
        </div>

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="pin-alt">{{ __('Sign in with email') }}</button>
            </form>
        @else
            <a href="{{ route('signin') }}" class="pin-alt">{{ __('Sign in with email') }}</a>
        @endauth
        <form method="POST" action="{{ route('language.update') }}" id="language-form">@csrf</form>
        @include('partials.language-menu', ['plain' => true, 'class' => 'is-dark'])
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

            // Typing a digit works wherever the focus is.
            document.addEventListener('keydown', e => {
                if (/^\d$/.test(e.key) && !e.ctrlKey && !e.altKey && !e.metaKey) pin.focus();
            });

            form.addEventListener('submit', () => { submit.disabled = true; });
            window.addEventListener('pageshow', draw);
            draw();
        })();
    </script>
<script src="{{ asset('assets/js/popups.js') }}?v={{ @filemtime(public_path('assets/js/popups.js')) }}"></script>
</body>
</html>
