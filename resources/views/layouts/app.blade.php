<!DOCTYPE html>
<html lang="{{ \App\Support\Language::html() }}" data-ui-mode="{{ \App\Support\DarkTheme::mode() }}" data-ui-accent="{{ \App\Support\DarkTheme::accent() }}">

<head>
    @include('partials.language')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="POS - Admin Panel">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $shop?->shop_name ? $shop->shop_name . ' · ' : '' }}{{ config('pos.brand') }}</title>

    @include('partials.head')
    @stack('styles')
    <script>window.uiSheets = [...document.head.querySelectorAll('link[rel="stylesheet"], style')];</script>
</head>

<body class="@yield('body_class')">
    <div id="global-loader">
        <div class="whirly-loader"> </div>
    </div>

    <div class="main-wrapper">
        @include('partials.header')
        {{-- Desktop (NativePHP) app gets the short sidebar; the website keeps the full one --}}
        @include(config('nativephp-internal.running') ? 'partials.sidebar-native' : 'partials.sidebar')

        @yield('content')

    </div>

    @include('partials.back-script')
    @include('partials.scripts')
    <script src="{{ asset('assets/js/popups.js') }}?v={{ @filemtime(public_path('assets/js/popups.js')) }}"></script>
    <script src="{{ asset('assets/js/barcode-scan.js') }}?v={{ @filemtime(public_path('assets/js/barcode-scan.js')) }}"></script>
    @stack('scripts')
    {{-- After each page's own select2.min.js (pushed above), before the theme starts Select2 --}}
    @include('partials.select2-zoom-fix')

    <script>jQuery.fx.off = true;</script>
    <script src="{{ asset('assets/js/script.js') }}?v={{ @filemtime(public_path('assets/js/script.js')) }}"></script>
    @include('partials.sidebar-toggle')
            <script>
    (function ($) {
        var KEY = 'sidebarScroll';

        
        var saved = null;
        try { saved = JSON.parse(sessionStorage.getItem(KEY)); } catch (e) {}

        function boxes() { return $('.sidebar .slimscroll'); }

        function save() {
            try {
                var v = boxes().map(function () { return $(this).scrollTop(); }).get();
                sessionStorage.setItem(KEY, JSON.stringify(v));
            } catch (e) {}
        }

        $(function () {
            boxes().each(function (i) {
                if (saved && saved[i] != null) {
                    $(this).slimScroll({ scrollTo: saved[i] + 'px' });
                } else {
                    var a = $(this).find('a.active').first();
                    if (a.length) {
                        var top = a.offset().top - $(this).offset().top + $(this).scrollTop() - 120;
                        $(this).slimScroll({ scrollTo: Math.max(top, 0) + 'px' });
                    }
                }
            });

            $.fx.off = false;
        });

        
        $(document).on('click', '.sidebar-menu a', function (e) {
            if (e.originalEvent) save();
        });
        $(window).on('pagehide beforeunload', save);
    })(jQuery);
    </script>
    @stack('scripts_after')

    <script>
    (function () {
        var meta = document.querySelector('meta[name=csrf-token]');
        if (!meta) return;
        var busy = false;

        // One sync a minute for all pages together (not one per opened page). The desktop app does it in the
        // background (App\Services\BackgroundSync). Elsewhere a page opened during a sync has to wait for it, so
        // there it runs only while nobody is clicking or typing, or after 5 minutes without a sync.
        var BACKGROUND = @json(\App\Services\BackgroundSync::available());
        var EVERY = 60 * 1000, IDLE = 5 * 1000, LATEST = 5 * 60 * 1000, KEY = 'lastSyncAt';
        var lastInput = Date.now();
        ['mousemove', 'keydown', 'mousedown', 'touchstart', 'wheel'].forEach(function (e) {
            document.addEventListener(e, function () { lastInput = Date.now(); }, { passive: true, capture: true });
        });

        function syncWhenQuiet() {
            var last = 0;
            try { last = parseInt(localStorage.getItem(KEY), 10) || 0; } catch (e) {}
            var age = Math.abs(Date.now() - last);
            if (age < EVERY) return;
            if (!BACKGROUND && Date.now() - lastInput < IDLE && age < LATEST) return;
            sync();
        }

        // Starts a sync and gives its result, also when it runs in the background. After maxWait ms: { status: 'started' }
        window.runSync = async function (url, maxWait) {
            var until = Date.now() + (maxWait || 10 * 60 * 1000);
            var r = await fetch(url || '{{ route('sync.run') }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': meta.content, 'Accept': 'application/json' }
            });
            var j = await r.json();
            while (j.status === 'started' && Date.now() < until) {
                await new Promise(function (done) { setTimeout(done, 2000); });
                var s = await fetch('{{ route('sync.status') }}?run=' + encodeURIComponent(j.run), { headers: { 'Accept': 'application/json' } });
                if (!s.ok) break;
                var result = (await s.json()).result;
                if (result) return result;
            }
            return j;
        };

        window.syncNow = sync;   // the Messages page: a message leaves straight away
        async function sync() {
            if (busy || !navigator.onLine) return;
            busy = true;
            try { localStorage.setItem(KEY, Date.now()); } catch (e) {}
            try {
                // Keep going while there is still data to send (max 20 rounds)
                for (var i = 0; i < 20; i++) {
                    var j = await window.runSync();
                    if (BACKGROUND || j.status !== 'ok' || !j.sent) break;
                }
            } catch (e) {}
            busy = false;
            checkProblems();
            window.refreshHeaderAlerts && window.refreshHeaderAlerts();
        }

        // Warning bar: shows every user (cashier too) when something from the shop could not be saved here.
        var bar = null;
        function showBar(p) {
            if (!bar) {
                bar = document.createElement('div');
                bar.id = 'sync-warning';
                bar.style.cssText = 'position:fixed;left:16px;bottom:16px;z-index:99999;max-width:440px;padding:12px 16px;' +
                    'border-radius:12px;background:#fff7e6;color:#92400e;border:1px solid #fde2a8;' +
                    'box-shadow:0 8px 24px rgba(0,0,0,.15);font-size:13px;line-height:1.4';
                document.body.appendChild(bar);
            }
            bar.innerHTML = '';
            var t = document.createElement('div');
            t.style.fontWeight = '700';
            t.textContent = p.download > 0 && p.upload > 0
                ? __('Some data could not sync (:download to download, :upload to upload).', { download: p.download, upload: p.upload })
                : (p.download > 0
                    ? __(':count item(s) from the shop could not be saved on this computer (new product / category).', { count: p.download })
                    : __(':count item(s) could not be uploaded to the server.', { count: p.upload }));
            bar.appendChild(t);
            if (p.errors && p.errors.length) {
                var d = document.createElement('div');
                d.style.cssText = 'margin-top:4px;font-size:11px;opacity:.85;word-break:break-word';
                d.textContent = p.errors[0].substring(0, 160);
                bar.appendChild(d);
            }
            var b = document.createElement('button');
            b.type = 'button';
            b.textContent = __('Retry now');
            b.style.cssText = 'margin-top:8px;border:0;border-radius:8px;padding:6px 14px;font-weight:700;color:#fff;background: #8a6420;cursor:pointer';
            b.onclick = async function () {
                b.disabled = true; b.textContent = __('Retrying...');
                try {
                    await window.runSync('{{ route('sync.retry') }}');
                } catch (e) {}
                checkProblems();
                if (bar && bar.parentNode) { b.disabled = false; b.textContent = __('Retry now'); }
            };
            bar.appendChild(b);
        }

        async function checkProblems() {
            try {
                var r = await fetch('{{ route('sync.status') }}', { headers: { 'Accept': 'application/json' } });
                if (!r.ok) return;
                var p = await r.json();
                if (p.count > 0) { showBar(p); }
                else if (bar) { bar.remove(); bar = null; }
            } catch (e) {}
        }

        // Sync when the connection comes back
        window.addEventListener('online', sync);
        // Sync about every minute: uploads this PC's work and downloads what the shop's other PCs did
        setInterval(syncWhenQuiet, 5 * 1000);
    })();
    </script>

    @include('partials.pin-lock')
</body>

</html>