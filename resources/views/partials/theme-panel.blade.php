{{-- Theme button in the header: light / dark and the main colour. Remembered on this PC (cookies). --}}
@php use App\Support\DarkTheme; @endphp
<li class="nav-item nav-item-box dropdown theme-menu">
    <a href="#" role="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="{{ __('Theme') }}" aria-label="{{ __('Theme') }}"><i data-feather="droplet"></i></a>
    <div class="dropdown-menu dropdown-menu-end theme-panel" id="theme-panel">
        <h6>{{ __('Theme') }}</h6>
        <div class="theme-modes" role="group" aria-label="{{ __('Light or dark') }}">
            @foreach(['light' => ['sun', __('Light')], 'dark' => ['moon', __('Dark')]] as $key => [$icon, $label])
            <button type="button" data-mode="{{ $key }}" aria-pressed="{{ DarkTheme::mode() === $key ? 'true' : 'false' }}"><i data-feather="{{ $icon }}"></i>{{ $label }}</button>
            @endforeach
        </div>
        <h6>{{ __('Colour') }}</h6>
        <div class="theme-accents" role="group" aria-label="{{ __('Colour') }}">
            @foreach(array_map('__', DarkTheme::ACCENTS) as $key => $label)
            <button type="button" data-accent="{{ $key }}" aria-pressed="{{ DarkTheme::accent() === $key ? 'true' : 'false' }}"><span class="theme-dot is-{{ $key }}" aria-hidden="true"></span>{{ $label }}</button>
            @endforeach
        </div>
        <h6>{{ __('Page size') }}</h6>
        <div class="theme-zoom" role="group" aria-label="{{ __('Page size') }}">
            <button type="button" data-zoom="-1" title="{{ __('Smaller (Ctrl -)') }}" aria-label="{{ __('Smaller') }}"><i data-feather="minus"></i></button>
            <button type="button" data-zoom="0" title="{{ __('Back to 100% (Ctrl 0)') }}"><span id="theme-zoom-now" aria-live="polite">100%</span></button>
            <button type="button" data-zoom="1" title="{{ __('Bigger (Ctrl +)') }}" aria-label="{{ __('Bigger') }}"><i data-feather="plus"></i></button>
        </div>
        <button type="button" class="theme-reset" data-reset>{{ __('Back to the original look') }}</button>
    </div>
</li>
<script>
(function () {
    var panel = document.getElementById('theme-panel'), root = document.documentElement, latest = 0;

    function remember(name, value) { document.cookie = name + '=' + value + ';path=/;max-age=31536000;samesite=lax'; }

    function mark() {
        panel.querySelectorAll('[data-mode]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.mode === root.dataset.uiMode); });
        panel.querySelectorAll('[data-accent]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.accent === root.dataset.uiAccent); });
    }

    function setAccent(accent) { remember('{{ DarkTheme::ACCENT_COOKIE }}', accent); root.dataset.uiAccent = accent; mark(); }

    // The page's own stylesheets are exchanged in place, so a bill or a half-filled form is not lost.
    async function setMode(mode) {
        if (mode === root.dataset.uiMode) return;
        remember('{{ DarkTheme::COOKIE }}', mode);
        if (document.querySelector('.apexcharts-canvas')) { location.reload(); return; }   // a chart is drawn once

        var turn = ++latest, page;
        try {
            var res = await fetch(location.href, { headers: { Accept: 'text/html' }, cache: 'no-store' });
            page = new DOMParser().parseFromString(await res.text(), 'text/html');
        } catch (e) { return; }
        if (turn !== latest || page.documentElement.dataset.uiMode !== mode) return;

        var fresh = [...page.head.querySelectorAll('link[rel="stylesheet"], style')].map(function (n) { return document.importNode(n, true); });
        var old = window.uiSheets;
        window.uiSheets = fresh;
        await Promise.all(fresh.map(function (n) {
            return new Promise(function (done) {
                if (n.tagName === 'LINK') { n.onload = n.onerror = done; } else { done(); }
                document.head.insertBefore(n, old[0]);
            });
        }));
        root.dataset.uiMode = mode;
        old.forEach(function (n) { n.remove(); });
        mark();
    }

    function showZoom() { document.getElementById('theme-zoom-now').textContent = window.uiZoom.percent() + '%'; }
    document.addEventListener('ui-zoom', function () {
        showZoom();
        window.dispatchEvent(new Event('resize'));   // the open menu moves along with its button
    });
    showZoom();

    panel.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.zoom) { +b.dataset.zoom ? window.uiZoom.step(+b.dataset.zoom) : window.uiZoom.reset(); }
        else if (b.dataset.mode) setMode(b.dataset.mode);
        else if (b.dataset.accent) setAccent(b.dataset.accent);
        else { setAccent('gold'); setMode('light'); }
    });
})();
</script>
