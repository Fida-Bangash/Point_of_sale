{{--
    In-page replacement for the browser's confirm() and alert().

    Why: in the desktop app (Electron on Windows) a native confirm()/alert() box leaves the window without
    keyboard focus, so afterwards text boxes cannot be typed into until the window is clicked away and back.
    This dialog is part of the page, so focus stays where it was.

    Use:
      <form data-confirm="Delete this?">...</form>             asks before the form is sent
      <button type="submit" data-confirm="Reset?">...</button>  asks before that button sends its form
      if (!(await posConfirm('Clear the cart?'))) return;       from JavaScript
      await posAlert('Add at least one product.');

    The message is always shown as plain text (never as HTML), so names typed by users are safe in it.
--}}
<style>
    .pos-dialog-overlay {
        position: fixed; inset: 0; z-index: 200000;
        display: flex; align-items: center; justify-content: center;
        background: rgba(15, 23, 42, .45); padding: 16px;
    }
    .pos-dialog {
        background: #fff; border-radius: 12px; width: 100%; max-width: 420px;
        box-shadow: 0 20px 50px rgba(0, 0, 0, .25); padding: 22px 22px 18px;
        font-size: 15px; color: #1f2937;
    }
    .pos-dialog-message { white-space: pre-line; line-height: 1.5; margin-bottom: 18px; }
    .pos-dialog-actions { display: flex; justify-content: flex-end; gap: 8px; }
    .pos-dialog-actions button {
        border: 0; border-radius: 8px; padding: 8px 18px; font-weight: 600; cursor: pointer;
    }
    .pos-dialog-cancel { background: #eef0f3; color: #374151; }
    .pos-dialog-ok { background: #ff9f43; color: #fff; }
    .pos-dialog-ok.is-danger { background: #ea5455; }
    .pos-dialog-actions button:focus-visible { outline: 3px solid rgba(255, 159, 67, .45); outline-offset: 2px; }
</style>
<script>
(function () {
    var open = null; // only one dialog at a time

    function show(message, withCancel, okText, danger) {
        if (open) { open.close(false); }

        return new Promise(function (resolve) {
            var before = document.activeElement;
            var overlay = document.createElement('div');
            overlay.className = 'pos-dialog-overlay';
            overlay.setAttribute('role', 'dialog');
            overlay.setAttribute('aria-modal', 'true');

            var box = document.createElement('div');
            box.className = 'pos-dialog';

            var text = document.createElement('div');
            text.className = 'pos-dialog-message';
            text.textContent = String(message == null ? '' : message);   // plain text, never HTML
            box.appendChild(text);

            var actions = document.createElement('div');
            actions.className = 'pos-dialog-actions';

            var cancel = null;
            if (withCancel) {
                cancel = document.createElement('button');
                cancel.type = 'button';
                cancel.className = 'pos-dialog-cancel';
                cancel.textContent = 'Cancel';
                actions.appendChild(cancel);
            }

            var ok = document.createElement('button');
            ok.type = 'button';
            ok.className = 'pos-dialog-ok' + (danger ? ' is-danger' : '');
            ok.textContent = okText || 'OK';
            actions.appendChild(ok);

            box.appendChild(actions);
            overlay.appendChild(box);
            document.body.appendChild(overlay);

            function close(result) {
                document.removeEventListener('keydown', onKey, true);
                overlay.remove();
                open = null;
                // Give focus back to where the user was, so typing carries on normally
                if (before && typeof before.focus === 'function' && document.contains(before)) {
                    try { before.focus({ preventScroll: true }); } catch (e) {}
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
            ok.focus();
        });
    }

    window.posConfirm = function (message, options) {
        options = options || {};
        return show(message, true, options.ok || 'Yes', options.danger !== false);
    };

    window.posAlert = function (message) {
        return show(message, false, 'OK', false);
    };

    // <form data-confirm="..."> : ask first, then send the form as the user meant to
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement)) { return; }

        var submitter = e.submitter || null;
        var message = (submitter && submitter.dataset.confirm) || form.dataset.confirm;
        if (!message || form.dataset.confirmed === '1') { return; }

        e.preventDefault();
        e.stopImmediatePropagation();

        window.posConfirm(message).then(function (yes) {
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
})();
</script>
