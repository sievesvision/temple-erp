/*
 * Pooja booking calendars — shared by the counter (ticket POS: Bookings and New booking
 * views) and the main portal's Pooja bookings week view. Plain DOM, no dependencies.
 *
 *   BookingDesk.api(url, {method, body})        → Promise<json> (CSRF + JSON handled)
 *   BookingDesk.renderWeek(el, data, opts)      → week grid of slots × days
 *   BookingDesk.renderMonth(el, data, opts)     → month picker with availability dots
 *   BookingDesk.renderSlots(el, slots, opts)    → the day's slots as tap targets
 *   BookingDesk.money(n, currency)              → "AUD 101.00"
 */
(function (global) {
    'use strict';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return (m && m.content) || global.CSRF_TOKEN || '';
    }

    function api(url, options) {
        options = options || {};
        var init = { method: options.method || 'GET', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } };
        if (options.body) {
            init.headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(options.body);
        }
        return fetch(url, init).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok || data.success === false) {
                    var msg = data.message;
                    if (!msg && data.errors) { msg = Object.values(data.errors)[0][0]; }
                    var err = new Error(msg || 'Something went wrong — please try again.');
                    err.data = data;
                    throw err;
                }
                return data;
            });
        });
    }

    function money(n, currency) {
        return (currency ? currency + ' ' : '') + (Number(n) || 0).toFixed(2);
    }

    function timeLabel(t) {
        var p = String(t).split(':'), h = parseInt(p[0], 10), m = p[1] || '00';
        var ampm = h >= 12 ? 'pm' : 'am';
        h = h % 12 || 12;
        return h + ':' + m + ' ' + ampm;
    }

    function toMinutes(t) {
        var p = String(t).split(':');
        return parseInt(p[0], 10) * 60 + parseInt(p[1] || '0', 10);
    }

    // ---------- Week grid ----------
    // One row per slot time, one column per day. A booking sits in the row its start time
    // falls in; a cell shows hatched when the office blocked it for everyone, grey when the
    // slot isn't open that weekday.
    function renderWeek(el, data, opts) {
        opts = opts || {};
        var filter = opts.filter || 'all';
        var selectedId = opts.selectedId || null;
        var times = (data.times || []).slice().sort();
        var slotMinutes = data.slot_minutes || 60;

        function blockFor(date, time) {
            var start = toMinutes(time), end = start + slotMinutes;
            return (data.blocks || []).find(function (b) {
                if (b.priest_id) { return false; }
                if (b.start_date > date || b.end_date < date) { return false; }
                var bs = b.start_time ? toMinutes(b.start_time) : 0;
                var be = b.end_time ? toMinutes(b.end_time) : 24 * 60;
                return start < be && end > bs;
            });
        }

        var html = '<div class="bd-week" style="--bd-days:' + data.days.length + '">';
        html += '<div class="bd-week__corner"></div>';
        data.days.forEach(function (d) {
            var n = (data.bookings || []).filter(function (b) { return b.date === d.date; }).length;
            var note = !d.times.length ? 'Closed' : (n ? n + (n === 1 ? ' booking' : ' bookings') : 'No bookings');
            if (d.on_leave) { note += ' · ' + d.on_leave + ' on leave'; }
            html += '<div class="bd-week__day' + (d.today ? ' is-today' : '') + '"><span>' + esc(d.weekday) + ' ' + d.day + '</span><small>' + esc(note) + '</small></div>';
        });

        times.forEach(function (time, i) {
            var next = times[i + 1] ? toMinutes(times[i + 1]) : toMinutes(time) + slotMinutes;
            html += '<div class="bd-week__time">' + esc(timeLabel(time)) + '</div>';
            data.days.forEach(function (d) {
                var open = d.times.indexOf(time) !== -1;
                var block = blockFor(d.date, time);
                var here = (data.bookings || []).filter(function (b) {
                    var m = toMinutes(b.time);
                    return b.date === d.date && m >= toMinutes(time) && m < next;
                });
                var cls = 'bd-week__cell' + (!open ? ' is-closed' : '') + (block ? ' is-blocked' : '');
                html += '<div class="' + cls + '" data-date="' + d.date + '" data-time="' + time + '">';
                if (block && !here.length) { html += '<span class="bd-week__block">' + esc(block.reason) + '</span>'; }
                here.forEach(function (b) {
                    var hidden = filter !== 'all' && b.status !== filter;
                    html += '<button type="button" class="bd-chip bd-chip--' + b.status + (hidden ? ' is-dim' : '') + (String(b.id) === String(selectedId) ? ' is-selected' : '') + '" data-booking-id="' + b.id + '">' +
                        '<strong>' + esc(b.pooja) + '</strong>' +
                        '<span>' + esc(b.time_label) + ' · ' + esc(opts.showPriest ? (b.priest || 'No priest yet') : b.devotee) + '</span>' +
                        '<em>' + esc(b.status_label) + '</em>' +
                        '</button>';
                });
                html += '</div>';
            });
        });
        html += '</div>';
        el.innerHTML = html;

        el.querySelectorAll('[data-booking-id]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                el.querySelectorAll('.bd-chip.is-selected').forEach(function (c) { c.classList.remove('is-selected'); });
                btn.classList.add('is-selected');
                if (opts.onSelect) { opts.onSelect(btn.dataset.bookingId); }
            });
        });
        if (opts.onEmptyCell) {
            el.querySelectorAll('.bd-week__cell:not(.is-closed):not(.is-blocked)').forEach(function (cell) {
                cell.addEventListener('dblclick', function (e) {
                    if (e.target.closest('.bd-chip')) { return; }
                    opts.onEmptyCell(cell.dataset.date, cell.dataset.time);
                });
            });
        }
    }

    // ---------- Month picker ----------
    function renderMonth(el, data, opts) {
        opts = opts || {};
        var names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        var html = '<div class="bd-month">';
        names.forEach(function (n) { html += '<span class="bd-month__wd">' + n + '</span>'; });
        for (var i = 1; i < data.first_weekday; i++) { html += '<span></span>'; }
        Object.keys(data.days).forEach(function (date) {
            var state = data.days[date];
            var n = parseInt(date.slice(8), 10);
            var disabled = state === 'past' || state === 'closed' || state === 'full';
            html += '<button type="button" class="bd-month__day is-' + state + (date === opts.selected ? ' is-selected' : '') + (date === opts.today ? ' is-today' : '') + '"' +
                (disabled ? ' disabled' : '') + ' data-date="' + date + '" aria-label="' + date + ' ' + state + '">' +
                n + '<i></i></button>';
        });
        html += '</div>';
        el.innerHTML = html;
        el.querySelectorAll('.bd-month__day:not([disabled])').forEach(function (btn) {
            btn.addEventListener('click', function () {
                el.querySelectorAll('.bd-month__day.is-selected').forEach(function (b) { b.classList.remove('is-selected'); });
                btn.classList.add('is-selected');
                if (opts.onPick) { opts.onPick(btn.dataset.date); }
            });
        });
    }

    // ---------- The day's slots ----------
    // A pooja longer than one slot marks the following slots it runs into as "part of
    // your booking" once a start time is picked.
    function renderSlots(el, slots, opts) {
        opts = opts || {};
        if (!slots.length) {
            el.innerHTML = '<p class="bd-empty">No booking slots on this day.</p>';
            return;
        }
        var selected = opts.selected || null;
        var endMin = selected ? toMinutes(selected) + (opts.minutes || 60) : null;
        var html = '<div class="bd-slots">';
        slots.forEach(function (s) {
            var m = toMinutes(s.time);
            var isSel = s.time === selected;
            var isPart = selected && !isSel && m > toMinutes(selected) && m < endMin;
            var disabled = s.state === 'full' || s.state === 'blocked' || s.state === 'closed' || s.state === 'past';
            var note = isSel ? 'Selected · to ' + timeLabel(Math.floor(endMin / 60) + ':' + String(endMin % 60).padStart(2, '0')) : (isPart ? 'Part of this booking' : s.note);
            html += '<button type="button" class="bd-slot is-' + s.state + (isSel ? ' is-selected' : '') + (isPart ? ' is-part' : '') + '"' + (disabled ? ' disabled' : '') + ' data-time="' + s.time + '">' +
                '<strong>' + esc(s.label) + '</strong><span>' + esc(note) + '</span></button>';
        });
        html += '</div>';
        el.innerHTML = html;
        el.querySelectorAll('.bd-slot:not([disabled])').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (opts.onPick) { opts.onPick(btn.dataset.time); }
            });
        });
    }

    global.BookingDesk = {
        api: api, esc: esc, money: money, timeLabel: timeLabel,
        renderWeek: renderWeek, renderMonth: renderMonth, renderSlots: renderSlots,
    };
})(window);
