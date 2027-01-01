{{--
    Every page opens with the sidebar open, only the POS page (body class in pages/pos) with it collapsed.
    On the open page the collapse arrow (#toggle_btn) decides alone; it is not remembered for the next page.
    The theme (assets/js/script.js) opened a collapsed sidebar again as soon as the mouse came over it
    ("expand-menu"), so a collapsed sidebar kept popping open. Here that hover-open is switched off:
    a collapsed sidebar stays collapsed (icons only, each with its name as a tooltip) until the arrow is pressed.
    Loaded once by layouts/app.blade.php, after assets/js/script.js.
--}}
<script>
(function () {
    var body = document.body;

    // Capture phase: runs before the theme's mouseover handler on document and stops it while collapsed.
    window.addEventListener('mouseover', function (e) {
        if (body.classList.contains('mini-sidebar')) {
            e.stopPropagation();
            body.classList.remove('expand-menu');
        }
    }, true);

    // The theme sets "mini-sidebar" on the click and once more 100 ms later: drop any hover-open state each time.
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('#toggle_btn')) {
            body.classList.remove('expand-menu');
            setTimeout(function () { body.classList.remove('expand-menu'); }, 150);
        }
    }, true);

    // Collapsed, only the icons show: give every link its name as a tooltip.
    document.querySelectorAll('.sidebar a').forEach(function (a) {
        var label = a.querySelector('span');
        if (label && !a.getAttribute('title')) {
            a.setAttribute('title', label.textContent.trim());
        }
    });

    var btn = document.getElementById('toggle_btn');
    function labelArrow() {
        if (btn) {
            var t = body.classList.contains('mini-sidebar') ? __('Open the menu') : __('Collapse the menu');
            btn.setAttribute('title', t);
            btn.setAttribute('aria-label', t);
        }
    }
    labelArrow();
    new MutationObserver(labelArrow).observe(body, { attributes: true, attributeFilter: ['class'] });
})();
</script>
