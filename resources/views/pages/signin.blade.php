<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}">
    <head>
    @include('partials.language')
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ __('Sign in - :config', ['config' => config('pos.brand')]) }}</title>

        <link rel="icon" type="image/svg+xml" href="{{ asset('assets/img/smartbiz/brand-icon.svg') }}">
        <link rel="shortcut icon" type="image/png" href="{{ asset('assets/img/favicon.png') }}">
        <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/fontawesome.min.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}?v={{ @filemtime(public_path('assets/css/style.css')) }}">
        <link rel="stylesheet" href="{{ asset('assets/css/pos-pro.css') }}?v={{ @filemtime(public_path('assets/css/pos-pro.css')) }}">

        <style>
            /* Same layout as reset-password / register: form on the left half, picture on the right half
               (illustration is hidden on small screens by the template) */
            .login-wrapper.signin-wrap { background: #fff; }
            /* the space at the top is for the language picker in the corner */
            .login-wrapper.signin-wrap .login-content { position: relative; background: #fff; padding: 64px 24px; }

            /* Illustration like the register page; uses the 3x HD version (2118x3222)
               so it stays sharp on a half-screen panel */
            /* Right half: the shop's own panel (midnight with a gold glow) */
            .signin-wrap .login-img {
                overflow: hidden; position: relative; display: flex; align-items: center; justify-content: center;
                background: radial-gradient(circle at 25% 20%, rgba(210, 167, 90, .32), rgba(210, 167, 90, 0) 42%),
                            radial-gradient(circle at 85% 90%, rgba(210, 167, 90, .18), rgba(210, 167, 90, 0) 38%),
                            linear-gradient(160deg, #18233b, #0e1628 60%, #070c17) !important;
            }
            .signin-wrap .login-img::before {
                content: ""; position: absolute; inset: 0;
                background-image: linear-gradient(rgba(255,255,255,.035) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.035) 1px, transparent 1px);
                background-size: 44px 44px;
                mask-image: radial-gradient(circle at center, #000 30%, transparent 75%);
            }
            .si-panel { position: relative; max-width: 440px; padding: 40px; color: #fff; }
            .si-mark {
                width: 64px; height: 64px; border-radius: 18px; display: flex; align-items: center; justify-content: center;
                background: linear-gradient(135deg, #d2a75a, #b3863a); color: #0e1628; font-size: 30px; font-weight: 800;
                box-shadow: 0 18px 40px rgba(179, 134, 58, .35), inset 0 0 0 1px rgba(255,255,255,.3); margin-bottom: 28px;
            }
            .si-logo { width: 84px; height: 94px; margin-bottom: 26px; filter: drop-shadow(0 18px 36px rgba(179, 134, 58, .35)); }
            .si-gold { background: linear-gradient(180deg, #FFB45E, #F5841F); -webkit-background-clip: text; background-clip: text; color: transparent; }
            .si-panel h2 { color: #fff; font-size: 34px; font-weight: 800; letter-spacing: -.02em; margin-bottom: 10px; }
            .si-panel p { color: #b6bfd1; font-size: 15px; line-height: 1.6; margin-bottom: 28px; }
            .si-panel ul { list-style: none; padding: 0; margin: 0; }
            .si-panel li { display: flex; gap: 12px; align-items: flex-start; color: #e3e7ef; font-size: 14px; padding: 10px 0; border-top: 1px solid rgba(255,255,255,.07); }
            .si-panel li span.si-dot { flex: 0 0 22px; height: 22px; border-radius: 7px; background: rgba(210, 167, 90, .18); color: #ecd3a0; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; }
            .si-panel li small { display: block; color: #8f99ae; font-size: 12.5px; }
            .si-brand { display: flex; align-items: center; gap: 12px; margin-bottom: 34px; }
            .si-brand .pp-mark { width: 44px; height: 44px; flex-basis: 44px; font-size: 20px; border-radius: 12px; margin: 0; }
            .si-brand b { display: block; color: #0e1628; font-size: 18px; font-weight: 800; line-height: 1.1; }
            .si-brand small { color: #8a6420; font-size: 10.5px; font-weight: 700; letter-spacing: .18em; text-transform: uppercase; }

            #signin-form { width: 100%; max-width: 400px; }
            .signin-wrap .login-userset {
                width: 100%;
                max-width: 440px;
                background: transparent;
                border: 0;
                box-shadow: none;
                padding: 0;
            }

            .signin-wrap .login-userheading h3 { font-weight: 700; letter-spacing: -0.01em; }
            .signin-wrap .login-userheading h4 { color: #6b7280; font-weight: 400; line-height: 1.5; }

            .signin-wrap .form-login { margin-bottom: 16px; }
            .signin-wrap .form-login > label { font-weight: 600; margin-bottom: 6px; }

            .signin-wrap .form-login input:not([type="checkbox"]),
            .signin-wrap .pass-input {
                height: 46px;
                border-radius: 8px;
                transition: border-color .15s, box-shadow .15s;
            }
            .signin-wrap .form-login input:focus,
            .signin-wrap .pass-input:focus {
                border-color: #b3863a;
                box-shadow: 0 0 0 3px rgba(179, 134, 58, .2);
                outline: 0;
            }
            .signin-wrap .is-invalid { border-color: #dc3545 !important; }

            .field-hint { color: #6b7280; font-size: 13px; margin-top: 6px; display: block; min-height: 18px; }
            .field-hint.bad { color: #dc3545; }

            .signin-wrap .btn-login { height: 50px; border-radius: 12px; font-weight: 700; width: 100%; box-shadow: 0 10px 24px rgba(14, 22, 40, .18); }
            .signin-wrap .login-userheading h3 { font-size: 28px; color: #0e1628; }
            .form-status { margin: 10px 0 0; text-align: center; font-size: 13px; color: #6b7280; min-height: 18px; }

            @media (max-width: 575.98px) {
                .login-wrapper.signin-wrap .login-content { padding: 64px 18px 24px; }
            }
        </style>
        @include('partials.zoom')
    @include('partials.auto-dismiss')
    </head>
    <body class="account-page">

        <div id="global-loader">
            <div class="whirly-loader"></div>
        </div>

        <div class="main-wrapper">
            <div class="account-content">
                <div class="login-wrapper signin-wrap">
                    <div class="login-content">

                    @if (session('status'))
                    <div class="alert alert-info" data-flash>
                         {{ session('status') }}
                    </div>
                    @endif

                       @include('partials.language-menu', ['plain' => true, 'class' => 'is-corner'])
                       <form method="POST" action="{{ url('/signin') }}" id="signin-form" novalidate>
                            @csrf
                            <div class="login-userset">
                                @php
                                    $siShop = rescue(fn () => \App\Models\ShopSetting::current(), null, false);
                                    $siName = $siShop?->shop_name ?: config('pos.brand');
                                    $siLogo = rescue(fn () => $siShop?->logoUrl(), null, false);
                                    $siInitial = mb_strtoupper(mb_substr(trim($siName), 0, 1)) ?: 'P';
                                @endphp
                                <div class="si-brand">
                                    <img src="{{ asset('assets/img/smartbiz/brand-logo.svg') }}" alt="{{ config('pos.brand') }}" style="height:64px;width:auto;">
                                </div>

                                <div class="login-userheading">
                                    <h3>{{ __('Sign in') }}</h3>
                                    <h4>{{ __('Use your email and password to open the POS.') }}</h4>
                                </div>

                                {{-- Email --}}
                                <div class="form-login">
                                    <label for="email">{{ __('Email address') }}</label>
                                    <div class="form-addons">
                                        <input type="email" id="email" name="email" class="form-control @error('email') is-invalid @enderror"
                                               placeholder="you@example.com" autocomplete="email"
                                                value ="{{ old('email') }}">
                                        <img src="{{ asset('assets/img/icons/mail.svg') }}" alt="">
                                    </div>
                                   <span class="field-hint bad" data-for="email">@error('email'){{ $message }}@enderror</span>
                                </div>

                                {{-- Password --}}
                                <div class="form-login">
                                    <label for="password">{{ __('Password') }}</label>
                                    <div class="pass-group">
                                        <input type="password" id="password" name="password" class="pass-input @error('password') is-invalid @enderror"
                                               autocomplete="current-password">
                                        <span class="fas toggle-password fa-eye-slash"></span>
                                    </div>
                                   <span class="field-hint bad" data-for="password">@error('password'){{ $message }}@enderror</span>
                                </div>

                                {{-- Remember me / Forgot password --}}
                                <div class="form-login authentication-check">
                                    <div class="row">
                                        <div class="col-12 d-flex align-items-center justify-content-between">
                                            <div class="custom-control custom-checkbox">
                                                <label class="checkboxs ps-4 mb-0 pb-0 line-height-1">
                                                    <input type="checkbox" name="remember">
                                                    <span class="checkmarks"></span>{{ __('Remember me') }}
                                                </label>
                                            </div>
                                            <div class="text-end">
                                                {{-- <a class="forgot-link" href="{{ url('/forgot-password') }}">Forgot password?</a> --}}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-login">
                                    <button type="submit" class="btn btn-login">{{ __('Sign in') }}</button>
                                    <p class="form-status" id="form-status" aria-live="polite"></p>
                                </div>

                                @if ($canRegister)
                                <div class="signinform text-center">
                                    <h4>{{ __('New here?') }}
                                    {{-- <a href="{{ url('/register') }}" class="hover-a">Create an account</a> --}}
                                    </h4>
                                </div>
                                <div class="signinform text-center">
                                    <h4>
                                    {{-- <a href="{{ route('restore.show') }}" class="hover-a">Restore my data from cloud</a> --}}
                                    </h4>
                                </div>
                                @endif
                                

                                <!-- <div class="my-4 d-flex justify-content-center align-items-center copyright-text">
                                    <p>&copy; {{ date('Y') }} {{ config('pos.brand') }}. All rights reserved.</p>
                                </div> -->
                            </div>
                        </form>
                        <form method="POST" action="{{ route('language.update') }}" id="language-form">@csrf</form>

                    </div>

                    <div class="login-img">
                        <div class="si-panel">
                            <img src="{{ asset('assets/img/smartbiz/brand-mark.svg') }}" alt="" class="si-logo">
                            <h2>Smart<span class="si-gold">Biz</span></h2>
                            <p>{{ $siShop?->shop_name ? $siShop->shop_name . ' — ' : '' }}{{ __('billing, stock, credit and accounts in one place, on every counter.') }}</p>
                            <ul>
                                <li><span class="si-dot">1</span><span>{{ __('Fast billing') }}<small>{{ __('Barcode, held bills, receipts in a second') }}</small></span></li>
                                <li><span class="si-dot">2</span><span>{{ __('Stock & credit') }}<small>{{ __('Purchases, expiry, customers and suppliers') }}</small></span></li>
                                <li><span class="si-dot">3</span><span>{{ __('Works offline') }}<small>{{ __('Every PC syncs with the office when online') }}</small></span></li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script src="{{ asset('assets/js/jquery-3.7.1.min.js') }}"></script>
        <script src="{{ asset('assets/js/feather.min.js') }}"></script>
        <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
        <script src="{{ asset('assets/js/theme-script.js') }}"></script>
        <script src="{{ asset('assets/js/script.js') }}?v={{ @filemtime(public_path('assets/js/script.js')) }}"></script>

<script>
    (function () {
        var $ = function (id) {
            return document.getElementById(id);
        };

        var form = $('signin-form');
        var status = $('form-status');

        function setError(id, text) {
            var el = $(id);
            var hint = document.querySelector(
                '.field-hint[data-for="' + id + '"]'
            );

            if (el) {
                el.classList.toggle('is-invalid', !!text);
            }

            if (hint) {
                hint.textContent = text || '';
                hint.className = 'field-hint' + (text ? ' bad' : '');
            }
        }

        if (form) {
            form.addEventListener('submit', function (e) {
                var valid = true;
                var email = $('email').value.trim();
                var password = $('password').value;

                // Validate email format.
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    setError('email', __('Enter a valid email address.'));
                    valid = false;
                } else {
                    setError('email', '');
                }

                // Validate password.
                if (!password) {
                    setError('password', __('Enter your password.'));
                    valid = false;
                } else {
                    setError('password', '');
                }

                // Stop submission only when validation fails.
                if (!valid) {
                    e.preventDefault();

                    if (status) {
                        status.textContent = '';
                    }
                }
            });
        }
    })();
</script>
    </body>
</html>