/*
 * The app's own popups, in place of the browser's plain ones (styles: "popups" in pos-pro.css).
 *
 * Why not confirm() / alert() / prompt(): in the desktop app they leave the window without keyboard focus, so
 * afterwards text boxes cannot be typed into until the window is clicked away and back (and prompt() does not
 * exist there at all). These are part of the page, so focus stays where it was.
 *
 *   <form data-confirm="Delete this?">...</form>              asks before the form is sent
 *   <button type="submit" data-confirm="Reset?">...</button>  asks before that button sends its form
 *   if (!(await posConfirm('Clear the cart?'))) return;       options: danger (default true), ok, title
 *   await posAlert('Add at least one product.');              options: title, copy (text to copy by hand)
 *
 * Messages are always shown as plain text (never as HTML), so names typed by users are safe in them.
 * The browser's "Please fill out this field" bubble is replaced too, for every form.
 */
(function () {
	'use strict';

	var ICONS = {
		trash: '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/>',
		warn: '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/>',
		ask: '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>',
		info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'
	};

	function svg(name) {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
			+ ICONS[name] + '</svg>';
	}

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) e.className = cls;
		if (text != null) e.textContent = text;
		return e;
	}

	// The buttons say what they do: "Delete" and "Cancel", not "Yes" and "Cancel"
	var VERB = /^(Delete|Remove|Void|Reverse|Reset|Clear|Close|Cancel)\b/;
	// The same words in the translated questions: an Italian one starts with the verb, the others end with it
	var VERBS = {
		it: [[/^Eliminare /, 'Delete'], [/^Rimuovere /, 'Remove'], [/^Annullare /, 'Cancel'], [/^Stornare /, 'Reverse'], [/^Ripristinare /, 'Reset'], [/^Svuotare /, 'Clear'], [/^Chiudere /, 'Close']],
		de: [[/ löschen\?/, 'Delete'], [/ entfernen\?/, 'Remove'], [/ stornieren\?/, 'Cancel'], [/ zurückbuchen\?/, 'Reverse'], [/ zurücksetzen\?/, 'Reset'], [/ leeren\?/, 'Clear'], [/ schließen\?/, 'Close']],
		'ur-Latn': [[/ delete karein\?/, 'Delete'], [/ hata dein\?/, 'Remove'], [/ cancel karein\?/, 'Cancel'], [/ reverse karein\?/, 'Reverse'], [/ reset karein\?/, 'Reset'], [/ khali karein\?/, 'Clear'], [/ band karein\?/, 'Close']]
	};

	function verbOf(message) {
		var list = VERBS[document.documentElement.lang] || [];
		for (var i = 0; i < list.length; i++) if (list[i][0].test(message)) return list[i][1];
		return (message.match(VERB) || [])[1];
	}

	// This file also serves pages without the translations
	function t(text) { return window.__ ? window.__(text) : text; }

	/** "Delete this? Old bills stay." -> the question as the heading, the rest under it. */
	function split(message, title) {
		if (title) return [title, message];
		var parts = message.split('\n\n');
		if (parts.length > 1) return [parts.pop(), parts.join('\n\n')];
		var q = message.indexOf('? ');
		return q > 0 ? [message.slice(0, q + 1), message.slice(q + 2)] : [message, ''];
	}

	var open = null, count = 0; // only one dialog at a time

	function show(message, options) {
		if (open) { open.close(false); }
		message = String(message == null ? '' : message);

		return new Promise(function (resolve) {
			var before = document.activeElement;
			var text = split(message, options.title), verb = verbOf(message);
			var id = 'pos-dialog-title-' + (++count);

			var overlay = el('div', 'pos-dialog-overlay');
			overlay.setAttribute('role', options.ask ? 'alertdialog' : 'dialog');
			overlay.setAttribute('aria-modal', 'true');
			overlay.setAttribute('aria-labelledby', id);

			var box = el('div', 'pos-dialog');
			var icon = el('div', 'pos-dialog-icon' + (options.danger ? ' is-danger' : ''));
			icon.innerHTML = svg(!options.ask ? 'info' : !options.danger ? 'ask' : /^(Delete|Remove|Clear)$/.test(verb) ? 'trash' : 'warn');

			var body = el('div', 'pos-dialog-body');
			var title = el('div', 'pos-dialog-title', text[0]);
			title.id = id;
			body.appendChild(title);
			if (text[1]) body.appendChild(el('div', 'pos-dialog-message', text[1]));

			if (options.copy) {
				var area = el('textarea', 'pos-dialog-copy form-control');
				area.readOnly = true;
				area.rows = 6;
				area.value = options.copy;
				body.appendChild(area);
			}

			var actions = el('div', 'pos-dialog-actions'), cancel = null;
			if (options.ask) {
				cancel = el('button', 'pos-dialog-cancel', verb === 'Cancel' ? t('No, keep it') : t('Cancel'));
				cancel.type = 'button';
				actions.appendChild(cancel);
			}
			var ok = el('button', 'pos-dialog-ok' + (options.danger ? ' is-danger' : ''),
				options.ok || (!options.ask ? t('OK') : verb === 'Cancel' ? t('Yes, cancel it') : t(verb || 'Yes')));
			ok.type = 'button';
			actions.appendChild(ok);

			var top = el('div', 'pos-dialog-top');
			top.append(icon, body);
			box.append(top, actions);
			overlay.appendChild(box);
			document.body.appendChild(overlay);

			function close(result) {
				document.removeEventListener('keydown', onKey, true);
				overlay.remove();
				open = null;
				// Give focus back to where the user was, so typing carries on normally
				if (before && typeof before.focus === 'function' && document.contains(before)) {
					try { before.focus({ preventScroll: true }); } catch (e) { }
				}
				resolve(result);
			}

			function onKey(e) {
				if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(false); }
				else if (e.key === 'Enter' && document.activeElement !== cancel) { e.preventDefault(); e.stopPropagation(); close(true); }
				else if (e.key === 'Tab') {
					// Keep Tab inside the dialog
					var items = cancel ? [cancel, ok] : [ok];
					var i = items.indexOf(document.activeElement);
					e.preventDefault();
					items[(i + (e.shiftKey ? -1 : 1) + items.length) % items.length].focus();
				}
			}

			ok.addEventListener('click', function () { close(true); });
			if (cancel) { cancel.addEventListener('click', function () { close(false); }); }
			overlay.addEventListener('mousedown', function (e) { if (e.target === overlay) { close(false); } });
			document.addEventListener('keydown', onKey, true);

			open = { close: close };
			// A Bootstrap window under the dialog would pull the focus back to itself
			overlay.addEventListener('focusin', function (e) { e.stopPropagation(); });
			ok.focus();
			if (options.copy) { area.focus(); area.select(); }
		});
	}

	window.posConfirm = function (message, options) {
		options = options || {};
		return show(message, { ask: true, danger: options.danger !== false, ok: options.ok, title: options.title });
	};

	window.posAlert = function (message, options) {
		options = options || {};
		return show(message, { title: options.title, copy: options.copy });
	};

	// <form data-confirm="..."> : ask first, then send the form as the user meant to
	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!(form instanceof HTMLFormElement)) { return; }

		var submitter = e.submitter || null;
		var from = submitter && submitter.dataset.confirm ? submitter : form;
		var message = from.dataset.confirm;
		if (!message || form.dataset.confirmed === '1') { return; }

		e.preventDefault();
		e.stopImmediatePropagation();

		window.posConfirm(message, { danger: from.dataset.confirmDanger !== 'no' }).then(function (yes) {
			if (!yes) { return; }
			form.dataset.confirmed = '1';
			if (typeof form.requestSubmit === 'function') {
				form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
			} else {
				form.submit();
			}
			delete form.dataset.confirmed;
		});
	}, true);

	// ---- "Please fill in this field": one bubble under the first field that needs something ----
	var hint = null, hintField = null, hintTimer = null, shownAt = 0, batch = false;

	function hideHint() {
		clearTimeout(hintTimer);
		if (hint) { hint.remove(); hint = null; }
		if (hintField) { hintField.style.removeProperty('outline'); hintField.style.removeProperty('outline-offset'); hintField = null; }
	}

	function wording(field) {
		if (!field.validity.valueMissing) return window.I18N ? invalid(field) : field.validationMessage;
		if (field.type === 'checkbox') return t('Please tick this box.');
		if (field.type === 'file') return t('Please choose a file.');
		return field.tagName === 'SELECT' || field.type === 'radio' ? t('Please choose one.') : t('Please fill in this field.');
	}

	/** The browser's own sentence is in the language of Windows, so the common ones are written here. */
	function invalid(field) {
		var v = field.validity;
		if (v.rangeUnderflow) return t('The smallest value allowed is :value.').replace(':value', field.min);
		if (v.rangeOverflow) return t('The largest value allowed is :value.').replace(':value', field.max);
		if (v.stepMismatch) return t('Too many decimals.');
		if (v.badInput) return t('Please enter a number.');
		if (v.typeMismatch && field.type === 'email') return t('Enter a valid email address.');
		return field.title || t('Please check this field.');
	}

	function showHint(field) {
		hideHint();
		var next = field.nextElementSibling;
		// Select2 hides the real list and draws its own box after it
		var at = field.classList.contains('select2-hidden-accessible') && next && next.classList.contains('select2') ? next : field;
		var text = wording(field), r = at.getBoundingClientRect();

		if (!r.width && !r.height) { window.posAlert(text); return; }   // inside something that is closed

		if (r.top < 90 || r.bottom > window.innerHeight - 70) {
			at.scrollIntoView({ block: 'center' });
			r = at.getBoundingClientRect();
		}
		(at === field ? field : at.querySelector('.select2-selection') || at).focus({ preventScroll: true });

		// Colours written here: the same bubble also serves pages outside the main layout. Dark on both themes.
		hint = el('div', 'pos-hint');
		hint.setAttribute('role', 'alert');
		hint.style.cssText = 'position:fixed;z-index:200001;display:flex;align-items:center;gap:8px;max-width:320px;padding:9px 14px;'
			+ 'border-radius:10px;border:1px solid #3a4866;background:#0e1628;color:#fff;font:600 13px/1.4 "Inter","Segoe UI",sans-serif;'
			+ 'box-shadow:0 10px 28px rgba(14,22,40,.28);pointer-events:none';
		var icon = el('span');
		icon.style.cssText = 'flex:none;width:17px;height:17px;color:#d2a75a';
		icon.innerHTML = svg('info');
		icon.firstChild.style.cssText = 'display:block;width:17px;height:17px';
		hint.append(icon, el('span', null, text));
		document.body.appendChild(hint);

		// Page size (html { zoom }): what is measured is already zoomed, what is set gets zoomed
		var z = parseFloat(getComputedStyle(document.documentElement).zoom) || 1;
		var h = hint.getBoundingClientRect(), below = r.bottom + 8 + h.height < window.innerHeight;
		hint.style.left = Math.max(8, Math.min(r.left, window.innerWidth - h.width - 8)) / z + 'px';
		hint.style.top = (below ? r.bottom + 8 : r.top - h.height - 8) / z + 'px';

		hintField = at;
		at.style.setProperty('outline', '2px solid #c98a1b', 'important');
		at.style.setProperty('outline-offset', '1px');
		shownAt = Date.now();
		hintTimer = setTimeout(hideHint, 3000);
	}

	document.addEventListener('invalid', function (e) {
		e.preventDefault();   // no browser bubble
		if (batch) return;    // the browser reports every wrong field at once: only the first matters
		batch = true;
		setTimeout(function () { batch = false; }, 0);
		showHint(e.target);
	}, true);

	['input', 'change', 'mousedown'].forEach(function (t) { document.addEventListener(t, function () { if (hint) hideHint(); }, true); });
	['scroll', 'resize'].forEach(function (t) {
		window.addEventListener(t, function () { if (hint && Date.now() - shownAt > 300) hideHint(); }, true);
	});
})();
