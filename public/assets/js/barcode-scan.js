/*
 * Barcode scanners (USB, wireless, Bluetooth) type the code like a very fast keyboard and press Enter.
 * This tells such a burst apart from a person typing, wherever the cursor is, takes the typed code back out of
 * the field it landed in and hands it to the page:
 *
 *   BarcodeScan.on(function (code, info) { ... });     info.before = what the field held before the scan
 *
 * Nothing happens on pages that do not call on() and have no <input data-scan-search>.
 */
(function () {
	'use strict';

	var MAX_GAP = 80;      // ms between two keys of one scan
	var MAX_AVERAGE = 50;  // a person cannot keep this up for 4 keys or more
	var MIN_LENGTH = 4;
	var handler = null, options = {}, buffer = null, lateTimer = null;

	function digit(ch) {   // an Arabic or Urdu keyboard layout sends its own digits
		var c = ch.charCodeAt(0);
		if (c >= 0x0660 && c <= 0x0669) return String(c - 0x0660);
		if (c >= 0x06F0 && c <= 0x06F9) return String(c - 0x06F0);
		return ch;
	}

	function isField(el) {
		return !!el && (el.tagName === 'TEXTAREA' || el.tagName === 'SELECT'
			|| (el.tagName === 'INPUT' && !/^(checkbox|radio|button|submit|file|hidden|range|color)$/.test(el.type)));
	}

	function isScan(b, now) {
		return !!b && b.text.length >= MIN_LENGTH && now - b.last <= MAX_GAP * 2
			&& (b.last - b.first) / (b.text.length - 1) <= MAX_AVERAGE;
	}

	function restore(b) {
		if (!isField(b.el) || b.el.value === b.before) return;
		b.el.value = b.before;
		b.el.dispatchEvent(new Event(b.el.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
	}

	function finish() {
		var b = buffer;
		buffer = null;
		clearTimeout(lateTimer);
		restore(b);

		if (document.querySelector('.modal.show, .pos-dialog')) {
			beep(false);
			say('Not scanned: close the open window first.', false);
			return;
		}
		handler(b.text.trim(), { field: b.el, before: isField(b.el) ? b.before : '' });
	}

	window.addEventListener('keydown', function (e) {
		if (!handler || e.repeat || e.isComposing) return;

		if (e.key === 'Enter' || e.key === 'Tab') {
			if (isScan(buffer, e.timeStamp)) {
				e.preventDefault();
				e.stopImmediatePropagation();
				finish();
			}
			buffer = null;
			return;
		}

		if (!e.key || e.key.length !== 1 || e.ctrlKey || e.altKey || e.metaKey) return;

		clearTimeout(lateTimer);
		if (!buffer || e.timeStamp - buffer.last > MAX_GAP) {
			var el = document.activeElement;
			buffer = { text: '', first: e.timeStamp, last: e.timeStamp, el: el, before: isField(el) ? el.value : '' };
		}
		buffer.text += digit(e.key);
		buffer.last = e.timeStamp;

		// A scanner set up without Enter: a complete number that came in at once is a scan too
		if (/^\d{8,14}$/.test(buffer.text) && (buffer.last - buffer.first) / (buffer.text.length - 1) <= 25) {
			lateTimer = setTimeout(function () { if (buffer) finish(); }, 180);
		}
	}, true);

	// ---- sound ----
	var audio = null;
	function soundOn() { try { return localStorage.getItem('scanSound') !== 'off'; } catch (e) { return true; } }
	function setSound(on) { try { localStorage.setItem('scanSound', on ? 'on' : 'off'); } catch (e) { } }

	/** One short high beep: added. Two low ones: not added. */
	function beep(ok) {
		if (!soundOn()) return;
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();
			if (audio.state === 'suspended') audio.resume();
			(ok ? [[1500, 0, 0.09]] : [[300, 0, 0.14], [300, 0.2, 0.18]]).forEach(function (n) {
				var osc = audio.createOscillator(), gain = audio.createGain(), at = audio.currentTime + n[1];
				osc.type = ok ? 'sine' : 'square';
				osc.frequency.value = n[0];
				gain.gain.setValueAtTime(ok ? 0.25 : 0.1, at);
				gain.gain.exponentialRampToValueAtTime(0.001, at + n[2]);
				osc.connect(gain).connect(audio.destination);
				osc.start(at);
				osc.stop(at + n[2]);
			});
		} catch (e) { }
	}

	// ---- a short message at the bottom, gone after 3 seconds ----
	var box = null, hide = null;
	function say(text, ok) {
		if (!box) {
			box = document.createElement('div');
			box.id = 'scan-message';
			box.setAttribute('role', 'status');
			box.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:100000;max-width:90vw;padding:12px 20px;'
				+ 'border-radius:12px;border:1px solid #3a4866;border-left-width:5px;background:#0e1628;font-size:15px;font-weight:600;color:#fff;'
				+ 'box-shadow:0 10px 28px rgba(14,22,40,.28);pointer-events:none';
			document.body.appendChild(box);
		}
		box.textContent = text;
		box.style.borderLeftColor = ok ? '#2fae7d' : '#e0564a';
		box.style.display = 'block';
		clearTimeout(hide);
		hide = setTimeout(function () { box.style.display = 'none'; }, 3000);
	}

	// ---- codes ----
	/** The same product may read as 12 digits (UPC) on one scanner and as 13 with a 0 in front on another. */
	function plain(code) {
		code = String(code == null ? '' : code).trim().toLowerCase();
		return /^0\d{12}$/.test(code) ? code.slice(1) : code;
	}
	function find(list, code) {
		var c = plain(code);
		return !c ? null : list.find(function (p) { return plain(p.barcode) === c; }) || list.find(function (p) { return plain(p.sku) === c; }) || null;
	}

	/** For a page that already has its products: each scan calls add(product). */
	function pick(list, add) {
		on(function (code) {
			var p = find(list, code);
			beep(!!p);
			say(p ? p.name : 'No product has the barcode ' + code + '.', !!p);
			if (p) add(p);
		});
	}

	function on(fn) { handler = fn; }

	window.BarcodeScan = { on: on, pick: pick, find: find, plain: plain, beep: beep, say: say, soundOn: soundOn, setSound: setSound };

	// <input data-scan-search>: a scan anywhere on the page searches for that code
	document.addEventListener('DOMContentLoaded', function () {
		var input = document.querySelector('[data-scan-search]');
		if (input && !handler) on(function (code) { beep(true); input.value = code; input.form.submit(); });
	});
})();
