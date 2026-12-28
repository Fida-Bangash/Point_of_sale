{{-- Messages about something that was just done (saved, refused, failed) go away by themselves after 3 seconds.
     The time starts when the message can be seen: one inside a closed popup or further down the page waits for the user.
     While the mouse is on a message it stays.
     data-stay            on an alert: it describes how things are now, so it never goes away.
     data-flash           on any other box: treat it as a message too.
     data-clear-message   on a fixed text line: only its text is removed. --}}
<script>
(function () {
    var SHOW_FOR = 3000, FADE = 250;
    var MESSAGES = ['.alert-success', '.alert-danger', '.form-notice', '.flash', '.sy-msg:not(.info)', '[data-flash]', '[data-clear-message]']
        .map(function (s) { return s + ':not([data-stay])'; }).join(',');
    var seen = new WeakSet(), states = new Map();

    function update(el) {
        var s = states.get(el);
        if (!s) return;
        clearTimeout(s.timer);
        if (!el.isConnected) { states.delete(el); io.unobserve(el); return; }
        if (s.visible && !s.hover && !document.hidden) s.timer = setTimeout(function () { dismiss(el); }, SHOW_FOR);
    }

    function dismiss(el) {
        states.delete(el);
        io.unobserve(el);
        if (el.hasAttribute('data-clear-message')) { el.textContent = ''; return; }
        el.style.transition = 'opacity ' + FADE + 'ms';
        el.style.opacity = '0';
        setTimeout(function () { el.remove(); }, FADE);
    }

    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
            var s = states.get(e.target);
            if (s) { s.visible = e.isIntersecting; update(e.target); }
        });
    }, { threshold: 0.5 });

    function watch(el) {
        if (seen.has(el) || !el.textContent.trim()) return;
        seen.add(el);
        states.set(el, { visible: false, hover: false, timer: 0 });
        el.addEventListener('mouseenter', function () { var s = states.get(el); if (s) { s.hover = true; update(el); } });
        el.addEventListener('mouseleave', function () { var s = states.get(el); if (s) { s.hover = false; update(el); } });
        io.observe(el);
    }

    document.addEventListener('visibilitychange', function () { states.forEach(function (s, el) { update(el); }); });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll(MESSAGES).forEach(watch);
        // Messages that a script adds later
        new MutationObserver(function (changes) {
            changes.forEach(function (c) {
                c.addedNodes.forEach(function (n) {
                    if (n.nodeType !== 1) return;
                    if (n.matches(MESSAGES)) watch(n);
                    n.querySelectorAll(MESSAGES).forEach(watch);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    });
})();
</script>
