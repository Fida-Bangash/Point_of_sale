/*
 * The Back button (partials/back.blade.php): one page back, on every page.
 *
 * The desktop app has no browser buttons. history.back() alone is not enough: it walks through every filter and
 * page number of a list, and back into a form that was just saved. So the opened pages are remembered here, one
 * entry per address without its filters, in this window only (sessionStorage) and per user.
 */
(function () {
	var script = document.currentScript, KEY = 'backStack', USER = script.dataset.user || '';
	// A form that was sent is finished: Back skips it
	var FORM = /(^|[\/-])(create|edit|add|new|return|exchange)([\/-]|$)/;

	function read() {
		try {
			var s = JSON.parse(sessionStorage.getItem(KEY));
			return s && s.user === USER && Array.isArray(s.pages) ? s.pages : [];
		} catch (e) { return []; }
	}
	function write(pages) {
		try { sessionStorage.setItem(KEY, JSON.stringify({ user: USER, pages: pages.slice(-30) })); } catch (e) {}
	}
	function path(url) { return new URL(url, location.origin).pathname; }

	// This page's address; going back to a receipt must not print it again
	function here() {
		var u = new URL(location.href);
		u.searchParams.delete('print');
		u.searchParams.delete('autoprint');
		return u.pathname + u.search;
	}

	function record() {
		var pages = read(), url = here(), last = pages[pages.length - 1];
		if (last && last.sent && path(last.url) !== path(url)) {
			pages.pop();
			// An edit that made a new record (a corrected purchase): the old one, open before the form, is done too
			var old = pages[pages.length - 1];
			if (old && path(last.url) === path(old.url) + '/edit' && path(url) !== path(old.url)
				&& path(url).replace(/[^\/]+$/, '') === path(old.url).replace(/[^\/]+$/, '')) pages.pop();
		}
		var at = pages.findIndex(function (p) { return path(p.url) === path(url); });
		if (at >= 0) pages = pages.slice(0, at);   // back on a page that was open before: what came after it is done
		pages.push({ url: url });
		write(pages);
		show(pages.length > 1);
	}

	function show(canGoBack) {
		document.querySelectorAll('[data-back]').forEach(function (b) {
			var close = !canGoBack && b.hasAttribute('data-back-close') && history.length <= 1;   // a print page in its own window
			b.hidden = !canGoBack && !close;
			b.dataset.mode = close ? 'close' : 'back';
			var label = b.querySelector('[data-back-label]');
			if (label) label.textContent = (window.__ || String)(close ? 'Close' : 'Back');
		});
	}

	function back() {
		var pages = read();
		pages.pop();
		var to = pages.pop();   // it adds itself again when it opens (if it opens somewhere else, it is gone)
		if (!to) return;
		write(pages);
		location.href = to.url;
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('[data-back]');
		if (!b) return;
		e.preventDefault();
		if (b.dataset.mode === 'close') window.close(); else back();
	});

	window.addEventListener('submit', function (e) {
		if (e.defaultPrevented || e.target.method !== 'post' || !FORM.test(location.pathname)) return;
		var pages = read();
		if (pages.length) { pages[pages.length - 1].sent = true; write(pages); }
	});

	window.addEventListener('pageshow', function (e) { if (e.persisted) record(); });
	record();
})();
