/*
 * Signs the page out when the server session runs out, instead of leaving a stale page
 * that fails on the next save.
 *
 * The server session lasts `lifetime` seconds after the last request. Every request this
 * page makes (page load, fetch, jQuery/XHR) restarts the countdown, and the last-request
 * time is shared through localStorage so activity in another tab keeps this one alive too.
 * Two minutes before the end a bar offers "Stay signed in"; at the end the page reloads,
 * and the server's own guest redirect sends it to the right login (POS login for the
 * counters). A 401/419 on any request does the same straight away.
 *
 * Config: window.SESSION_TIMEOUT = { lifetime: seconds, keepAliveUrl: url }
 */
(function () {
    'use strict';
    var cfg = window.SESSION_TIMEOUT;
    if (!cfg || !cfg.lifetime) { return; }

    var KEY = 'ssvkSessionLastHit';
    var WARN_AT = Math.min(120, Math.floor(cfg.lifetime / 4)); // seconds left when the warning shows
    var leaving = false;
    var bar = null;

    function now() { return Date.now(); }
    function lastHit() {
        var v = 0;
        try { v = parseInt(localStorage.getItem(KEY), 10) || 0; } catch (e) {}
        return Math.max(v, window.__ssvkLastHit || 0);
    }
    function touch() {
        window.__ssvkLastHit = now();
        try { localStorage.setItem(KEY, String(window.__ssvkLastHit)); } catch (e) {}
        hideBar();
    }
    function signOut() {
        if (leaving) { return; }
        leaving = true;
        // A reload (not a hard-coded URL) lets the server pick the right login page.
        window.location.reload();
    }
    function expiredStatus(status) { return status === 401 || status === 419; }

    // ---- every request restarts the countdown ----
    var nativeFetch = window.fetch;
    if (nativeFetch) {
        window.fetch = function () {
            return nativeFetch.apply(this, arguments).then(function (res) {
                if (expiredStatus(res.status)) { signOut(); } else { touch(); }
                return res;
            });
        };
    }
    var open = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function () {
        this.addEventListener('loadend', function () {
            if (expiredStatus(this.status)) { signOut(); } else if (this.status) { touch(); }
        });
        return open.apply(this, arguments);
    };

    // ---- the warning bar ----
    function showBar(secondsLeft) {
        if (!bar) {
            bar = document.createElement('div');
            bar.setAttribute('role', 'alertdialog');
            bar.setAttribute('aria-live', 'assertive');
            bar.style.cssText = 'position:fixed;left:50%;bottom:20px;transform:translateX(-50%);z-index:2147483000;display:flex;align-items:center;gap:14px;flex-wrap:wrap;justify-content:center;max-width:calc(100% - 24px);padding:12px 16px;border-radius:12px;background:#0f172a;color:#fff;box-shadow:0 14px 40px rgba(15,23,42,.35);font:600 14px/1.4 Inter,system-ui,sans-serif';
            bar.innerHTML = '<span data-text></span>' +
                '<button type="button" data-stay style="min-height:40px;padding:0 16px;border:0;border-radius:9px;background:#2563eb;color:#fff;font:inherit;font-weight:700;cursor:pointer">Stay signed in</button>';
            bar.querySelector('[data-stay]').addEventListener('click', stay);
            document.body.appendChild(bar);
        }
        var m = Math.floor(secondsLeft / 60), s = secondsLeft % 60;
        bar.querySelector('[data-text]').textContent = 'You’ll be signed out in ' + (m ? m + ' min ' : '') + s + ' s because nothing has been saved for a while.';
        bar.style.display = 'flex';
    }
    function hideBar() { if (bar) { bar.style.display = 'none'; } }
    function stay() {
        var btn = bar && bar.querySelector('[data-stay]');
        if (btn) { btn.disabled = true; }
        (nativeFetch || window.fetch).call(window, cfg.keepAliveUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (res) {
                if (btn) { btn.disabled = false; }
                if (expiredStatus(res.status) || res.redirected) { signOut(); } else { touch(); }
            })
            .catch(function () { if (btn) { btn.disabled = false; } });
    }

    // ---- the countdown ----
    function check() {
        if (leaving) { return; }
        var left = Math.round((lastHit() + cfg.lifetime * 1000 - now()) / 1000);
        if (left <= 0) { signOut(); return; }
        if (left <= WARN_AT) { showBar(left); } else { hideBar(); }
    }

    touch(); // this page load was a request
    setInterval(check, 1000);
    // A laptop waking from sleep or a tab coming back to the front checks straight away.
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { check(); } });
    window.addEventListener('storage', function (e) { if (e.key === KEY) { check(); } });
})();
