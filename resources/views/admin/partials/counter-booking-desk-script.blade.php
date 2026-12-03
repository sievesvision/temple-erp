{{-- The counter's Bookings and New booking views, plus the payment and change sheets.
     Included by ticket-pos.blade.php after its own payment script, so the EFT terminal
     helpers there (showEftModal, pollEftTransaction, newClientRef, EFT_TERMINALS,
     selectedTerminalId, SciActionFramework …) are already defined. --}}
@php
    $deskUrls = [
        'week' => route('admin.booking-desk.week'),
        'month' => route('admin.booking-desk.month'),
        'day' => route('admin.booking-desk.day'),
        'devotees' => route('admin.booking-desk.devotees'),
        'store' => route('admin.booking-desk.store'),
        'booking' => url('/admin/booking-desk/bookings'),
        'receipt' => url('/devotee/booking/receipt'),
    ];
    $deskPriests = $bookingPriests->map(fn ($p) => ['id' => (string) $p->priest_id, 'name' => $p->name])->values();
@endphp
<script src="{{ asset('js/booking-desk.js') }}?v={{ @filemtime(public_path('js/booking-desk.js')) }}"></script>
<script>
(function () {
    'use strict';
    const BD = window.BookingDesk;
    const URLS = @json($deskUrls);
    const PRIESTS = @json($deskPriests);
    const CAN_ADD = @json((bool) $canCreateBookings);
    const TODAY = @json(now()->toDateString());
    const CUR = CURRENCY_CODE;
    const esc = BD.esc;
    const money = function (n) { return BD.money(n, CUR); };
    const $ = function (id) { return document.getElementById(id); };

    function initials(name) {
        return String(name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map(function (w) { return w[0]; }).join('').toUpperCase();
    }
    function addDays(date, n) {
        const d = new Date(date + 'T00:00:00');
        d.setDate(d.getDate() + n);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    function shiftMonth(ym, n) {
        const p = ym.split('-').map(Number);
        const d = new Date(p[0], p[1] - 1 + n, 1);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    }
    function showError(el, message) {
        el.textContent = message;
        el.classList.toggle('d-none', !message);
    }

    // ---------- Success popup ----------
    function showSuccess(title, message, receiptBookingId) {
        const modalEl = $('bookingSuccessModal');
        $('bookingSuccessTitle').textContent = title;
        $('bookingSuccessMessage').textContent = message;
        const receipt = $('bookingSuccessReceipt');
        receipt.classList.toggle('d-none', !receiptBookingId);
        if (receiptBookingId) { receipt.href = URLS.receipt + '/' + receiptBookingId; }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    // =====================================================================
    // Bookings — the week
    // =====================================================================
    const week = { start: null, data: null, filter: 'all', selected: null, booking: null };
    const weekEl = $('bkWeek');
    const panel = $('bkPanel');

    function mondayOf(date) {
        const d = new Date(date + 'T00:00:00');
        const shift = (d.getDay() + 6) % 7;
        return addDays(date, -shift);
    }

    function loadWeek(start) {
        week.start = mondayOf(start || week.start || TODAY);
        return BD.api(URLS.week + '?start=' + week.start).then(function (data) {
            week.data = data;
            $('bkWeekTitle').textContent = data.title;
            document.querySelectorAll('#bkFilters [data-count]').forEach(function (el) {
                el.textContent = data.counts[el.dataset.count] ? '· ' + data.counts[el.dataset.count] : '';
            });
            renderWeekGrid();
            if (week.start === mondayOf(TODAY)) { setBadge(data.counts.to_collect); }
            return data;
        }).catch(function (e) {
            weekEl.innerHTML = '<p class="bd-empty">' + esc(e.message) + '</p>';
        });
    }

    function renderWeekGrid() {
        if (!week.data) { return; }
        BD.renderWeek(weekEl, week.data, {
            filter: week.filter,
            selectedId: week.selected,
            onSelect: function (id) { openBooking(id); },
        });
    }

    function setBadge(n) {
        const badge = $('posToCollectBadge');
        if (badge) { badge.textContent = n ? n + ' to collect' : ''; }
    }

    document.querySelectorAll('#bkFilters .bd-filter').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#bkFilters .bd-filter').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
            week.filter = btn.dataset.filter;
            renderWeekGrid();
        });
    });
    $('bkPrevWeek').addEventListener('click', function () { loadWeek(addDays(week.start, -7)); });
    $('bkNextWeek').addEventListener('click', function () { loadWeek(addDays(week.start, 7)); });
    $('bkThisWeek').addEventListener('click', function () { loadWeek(TODAY); });

    function openBooking(id) {
        week.selected = String(id);
        panel.innerHTML = '<p class="bd-panel__empty">Loading…</p>';
        return BD.api(URLS.booking + '/' + id).then(function (data) {
            week.booking = data.booking;
            renderPanel(data.booking);
        }).catch(function (e) {
            panel.innerHTML = '<p class="bd-panel__empty">' + esc(e.message) + '</p>';
        });
    }

    function renderPanel(b) {
        let paid = b.payment_status === 'Paid' ? 'Paid · ' + esc(b.payment_method || '') : 'Not paid yet';
        let html = '<div class="bd-panel__head">' +
            '<span class="bd-pill bd-pill--' + b.status + '" style="align-self:flex-start">' + esc(b.status_label) + (b.status === 'awaiting' ? ' · not paid' : '') + '</span>' +
            '<h3>' + esc(b.pooja) + '</h3>' +
            '<p>' + esc(b.date_label) + ' · ' + esc(b.time_label) + ' · ' + esc(b.priest || 'No priest yet') + '</p></div>';
        html += '<div class="bd-panel__body">' +
            '<dl><dt>Devotee</dt><dd><strong>' + esc(b.devotee) + '</strong></dd><dd>' + esc([b.mobile, b.email].filter(Boolean).join(' · ')) + '</dd></dl>' +
            (b.notes ? '<dl><dt>For the priest</dt><dd>' + esc(b.notes) + '</dd></dl>' : '') +
            '<dl><dt>Amount</dt><dd><strong>' + money(b.amount) + '</strong> · ' + paid + '</dd></dl>' +
            '<dl><dt>History</dt><dd><ul class="bd-history">' + (b.history || []).map(function (h) {
                return '<li>' + esc(h.text) + ' <small>· ' + esc(h.at) + '</small></li>';
            }).join('') + '</ul></dd></dl>';
        if (b.status === 'awaiting') {
            html += '<div class="bd-rules"><strong style="color:#0f172a">Awaiting the priest</strong>' +
                '<span>Change it, cancel it, or confirm it once the priest has agreed — then take the payment.</span></div>';
        } else if (b.status === 'to_collect') {
            html += '<div class="bd-rules"><strong style="color:#15803d">Confirmed — take the payment</strong>' +
                '<span>To change a confirmed booking, ask the office (main portal).</span></div>';
        }
        html += '</div><div class="bd-panel__foot">';

        if (b.can.confirm) {
            if (!b.priest_id) {
                html += '<label class="nb-notes">Which priest agreed?<select id="bkConfirmPriest" class="pos-input"><option value="">Choose the priest</option>' +
                    PRIESTS.map(function (p) { return '<option value="' + esc(p.id) + '">' + esc(p.name) + '</option>'; }).join('') + '</select></label>';
            }
            html += '<div class="nb-error d-none" id="bkPanelError"></div>';
            html += '<button type="button" class="bd-btn bd-btn--primary" data-act="confirm-pay">Priest agreed · confirm &amp; take ' + money(b.amount) + '</button>';
            html += '<button type="button" class="bd-btn" data-act="confirm">Priest agreed · confirm only (pay later)</button>';
            html += '<div class="bd-btn-row"><button type="button" class="bd-btn" data-act="edit">Change booking</button><button type="button" class="bd-btn bd-btn--danger" data-act="cancel">Cancel request</button></div>';
        } else if (b.can.pay) {
            html += '<div class="nb-error d-none" id="bkPanelError"></div>';
            html += '<button type="button" class="bd-btn bd-btn--primary" data-act="pay">Take payment · ' + money(b.amount) + '</button>';
        } else if (b.payment_status === 'Paid') {
            html += '<a class="bd-btn" href="' + URLS.receipt + '/' + b.id + '" target="_blank"><i class="bi bi-printer"></i>Print receipt</a>';
        }
        html += '</div>';
        panel.innerHTML = html;

        panel.querySelectorAll('[data-act]').forEach(function (btn) {
            btn.addEventListener('click', function () { panelAction(btn.dataset.act, b, btn); });
        });        // Stacked layout (tablet): bring the details into view.
        if (window.innerWidth <= 1100) { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    }

    function panelAction(act, b, btn) {
        const err = $('bkPanelError');
        if (act === 'edit') { openEdit(b); return; }
        if (act === 'pay') { openPay(b); return; }
        if (act === 'cancel') {
            if (!confirm('Cancel booking #' + b.id + ' (' + b.pooja + ', ' + b.date_label + ')?')) { return; }
            btn.disabled = true;
            BD.api(URLS.booking + '/' + b.id + '/cancel', { method: 'POST', body: {} })
                .then(function (data) {
                    showToast(data.message);
                    week.selected = null;
                    panel.innerHTML = '<p class="bd-panel__empty">Booking cancelled.</p>';
                    loadWeek();
                })
                .catch(function (e) { btn.disabled = false; if (err) { showError(err, e.message); } });
            return;
        }
        if (act === 'confirm' || act === 'confirm-pay') {
            const pick = $('bkConfirmPriest');
            const priestId = pick ? pick.value : b.priest_id;
            if (!priestId) { showError(err, 'Choose the priest who agreed.'); return; }
            btn.disabled = true;
            BD.api(URLS.booking + '/' + b.id + '/confirm', { method: 'POST', body: { priest_id: priestId } })
                .then(function (data) {
                    loadWeek();
                    week.booking = data.booking;
                    if (act === 'confirm-pay') {
                        openBooking(b.id);
                        openPay(data.booking);
                    } else {
                        showToast(data.message);
                        openBooking(b.id);
                    }
                })
                .catch(function (e) { btn.disabled = false; showError(err, e.message); });
        }
    }

    // =====================================================================
    // Change a booking awaiting the priest
    // =====================================================================
    const edit = { booking: null, month: null, date: null, time: null, minutes: 60 };

    function openEdit(b) {
        edit.booking = b;
        edit.date = b.date;
        edit.time = b.time;
        edit.minutes = b.minutes;
        edit.month = b.date.slice(0, 7);
        $('bkEditPooja').textContent = b.pooja + ' · #' + b.id;
        $('bkEditPriest').value = b.priest_id || '';
        $('bkEditNotes').value = b.notes || '';
        showError($('bkEditError'), '');
        $('bkEditSheet').hidden = false;
        loadEditMonth();
        loadEditDay();
    }
    function loadEditMonth() {
        BD.api(URLS.month + '?month=' + edit.month).then(function (data) {
            $('bkEditMonthTitle').textContent = data.title;
            BD.renderMonth($('bkEditMonth'), data, {
                selected: edit.date, today: TODAY,
                onPick: function (date) { edit.date = date; edit.time = null; loadEditDay(); },
            });
        });
    }
    function loadEditDay() {
        const el = $('bkEditSlots');
        el.innerHTML = '<p class="bd-empty">Loading…</p>';
        BD.api(URLS.day + '?date=' + edit.date + '&pooja_id=' + edit.booking.pooja_id).then(function (data) {
            $('bkEditDayLabel').textContent = data.label;
            // The booking's own slot shows as taken by itself — keep it pickable.
            const slots = data.slots.map(function (s) {
                if (edit.date === edit.booking.date && s.time === edit.booking.time) { return Object.assign({}, s, { state: 'open', note: 'Current time' }); }
                return s;
            });
            const draw = function () {
                BD.renderSlots(el, slots, { selected: edit.time, minutes: edit.minutes, onPick: function (t) { edit.time = t; draw(); } });
            };
            draw();
        }).catch(function (e) { el.innerHTML = '<p class="bd-empty">' + esc(e.message) + '</p>'; });
    }
    $('bkEditPrevMonth').addEventListener('click', function () { edit.month = shiftMonth(edit.month, -1); loadEditMonth(); });
    $('bkEditNextMonth').addEventListener('click', function () { edit.month = shiftMonth(edit.month, 1); loadEditMonth(); });
    $('bkEditCancel').addEventListener('click', function () { $('bkEditSheet').hidden = true; });
    $('bkEditSave').addEventListener('click', function () {
        const btn = this;
        if (!edit.time) { showError($('bkEditError'), 'Pick a time.'); return; }
        btn.disabled = true;
        BD.api(URLS.booking + '/' + edit.booking.id + '/update', { method: 'POST', body: {
            booking_date: edit.date, booking_time: edit.time,
            priest_id: $('bkEditPriest').value || null,
            participant_details: $('bkEditNotes').value,
        } }).then(function (data) {
            btn.disabled = false;
            $('bkEditSheet').hidden = true;
            showToast(data.message);
            loadWeek(edit.date).then(function () { openBooking(edit.booking.id); });
        }).catch(function (e) { btn.disabled = false; showError($('bkEditError'), e.message); });
    });

    // =====================================================================
    // Take payment
    // =====================================================================
    const pay = { booking: null, method: 'Cash', received: '' };
    const paySheet = $('bkPaySheet');
    const payBtn = $('bkPayComplete');

    function terminal() {
        return EFT_TERMINALS.find(function (t) { return String(t.id) === String(selectedTerminalId); }) || null;
    }

    function openPay(b) {
        pay.booking = b;
        pay.received = '';
        $('bkPayTitle').textContent = b.pooja;
        $('bkPayMeta').textContent = 'Booking #' + b.id + ' · ' + b.devotee;
        $('bkPayLines').innerHTML =
            '<div><dt>When</dt><dd>' + esc(b.date_label) + ' · ' + esc(b.time_label) + '</dd></div>' +
            '<div><dt>Priest</dt><dd>' + esc(b.priest || '—') + '</dd></div>' +
            '<div><dt>Devotee</dt><dd>' + esc(b.devotee) + '</dd></div>';
        $('bkPayAmount').textContent = money(b.amount);
        const t = terminal();
        $('bkPayTerminal').textContent = t && t.paired ? t.label + ' ready' : 'No card terminal paired';
        document.querySelector('#bkPayMethods [data-method="EFT Terminal"]').disabled = !(t && t.paired);
        const amt = Number(b.amount) || 0;
        const quick = [amt];
        [10, 20, 50, 100].forEach(function (step) {
            const v = Math.ceil(amt / step) * step;
            if (v > amt && quick.indexOf(v) === -1 && quick.length < 4) { quick.push(v); }
        });
        $('bkQuick').innerHTML = quick.map(function (v, i) {
            return '<button type="button" data-amount="' + v.toFixed(2) + '">' + (i === 0 ? 'Exact' : CUR + ' ' + v) + '</button>';
        }).join('');
        showError($('bkPayError'), '');
        setMethod('Cash');
        updateCash();
        payBtn.disabled = false;
        paySheet.hidden = false;
    }

    function setMethod(m) {
        pay.method = m;
        document.querySelectorAll('#bkPayMethods .bk-method').forEach(function (b) { b.classList.toggle('is-active', b.dataset.method === m); });
        document.querySelectorAll('#bkPaySheet .bk-pay-body').forEach(function (p) { p.hidden = p.dataset.panel !== m; });
        const t = terminal();
        if (m === 'EFT Terminal') {
            $('bkCardInfo').textContent = 'Sends ' + money(pay.booking.amount) + ' to ' + (t ? t.label : 'the terminal') + '. The devotee taps or inserts their card; this screen waits for the terminal to approve.';
        }
        payBtn.innerHTML = m === 'EFT Terminal' ? 'Send ' + money(pay.booking.amount) + ' to the terminal' : (m === 'Cash' ? 'Complete · cash' : 'Complete · bank transfer received');
        showError($('bkPayError'), '');
    }
    document.querySelectorAll('#bkPayMethods .bk-method').forEach(function (b) {
        b.addEventListener('click', function () { if (!b.disabled) { setMethod(b.dataset.method); } });
    });

    function updateCash() {
        const amt = Number(pay.booking ? pay.booking.amount : 0);
        const got = parseFloat(pay.received || '0') || 0;
        $('bkCashReceived').textContent = pay.received ? pay.received : '0.00';
        const box = $('bkChangeBox');
        const short = pay.received && got < amt;
        box.classList.toggle('is-short', !!short);
        box.querySelector('span').textContent = short ? 'Still to pay' : 'Change to give';
        $('bkChange').textContent = (short ? amt - got : Math.max(0, got - amt)).toFixed(2);
    }
    $('bkQuick').addEventListener('click', function (e) {
        const b = e.target.closest('[data-amount]');
        if (!b) { return; }
        pay.received = b.dataset.amount;
        updateCash();
    });
    $('bkKeypad').addEventListener('click', function (e) {
        const b = e.target.closest('[data-key]');
        if (!b) { return; }
        const k = b.dataset.key;
        let v = pay.received;
        if (k === '⌫') { v = v.slice(0, -1); }
        else if (k === '.') { if (v.indexOf('.') === -1) { v = (v || '0') + '.'; } }
        else if (!(v.indexOf('.') !== -1 && v.split('.')[1].length >= 2) && v.length < 8) { v = (v === '0' ? '' : v) + k; }
        pay.received = v;
        updateCash();
    });

    function closePay(message) {
        paySheet.hidden = true;
        if (message) { showToast(message); }
    }
    $('bkPayBack').addEventListener('click', function () { closePay(); });
    $('bkPayCancel').addEventListener('click', function () {
        const b = pay.booking;
        closePay(b ? 'Booking #' + b.id + ' is confirmed — take the payment from Bookings when ready.' : '');
        loadWeek();
    });

    function paid(bookingId) {
        paySheet.hidden = true;
        payBtn.disabled = false;
        const b = pay.booking;
        showSuccess('Booking confirmed and paid', (b ? b.pooja + ' · ' + b.date_label + ' · ' + b.time_label + '. ' : '') + 'The devotee has been emailed their confirmation and receipt.', bookingId || (b && b.id));
        loadWeek();
        if (week.selected) { openBooking(week.selected); }
        resetNewBooking();
    }
    // The terminal flow (pollEftTransaction, above) calls this on approval.
    window.finishBookingPopup = function () { paid(pay.booking && pay.booking.id); };

    payBtn.addEventListener('click', function () {
        const b = pay.booking;
        if (!b) { return; }
        showError($('bkPayError'), '');
        if (pay.method === 'Cash') {
            const got = parseFloat(pay.received || '0') || 0;
            if (pay.received && got + 0.0001 < Number(b.amount)) { showError($('bkPayError'), 'That is less than the amount due.'); return; }
        }
        if (pay.method === 'EFT Terminal') { startCard(b); return; }
        payBtn.disabled = true;
        BD.api(URLS.booking + '/' + b.id + '/pay', { method: 'POST', body: {
            payment_method: pay.method,
            reference: pay.method === 'Bank Transfer' ? $('bkBankRef').value : null,
        } }).then(function () { paid(b.id); })
            .catch(function (e) { payBtn.disabled = false; showError($('bkPayError'), e.message); });
    });

    // Card on the terminal — Linkly via the page's own startEftCharge/poll loop, CBA Smart
    // Terminal via its own Action Framework flow. Either way the server marks the booking
    // paid on approval (see BookingController::createBookingFromLedgerMeta()).
    const sciBookingPayFlow = SciActionFramework.createFlow({
        startUrl: CBA_SCI_CHARGE_START_URL,
        statusUrlBase: CBA_SCI_CHARGE_STATUS_URL_BASE,
        actionUrlBase: CBA_SCI_CHARGE_ACTION_URL_BASE,
        cancelUrlBase: CBA_SCI_CHARGE_CANCEL_URL_BASE,
        overrideUrlBase: CBA_SCI_CHARGE_OVERRIDE_URL_BASE,
        thermalPrintUrl: THERMAL_PRINT_RECEIPT_URL,
        csrfToken: CSRF_TOKEN,
        currencyCode: CURRENCY_CODE,
        attemptStorageKey: 'sciBookingPayAttempt',
        el: {
            overlay: eftModalOverlay,
            amount: eftModalAmount,
            statusBox: eftModalStatusBox,
            statusLine1: eftModalStatusLine1,
            statusLine2: eftModalStatusLine2,
            actionContainer: document.getElementById('eftModalActionFramework'),
            cancelBtn: document.getElementById('eftModalCancelBtn'),
            overrideBox: document.getElementById('eftModalOverride'),
            overrideYesBtn: document.getElementById('eftModalOverrideYes'),
            overrideNoBtn: document.getElementById('eftModalOverrideNo'),
            overrideKeepWaitingBtn: document.getElementById('eftModalOverrideKeepWaiting'),
            overrideQuestion: document.getElementById('eftModalOverrideQuestion'),
            overrideSaving: document.getElementById('eftModalOverrideSaving'),
            countdown: document.getElementById('eftModalCountdown'),
            headerTitleError: document.getElementById('eftModalHeaderTitleError'),
        },
        buildStartBody: function (attempt) {
            return { record_type: 'pooja_booking', existing_booking_id: attempt.bookingId };
        },
        onToast: function (message, isError) { showToast(message, isError); },
        onApproved: function (bookingId) { activeEftProvider = null; paid(bookingId); },
        onDeclined: function () { activeEftProvider = null; payBtn.disabled = false; },
        onUnresolved: function () { activeEftProvider = null; payBtn.disabled = false; },
        onLocalCancel: function () { activeEftProvider = null; payBtn.disabled = false; showToast('Payment cancelled.', true); },
    });

    function startCard(b) {
        const t = terminal();
        if (!t || !t.paired) { showError($('bkPayError'), 'No card terminal is paired at this counter — pair one from Terminal.'); return; }
        payBtn.disabled = true;
        payBtn.dataset.originalText = payBtn.innerHTML;
        const amount = Number(b.amount);

        if (t.provider === 'cba_sci') {
            activeEftProvider = 'cba_sci';
            sciBookingPayFlow.start(payBtn, { clientRef: newClientRef(), amount: amount, terminalId: selectedTerminalId, bookingId: b.id, name: b.devotee });
            return;
        }

        eftPurchaseKind = 'pooja_booking';
        activeEftProvider = 'linkly';
        activeEftButton = payBtn;
        eftPollCancelled = false;
        eftCurrentSessionId = null;
        eftConsecutiveTransientErrors = 0;
        showEftModal(amount);

        const body = new URLSearchParams();
        body.set('record_type', 'pooja_booking');
        body.set('amount', amount.toFixed(2));
        body.set('client_ref', newClientRef());
        body.set('existing_booking_id', b.id);
        if (selectedTerminalId) { body.set('terminal_id', selectedTerminalId); }

        fetch(EFT_CHARGE_START_URL, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        })
            .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
            .then(function (result) {
                if (!(result.status >= 200 && result.status < 300 && result.data.success)) {
                    payBtn.disabled = false;
                    hideEftModal();
                    showError($('bkPayError'), result.data.message || 'Could not start the terminal transaction.');
                    return;
                }
                eftCurrentSessionId = result.data.session_id;
                pollEftTransaction(result.data.session_id, payBtn, amount, Date.now());
            })
            .catch(function () {
                payBtn.disabled = false;
                hideEftModal();
                showError($('bkPayError'), 'Could not reach the terminal — please try again.');
            });
    }

    // =====================================================================
    // New booking
    // =====================================================================
    const nb = { pooja: null, month: TODAY.slice(0, 7), monthData: null, date: null, time: null, day: null, priestId: '', devotee: null, newDevotee: false, confirm: 'now', busy: false };
    const nbPane = $('posNewBookingPane');

    function resetNewBooking() {
        if (!nbPane) { return; }
        nb.pooja = null; nb.date = null; nb.time = null; nb.day = null; nb.priestId = ''; nb.devotee = null; nb.newDevotee = false;
        document.querySelectorAll('.nb-pooja.is-selected').forEach(function (b) { b.classList.remove('is-selected'); });
        $('nbCustomFields').classList.add('d-none');
        $('nbCustomLabel').value = ''; $('nbCustomFee').value = '';
        $('nbDevoteeSearch').value = ''; $('nbDevoteeResults').innerHTML = '';
        $('nbDevoteeSelected').classList.add('d-none');
        $('nbNewDevotee').classList.add('d-none');
        ['nbDevName', 'nbDevMobile', 'nbDevEmail', 'nbNotes'].forEach(function (id) { $(id).value = ''; });
        $('nbDayLabel').textContent = 'Choose a day';
        $('nbDaySummary').textContent = '';
        $('nbSlots').innerHTML = '<p class="bd-empty">Pick a day to see its open slots.</p>';
        $('nbPriests').innerHTML = '<p class="bd-empty">Pick a time to see who is free.</p>';
        showError($('nbError'), '');
        if (window.renderNbMonth) { window.renderNbMonth(); }
        refreshNb();
    }

    if (nbPane) {
        // Pooja list: search + category chips
        let nbCat = '';
        function filterPoojas() {
            const q = $('nbPoojaSearch').value.trim().toLowerCase();
            let any = false;
            document.querySelectorAll('#nbPoojaList .nb-pooja').forEach(function (b) {
                const show = (!nbCat || b.dataset.cat === nbCat || b.dataset.custom === '1') && (!q || b.dataset.name.toLowerCase().indexOf(q) !== -1);
                b.classList.toggle('d-none', !show);
                if (show) { any = true; }
            });
            $('nbPoojaEmpty').classList.toggle('d-none', any);
        }
        $('nbPoojaSearch').addEventListener('input', filterPoojas);
        $('nbPoojaCats').addEventListener('click', function (e) {
            const c = e.target.closest('.nb-cat');
            if (!c) { return; }
            document.querySelectorAll('#nbPoojaCats .nb-cat').forEach(function (x) { x.classList.toggle('is-active', x === c); });
            nbCat = c.dataset.cat;
            filterPoojas();
        });
        $('nbPoojaList').addEventListener('click', function (e) {
            const b = e.target.closest('.nb-pooja');
            if (!b) { return; }
            document.querySelectorAll('.nb-pooja.is-selected').forEach(function (x) { x.classList.remove('is-selected'); });
            b.classList.add('is-selected');
            const custom = b.dataset.custom === '1';
            nb.pooja = { id: custom ? null : b.dataset.id, name: b.dataset.name, fee: parseFloat(b.dataset.fee) || 0, minutes: parseInt(b.dataset.minutes, 10) || 60, custom: custom };
            $('nbCustomFields').classList.toggle('d-none', !custom);
            nb.time = null; nb.priestId = '';
            if (nb.date) { loadNbDay(); }
            refreshNb();
        });
        $('nbCustomLabel').addEventListener('input', refreshNb);
        $('nbCustomFee').addEventListener('input', refreshNb);

        // Month + day
        function renderNbMonth() {
            BD.api(URLS.month + '?month=' + nb.month).then(function (data) {
                nb.monthData = data;
                $('nbMonthTitle').textContent = data.title;
                BD.renderMonth($('nbMonth'), data, {
                    selected: nb.date, today: TODAY,
                    onPick: function (date) { nb.date = date; nb.time = null; nb.priestId = ''; loadNbDay(); refreshNb(); },
                });
            }).catch(function (e) { $('nbMonth').innerHTML = '<p class="bd-empty">' + esc(e.message) + '</p>'; });
        }
        window.renderNbMonth = renderNbMonth;
        $('nbPrevMonth').addEventListener('click', function () { nb.month = shiftMonth(nb.month, -1); renderNbMonth(); });
        $('nbNextMonth').addEventListener('click', function () { nb.month = shiftMonth(nb.month, 1); renderNbMonth(); });

        function loadNbDay() {
            const el = $('nbSlots');
            el.innerHTML = '<p class="bd-empty">Checking who is free…</p>';
            const poojaParam = nb.pooja && nb.pooja.id ? '&pooja_id=' + nb.pooja.id : '';
            BD.api(URLS.day + '?date=' + nb.date + poojaParam).then(function (data) {
                nb.day = data;
                $('nbDayLabel').textContent = data.label;
                $('nbDaySummary').textContent = data.summary;
                drawNbSlots();
                drawPriests();
            }).catch(function (e) { el.innerHTML = '<p class="bd-empty">' + esc(e.message) + '</p>'; });
        }
        function drawNbSlots() {
            BD.renderSlots($('nbSlots'), nb.day ? nb.day.slots : [], {
                selected: nb.time, minutes: nb.pooja ? nb.pooja.minutes : 60,
                onPick: function (t) { nb.time = t; nb.priestId = ''; drawNbSlots(); drawPriests(); refreshNb(); },
            });
        }

        // Priests free at the chosen time
        function drawPriests() {
            const el = $('nbPriests');
            const slot = nb.day && nb.time ? nb.day.slots.find(function (s) { return s.time === nb.time; }) : null;
            if (!slot) { el.innerHTML = '<p class="bd-empty">Pick a time to see who is free.</p>'; $('nbPriestHint').textContent = ''; return; }
            $('nbPriestHint').textContent = 'at ' + slot.label;
            let html = '';
            if (nb.confirm === 'later') {
                html += '<button type="button" class="nb-priest nb-priest--any' + (nb.priestId === '' ? ' is-selected' : '') + '" data-priest=""><i><span class="bi bi-shuffle"></span></i><span><strong>Any free priest</strong><small>The office assigns one when confirming</small></span></button>';
            }
            slot.priests.forEach(function (p) {
                const off = p.state !== 'free';
                html += '<button type="button" class="nb-priest' + (nb.priestId === p.id ? ' is-selected' : '') + '" data-priest="' + esc(p.id) + '"' + (off ? ' disabled' : '') + '>' +
                    '<i>' + esc(initials(p.name)) + '</i><span><strong>' + esc(p.name) + '</strong><small>' + esc(p.note) + '</small></span></button>';
            });
            el.innerHTML = html || '<p class="bd-empty">No priests on record.</p>';
            el.querySelectorAll('.nb-priest:not([disabled])').forEach(function (b) {
                b.addEventListener('click', function () { nb.priestId = b.dataset.priest; drawPriests(); refreshNb(); });
            });
        }

        // Devotee search / new
        let searchTimer = null;
        $('nbDevoteeSearch').addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(searchTimer);
            if (q.length < 2) { $('nbDevoteeResults').innerHTML = ''; return; }
            searchTimer = setTimeout(function () {
                BD.api(URLS.devotees + '?q=' + encodeURIComponent(q)).then(function (data) {
                    const list = data.devotees || [];
                    $('nbDevoteeResults').innerHTML = list.length ? list.map(function (d, i) {
                        return '<button type="button" class="nb-devotee-hit" data-i="' + i + '"><span><strong>' + esc(d.name) + '</strong><small>' + esc([d.mobile, d.bookings ? d.bookings + ' past bookings' : ''].filter(Boolean).join(' · ')) + '</small></span><b class="text-primary">Select</b></button>';
                    }).join('') : '<p class="bd-empty">No match — add them as a new devotee.</p>';
                    $('nbDevoteeResults').querySelectorAll('[data-i]').forEach(function (b) {
                        b.addEventListener('click', function () { pickDevotee(list[parseInt(b.dataset.i, 10)]); });
                    });
                }).catch(function () {});
            }, 250);
        });
        function pickDevotee(d) {
            nb.devotee = d;
            nb.newDevotee = false;
            $('nbNewDevotee').classList.add('d-none');
            $('nbDevoteeResults').innerHTML = '';
            $('nbDevoteeSearch').value = '';
            const card = $('nbDevoteeSelected');
            card.innerHTML = '<span><strong>' + esc(d.name) + '</strong><small>' + esc([d.mobile, d.email].filter(Boolean).join(' · ')) + '</small></span><button type="button" class="nb-link" id="nbDevoteeClear">Change</button>';
            card.classList.remove('d-none');
            $('nbDevoteeClear').addEventListener('click', function () { nb.devotee = null; card.classList.add('d-none'); refreshNb(); });
            refreshNb();
        }
        $('nbNewDevoteeBtn').addEventListener('click', function () {
            nb.devotee = null;
            nb.newDevotee = true;
            $('nbDevoteeSelected').classList.add('d-none');
            $('nbNewDevotee').classList.remove('d-none');
            const q = $('nbDevoteeSearch').value.trim();
            if (q) { if (/^\d+$/.test(q.replace(/\s/g, ''))) { $('nbDevMobile').value = q.replace(/\s/g, ''); } else { $('nbDevName').value = q; } }
            $('nbDevName').focus();
            refreshNb();
        });
        ['nbDevName', 'nbDevMobile', 'nbDevEmail'].forEach(function (id) { $(id).addEventListener('input', refreshNb); });

        // Confirm now / later
        document.querySelectorAll('input[name="nbConfirm"]').forEach(function (r) {
            r.addEventListener('change', function () {
                nb.confirm = r.value;
                document.querySelectorAll('.nb-choice').forEach(function (l) { l.classList.toggle('is-active', l.querySelector('input').checked); });
                if (nb.confirm === 'now' && nb.priestId === '') { nb.priestId = ''; }
                drawPriests();
                refreshNb();
            });
        });

        $('nbSubmit').addEventListener('click', submitNb);

        document.addEventListener('pos:view', function (e) {
            if (e.detail === 'new-booking' && !nb.monthData) { renderNbMonth(); }
        });
    }

    function nbFee() {
        if (!nb.pooja) { return 0; }
        return nb.pooja.custom ? (parseFloat($('nbCustomFee').value) || 0) : nb.pooja.fee;
    }
    function nbMissing() {
        if (!nb.pooja) { return 'Choose a pooja.'; }
        if (nb.pooja.custom && (!$('nbCustomLabel').value.trim() || $('nbCustomFee').value === '')) { return 'Describe the custom pooja and set its fee.'; }
        if (!nb.date || !nb.time) { return 'Pick a day and an open time.'; }
        if (nb.confirm === 'now' && !nb.priestId) { return 'Choose the priest who agreed.'; }
        if (!nb.devotee && !nb.newDevotee) { return 'Find the devotee, or add them as new.'; }
        if (nb.newDevotee && (!$('nbDevName').value.trim() || !/^\d{10}$/.test($('nbDevMobile').value.trim()) || !$('nbDevEmail').value.trim())) { return 'Enter the devotee\'s name, 10-digit mobile and email.'; }
        return null;
    }
    function refreshNb() {
        if (!nbPane) { return; }
        const steps = { pooja: !!nb.pooja, when: !!(nb.date && nb.time), priest: nb.confirm === 'later' || !!nb.priestId, devotee: !!(nb.devotee || (nb.newDevotee && $('nbDevName').value.trim())) };
        let current = null;
        Object.keys(steps).forEach(function (k) {
            const el = document.querySelector('.nb-step[data-step="' + k + '"]');
            el.classList.toggle('is-done', steps[k]);
            el.classList.remove('is-current');
            if (!steps[k] && !current) { current = el; }
        });
        if (current) { current.classList.add('is-current'); }
        $('nbWhenHint').textContent = nb.pooja ? nb.pooja.name + ' takes ' + nb.pooja.minutes + ' min' : 'Pick a pooja first';

        const priestName = nb.priestId ? ((PRIESTS.find(function (p) { return p.id === nb.priestId; }) || {}).name || '') : (nb.confirm === 'later' ? 'Any free priest' : '');
        const who = nb.devotee ? nb.devotee.name : (nb.newDevotee ? $('nbDevName').value.trim() : '');
        const name = nb.pooja ? (nb.pooja.custom ? ($('nbCustomLabel').value.trim() || 'Custom pooja') : nb.pooja.name) : '';
        $('nbSummary').innerHTML = nb.pooja
            ? '<div><span>' + esc(name) + '</span><strong>' + money(nbFee()) + '</strong></div>' +
              '<div><span>' + (nb.date && nb.time ? esc(new Date(nb.date + 'T00:00:00').toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' })) + ' · ' + esc(BD.timeLabel(nb.time)) : 'No time yet') + '</span><span>' + esc(priestName) + '</span></div>' +
              (who ? '<div><span>For</span><span>' + esc(who) + '</span></div>' : '')
            : '<span>Choose a pooja, a time and the devotee.</span>';

        const missing = nbMissing();
        const btn = $('nbSubmit');
        btn.disabled = !!missing || nb.busy;
        btn.title = missing || '';
        btn.innerHTML = nb.confirm === 'now'
            ? 'Confirm &amp; take payment' + (nb.pooja ? ' · ' + money(nbFee()) : '')
            : 'Hold for the priest to confirm';
    }

    function submitNb() {
        const missing = nbMissing();
        if (missing) { showError($('nbError'), missing); return; }
        showError($('nbError'), '');
        nb.busy = true;
        refreshNb();
        const body = {
            confirm: nb.confirm,
            booking_date: nb.date,
            booking_time: nb.time,
            priest_id: nb.priestId || null,
            participant_details: $('nbNotes').value,
        };
        if (nb.pooja.custom) {
            body.custom_pooja = 1;
            body.custom_pooja_label = $('nbCustomLabel').value.trim();
            body.custom_fee = $('nbCustomFee').value;
        } else {
            body.pooja_id = nb.pooja.id;
        }
        if (nb.devotee) { body.devotee_id = nb.devotee.devotee_id; }
        else {
            body.devotee_name = $('nbDevName').value.trim();
            body.devotee_mobile = $('nbDevMobile').value.trim();
            body.devotee_email = $('nbDevEmail').value.trim();
        }
        BD.api(URLS.store, { method: 'POST', body: body }).then(function (data) {
            nb.busy = false;
            const b = data.booking;
            if (nb.confirm === 'now') {
                openPay(b);
            } else {
                showSuccess('Held for the priest', b.pooja + ' · ' + b.date_label + ' · ' + b.time_label + ' is held as Awaiting priest. Take payment once the priest or the office confirms it.', null);
                resetNewBooking();
                week.selected = String(b.id);
                if (window.posSetView) { window.posSetView('bookings'); }
                loadWeek(b.date).then(function () { openBooking(b.id); });
            }
            loadWeek();
        }).catch(function (e) {
            nb.busy = false;
            refreshNb();
            showError($('nbError'), e.message);
            if (nb.date) { loadNbDay(); }
        });
    }

    // ---------- Boot ----------
    document.addEventListener('pos:view', function (e) {
        if (e.detail === 'bookings') { loadWeek(week.start || TODAY); }
    });
    if (nbPane) { refreshNb(); }
    // The "to collect" badge on the Bookings tab is live from the start.
    loadWeek(TODAY);
})();
</script>
