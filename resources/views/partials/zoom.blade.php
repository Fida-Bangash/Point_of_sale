<style>
/* The page can be zoomed (script below). Sizes written with "vh" are NOT zoomed with the page,
   so they come out too small (for example the loading screen covered only part of the window).
   Dividing by the zoom gives the real size. */
div#global-loader,
.searchpart,
.sidebar-settings,
.sidebar-content,
.login-wrapper,
.login-wrapper .login-content,
.login-wrapper .login-img img,
.login-wrapper.login-new,
.login-body {
    height: calc(100vh / var(--ui-zoom, 1));
}

.login-body,
body.pin-screen {
    min-height: calc(100vh / var(--ui-zoom, 1));
}

/* The dark layer behind a popup (Bootstrap modal) is 100vw x 100vh: same problem, it covered only part
   of the window. */
.modal-backdrop {
    width: calc(100vw / var(--ui-zoom, 1));
    height: calc(100vh / var(--ui-zoom, 1));
}

/* Sidebar: the theme and the script below give its scroll box a height in pixels from the window size.
   That depends on when the script runs (the desktop app shows and resizes its window late), and it
   used 60px for a 66px header. The sidebar itself is already pinned from below the header to the bottom
   of the window, so the scroll box simply fills it: no pixels, no timing, and the last links stay
   reachable. */
.sidebar .slimScrollDiv,
.sidebar .sidebar-inner.slimscroll {
    height: 100% !important;
}
.sidebar .slimScrollDiv {
    flex: 1 1 auto;
    min-height: 0;
}

/* The zoom is for the screen only: receipts, labels and reports always print at their real size. */
@media print {
    html { zoom: 1 !important; }
}
</style>
<script>
(function () {
    var MIN = 0.5, MAX = 2.0, STEP = 0.1, COOKIE = 'ui_zoom';

    // Inside a frame (the receipt preview) the outer page is already zoomed: only pass the keys on to it.
    var outer = null;
    try { outer = window.top !== window ? (window.top.uiZoom || null) : null; } catch (e) { /* other site */ }

    var zoom = outer ? 1 : read();
    if (!outer) apply();
    window.uiZoom = { step: step, reset: reset, percent: function () { return Math.round(zoom * 100); } };

    function step(direction) { outer ? outer.step(direction) : set(zoom + direction * STEP); }
    function reset() { outer ? outer.reset() : set(1); }

    // Cookie se yaad rakhte hain
    function read() {
        var m = document.cookie.match(/(?:^|;\s*)ui_zoom=([^;]+)/);
        var v = m ? parseFloat(m[1]) : 1;
        return isFinite(v) ? Math.min(MAX, Math.max(MIN, v)) : 1;
    }

    function apply() {
        document.documentElement.style.zoom = zoom;
        document.documentElement.style.setProperty('--ui-zoom', zoom);
        fixLayout();
    }

    // The theme (script.js) sets the sidebar scroll height from the window height in screen pixels
    // minus the 60px header. With the page zoomed that must be divided by the zoom, otherwise the
    // sidebar stops at 70% of the window and the last links are cut off.
    function fixLayout() {
        var height = Math.max(0, Math.round(window.innerHeight / zoom - 60)) + 'px';
        var boxes = document.querySelectorAll('.slimscroll, .sidebar .slimScrollDiv');
        for (var i = 0; i < boxes.length; i++) {
            boxes[i].style.height = height;
        }
    }

    // Run after the theme has set its own heights (it does that on page ready and on resize)
    if (!outer) {
        window.addEventListener('load', fixLayout);
        window.addEventListener('resize', function () { setTimeout(fixLayout, 0); });
    }

    function save() {
        document.cookie = COOKIE + '=' + zoom + '; path=/; max-age=31536000; SameSite=Lax';
    }

    var badgeEl, badgeTimer;
    function badge() {
        if (!document.body) return;
        if (!badgeEl) {
            badgeEl = document.createElement('div');
            badgeEl.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:99999;' +
                'background:rgba(0,0,0,.75);color:#fff;padding:6px 12px;border-radius:6px;' +
                'font:600 13px sans-serif;pointer-events:none;transition:opacity .2s;';
            document.body.appendChild(badgeEl);
        }
        badgeEl.textContent = Math.round(zoom * 100) + '%';
        badgeEl.style.opacity = '1';
        clearTimeout(badgeTimer);
        badgeTimer = setTimeout(function () { badgeEl.style.opacity = '0'; }, 1200);
    }

    function set(v) {
        zoom = Math.round(Math.min(MAX, Math.max(MIN, v)) * 100) / 100;
        apply();
        save();
        badge();
        document.dispatchEvent(new Event('ui-zoom'));   // the - 100% + buttons in the Theme menu
    }

    document.addEventListener('keydown', function (e) {
        if (!(e.ctrlKey || e.metaKey) || e.altKey) return;

        // e.code is the physical key: it also works when the keyboard is set to Urdu or another language.
        var k = e.key, c = e.code;
        if (k === '+' || k === '=' || c === 'Equal' || c === 'NumpadAdd') {
            e.preventDefault();
            step(1);
        } else if (k === '-' || k === '_' || c === 'Minus' || c === 'NumpadSubtract') {
            e.preventDefault();
            step(-1);
        } else if (k === '0' || c === 'Digit0' || c === 'Numpad0') {
            e.preventDefault();
            reset();
        }
    }, true);

    window.addEventListener('wheel', function (e) {
        if (!(e.ctrlKey || e.metaKey)) return;
        e.preventDefault();
        step(e.deltaY < 0 ? 1 : -1);
    }, { passive: false, capture: true });
})();
</script>