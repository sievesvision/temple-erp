@php
    $evKey = $event->slug ?? $event->event_id;
    $cur = $temple['currency'] ?? 'AUD';
    $sym = $cur === 'AUD' ? '$' : $cur . ' ';
    $hasSessions = $sessions->isNotEmpty();
    $title = 'Sell tickets';
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('event-tickets.partials.admin-head')
    <title>Sell tickets · {{ $event->event_name }}</title>
    <style>
        body { background:#f1f5f9; }
        .sell-grid { display:grid; grid-template-columns:1fr 380px; gap:16px; }
        @media (max-width:991px) { .sell-grid { grid-template-columns:1fr; } }
        .tiles { display:grid; grid-template-columns:repeat(auto-fill, minmax(170px, 1fr)); gap:12px; }
        .tile { border:0; border-radius:14px; padding:16px 14px; text-align:left; color:#fff; min-height:110px; display:flex; flex-direction:column; justify-content:space-between; box-shadow:0 6px 16px rgba(0,0,0,.08); position:relative; }
        .tile:active { transform:scale(.98); }
        .tile .n { font-weight:800; font-size:1.05rem; line-height:1.2; }
        .tile .p { font-weight:800; font-size:1.2rem; }
        .tile .r { font-size:.75rem; opacity:.9; }
        .tile:disabled { opacity:.45; }
        .tile .cnt { position:absolute; top:8px; right:8px; background:#fff; color:#111; border-radius:999px; min-width:28px; height:28px; display:flex; align-items:center; justify-content:center; font-weight:800; }
        .session-chip { border:1.5px solid var(--line); background:#fff; border-radius:10px; padding:.55rem .9rem; font-weight:600; }
        .session-chip.active { border-color:var(--maroon); background:#fdf2f3; color:var(--maroon); }
        .cart-line { display:flex; align-items:center; gap:8px; padding:8px 0; border-bottom:1px solid #f1f1f1; }
        .cart-line .nm { flex:1; font-weight:600; }
        .qbtn { width:34px; height:34px; border-radius:8px; border:1px solid var(--line); background:#fff; font-weight:800; }
        .method-row { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
        .method-btn { border:2px solid var(--line); background:#fff; border-radius:10px; padding:12px; font-weight:700; }
        .method-btn.active { border-color:var(--maroon); background:#fdf2f3; color:var(--maroon); }
        .pay-btn { width:100%; padding:16px; font-size:1.15rem; font-weight:800; border-radius:12px; }
        .total-row { font-size:1.4rem; font-weight:800; }
        .toast-x { position:fixed; left:50%; bottom:24px; transform:translateX(-50%); background:#111827; color:#fff; padding:12px 18px; border-radius:10px; z-index:2000; display:none; font-weight:600; max-width:90vw; }
        .toast-x.err { background:#b91c1c; }
    </style>
</head>
<body>
@include('partials.test-banner')
@include('event-tickets.partials.admin-top')
<div class="container-xxl py-3">
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if(!$selling)
        <div class="alert alert-warning">Counter ticket sales are closed for this event (switched off or outside the sales dates). @if($canManage)<a href="{{ route('admin.events.tickets', $evKey) }}?tab=settings">Settings</a>@endif</div>
    @endif
    <div class="sell-grid">
        <div>
            @if($hasSessions)
            <div class="d-flex gap-2 flex-wrap mb-3" id="sessionChips">
                @foreach($sessions as $s)<button type="button" class="session-chip" data-session="{{ $s->id }}">{{ $s->name }}@if($s->starts_at) <span class="muted small">{{ $s->starts_at->format('D g:i A') }}</span>@endif</button>@endforeach
            </div>
            @endif
            <div class="tiles" id="tiles"></div>
            @if($recent->isNotEmpty())
            <div class="et-card mt-3"><div class="hd"><h2>My recent sales</h2></div><div class="bd p-0">
                <table class="et"><tbody>
                @foreach($recent as $o)
                    <tr><td class="mono">{{ $o->reference }}</td><td>{{ $o->created_at->format('g:i A') }}</td><td>{{ $o->items->map(fn ($i) => $i->quantity . '× ' . $i->ticket_name)->implode(', ') }}</td><td>{{ $o->payment_method }}</td><td class="text-end">{{ $sym }}{{ number_format($o->total_amount, 2) }}</td>
                        <td><span class="pill p-{{ $o->status }}">{{ $o->status }}</span></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('admin.events.tickets.print', [$evKey, $o->id]) }}"><i class="bi bi-printer"></i></a></td></tr>
                @endforeach
                </tbody></table>
            </div></div>
            @endif
        </div>
        <div>
            <div class="et-card"><div class="hd"><h2>Order</h2><button class="btn btn-sm btn-link text-danger" id="clearBtn">Clear</button></div><div class="bd">
                <div id="cartLines" class="muted">Tap a ticket to add it.</div>
                <div class="mt-3 d-flex gap-2">
                    <input class="form-control text-uppercase" id="promoInput" placeholder="Promo code" maxlength="40">
                    @if($settings->donation_addon)<input class="form-control" type="number" min="0" step="1" id="donationInput" placeholder="Donation {{ $sym }}">@endif
                </div>
                <div class="mt-3" id="sumBox" style="display:none;">
                    <div class="d-flex justify-content-between"><span>Tickets</span><span id="sSub"></span></div>
                    <div class="d-flex justify-content-between text-success" id="rDisc" style="display:none !important;"><span>Discount</span><span id="sDisc"></span></div>
                    <div class="d-flex justify-content-between" id="rDon" style="display:none !important;"><span>Donation</span><span id="sDon"></span></div>
                    <div class="d-flex justify-content-between total-row border-top mt-2 pt-2"><span>Total</span><span id="sTotal"></span></div>
                </div>
                <div class="alert alert-danger py-2 mt-2 mb-0" id="quoteErr" style="display:none;"></div>
                <div class="row g-2 mt-2">
                    <div class="col-12"><input class="form-control" id="custName" placeholder="Customer name (optional)" maxlength="255"></div>
                    <div class="col-6"><input class="form-control" id="custMobile" placeholder="Mobile" maxlength="30"></div>
                    <div class="col-6"><input class="form-control" type="email" id="custEmail" placeholder="Email for e-tickets" maxlength="255"></div>
                </div>
                <div class="method-row mt-3" id="methodRow">
                    @foreach($methods as $m)
                        <button type="button" class="method-btn" data-method="{{ $m }}"><i class="bi {{ $m === 'Cash' ? 'bi-cash-stack' : 'bi-credit-card' }}"></i> {{ $m === 'EFT Terminal' ? 'Card' : $m }}</button>
                    @endforeach
                </div>
                @if(in_array('EFT Terminal', $methods, true))
                <div class="mt-2 small muted" id="terminalRow">Terminal:
                    <select class="form-select form-select-sm d-inline-block w-auto" id="terminalSelect">
                        @forelse($eftTerminals as $t)<option value="{{ $t['id'] }}" @selected($t['is_default'])>{{ $t['label'] }}</option>@empty<option value="">No paired terminal</option>@endforelse
                    </select>
                </div>
                @endif
                <button class="btn btn-maroon pay-btn mt-3" id="payBtn" disabled>Pay</button>
            </div></div>
        </div>
    </div>
</div>
<div class="toast-x" id="toast"></div>
@include('event-tickets.partials.eft-modal')

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/sci-action-framework.js') }}?v={{ @filemtime(public_path('js/sci-action-framework.js')) }}"></script>
<script>
(function () {
    const OFFERS = @json($offers);
    const HAS_SESSIONS = @json($hasSessions);
    const EVENT_ID = @json($event->event_id);
    const CSRF = @json(csrf_token());
    const SYM = @json($sym);
    const CURRENCY_CODE = @json($cur);
    const QUOTE_URL = {!! json_encode(route('admin.events.tickets.counter.quote', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const CASH_URL = {!! json_encode(route('admin.events.tickets.counter.cash', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const PRINT_BASE = @json(url('/admin/events/' . $evKey . '/tickets/orders'));
    const EFT_START = @json(route('admin.eft.charge.start'));
    const EFT_STATUS = @json(url('/admin/eft/charge/status'));
    const EFT_CANCEL = @json(url('/admin/eft/charge/cancel'));
    const EFT_KEY = @json(url('/admin/eft/charge/sendkey'));
    const TERMINALS = @json($eftTerminals);
    const SELLING = @json($selling);
    const PALETTE = ['#6B0F1A', '#1D4ED8', '#047857', '#B45309', '#7C3AED', '#BE185D', '#0E7490', '#4D7C0F'];

    let session = HAS_SESSIONS ? null : '0';
    let cart = {};
    let method = document.querySelector('.method-btn') ? document.querySelector('.method-btn').dataset.method : null;
    let lastQuote = null;
    const money = function (v) { return SYM + Number(v).toFixed(2); };
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); };
    const toastEl = document.getElementById('toast');
    let toastTimer;
    function toast(msg, err) { toastEl.textContent = msg; toastEl.className = 'toast-x' + (err ? ' err' : ''); toastEl.style.display = 'block'; clearTimeout(toastTimer); toastTimer = setTimeout(function () { toastEl.style.display = 'none'; }, 3200); }
    function offer() { return session === null ? [] : (OFFERS[session] || []); }
    function find(id) { return offer().find(function (t) { return String(t.id) === String(id); }); }

    function renderTiles() {
        const tiles = document.getElementById('tiles');
        if (session === null) { tiles.innerHTML = '<div class="muted">Choose a session.</div>'; return; }
        const list = offer();
        if (!list.length) { tiles.innerHTML = '<div class="muted">No ticket types on sale.</div>'; return; }
        tiles.innerHTML = list.map(function (t, i) {
            const out = t.remaining === 0 || !SELLING;
            return '<button type="button" class="tile" data-id="' + t.id + '" style="background:' + (t.color || PALETTE[i % PALETTE.length]) + '"' + (out ? ' disabled' : '') + '>'
                + (cart[t.id] ? '<span class="cnt">' + cart[t.id] + '</span>' : '')
                + '<div class="n">' + esc(t.name) + (t.hidden ? ' <i class="bi bi-lock-fill"></i>' : '') + '</div>'
                + '<div><div class="p">' + (t.price > 0 ? money(t.price) : 'Free') + '</div><div class="r">' + (t.seats > 1 ? 'Admits ' + t.seats + ' · ' : (t.seats === 0 ? 'Add-on · ' : '')) + (t.remaining == null ? '' : (t.remaining === 0 ? 'Sold out' : t.remaining + ' left')) + '</div></div></button>';
        }).join('');
    }
    function renderCart() {
        const box = document.getElementById('cartLines');
        const ids = Object.keys(cart).filter(function (k) { return cart[k] > 0; });
        if (!ids.length) { box.innerHTML = '<span class="muted">Tap a ticket to add it.</span>'; return; }
        box.innerHTML = ids.map(function (id) {
            const t = find(id);
            return '<div class="cart-line"><span class="nm">' + esc(t ? t.name : id) + '</span><button class="qbtn" data-q="-1" data-id="' + id + '">−</button><strong style="min-width:22px;text-align:center;">' + cart[id] + '</strong><button class="qbtn" data-q="1" data-id="' + id + '">+</button><span style="min-width:74px;text-align:right;">' + money((t ? t.price : 0) * cart[id]) + '</span></div>';
        }).join('');
    }
    function payload() {
        const don = document.getElementById('donationInput');
        return { session_id: HAS_SESSIONS ? session : null, cart: cart, promo_code: document.getElementById('promoInput').value.trim(), donation: don ? (parseFloat(don.value) || 0) : 0 };
    }
    let qt;
    function quote() { clearTimeout(qt); qt = setTimeout(doQuote, 200); }
    function doQuote() {
        const payBtn = document.getElementById('payBtn');
        const err = document.getElementById('quoteErr');
        lastQuote = null;
        if (!Object.keys(cart).some(function (k) { return cart[k] > 0; })) { document.getElementById('sumBox').style.display = 'none'; err.style.display = 'none'; payBtn.disabled = true; payBtn.textContent = 'Pay'; return; }
        const body = new URLSearchParams(); body.set('cart_json', JSON.stringify(payload()));
        fetch(QUOTE_URL, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
            .then(function (r) { return r.json(); })
            .then(function (q) {
                if (!q.ok) { err.textContent = q.message; err.style.display = ''; payBtn.disabled = true; document.getElementById('sumBox').style.display = 'none'; return; }
                lastQuote = q; err.style.display = 'none';
                document.getElementById('sumBox').style.display = '';
                document.getElementById('sSub').textContent = money(q.subtotal);
                document.getElementById('rDisc').style.setProperty('display', q.discount > 0 ? 'flex' : 'none', 'important');
                document.getElementById('sDisc').textContent = '− ' + money(q.discount);
                document.getElementById('rDon').style.setProperty('display', q.donation > 0 ? 'flex' : 'none', 'important');
                document.getElementById('sDon').textContent = money(q.donation);
                document.getElementById('sTotal').textContent = money(q.total);
                payBtn.disabled = !SELLING || !method || (q.total <= 0 && method !== 'Cash');
                payBtn.textContent = q.total > 0 ? 'Take ' + money(q.total) + (method === 'EFT Terminal' ? ' by card' : ' cash') : 'Issue free tickets';
            });
    }
    function changed() { renderTiles(); renderCart(); quote(); }
    function reset() {
        cart = {}; ['custName', 'custMobile', 'custEmail', 'promoInput'].forEach(function (id) { document.getElementById(id).value = ''; });
        const don = document.getElementById('donationInput'); if (don) { don.value = ''; }
        changed();
    }

    document.getElementById('tiles').addEventListener('click', function (e) {
        const tile = e.target.closest('.tile'); if (!tile || tile.disabled) { return; }
        const t = find(tile.dataset.id);
        const next = (cart[t.id] || 0) + 1;
        if (t.remaining != null && next > t.remaining) { toast('Only ' + t.remaining + ' left.', true); return; }
        cart[t.id] = next; changed();
    });
    document.getElementById('cartLines').addEventListener('click', function (e) {
        const b = e.target.closest('[data-q]'); if (!b) { return; }
        cart[b.dataset.id] = Math.max(0, (cart[b.dataset.id] || 0) + parseInt(b.dataset.q, 10));
        if (!cart[b.dataset.id]) { delete cart[b.dataset.id]; }
        changed();
    });
    document.getElementById('clearBtn').addEventListener('click', reset);
    document.getElementById('promoInput').addEventListener('input', quote);
    const donEl = document.getElementById('donationInput'); if (donEl) { donEl.addEventListener('input', quote); }
    document.querySelectorAll('.session-chip').forEach(function (c) {
        c.addEventListener('click', function () {
            document.querySelectorAll('.session-chip').forEach(function (x) { x.classList.remove('active'); });
            c.classList.add('active'); session = c.dataset.session; cart = {}; changed();
        });
    });
    document.querySelectorAll('.method-btn').forEach(function (b) {
        if (b.dataset.method === method) { b.classList.add('active'); }
        b.addEventListener('click', function () {
            document.querySelectorAll('.method-btn').forEach(function (x) { x.classList.remove('active'); });
            b.classList.add('active'); method = b.dataset.method; quote();
        });
    });

    function newRef() { return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : (Date.now() + '-' + Math.random().toString(36).slice(2)); }
    function done(orderId, reference) {
        toast('Sold — ' + reference + '. Printing tickets…');
        window.open(PRINT_BASE + '/' + orderId + '/print?auto=1', '_blank');
        reset();
    }

    // ---------- Card payment window (shared markup, see partials/eft-modal) ----------
    const overlay = document.getElementById('eftModalOverlay');
    const amountEl = document.getElementById('eftModalAmount');
    const statusBox = document.getElementById('eftModalStatusBox');
    const line1 = document.getElementById('eftModalStatusLine1');
    const line2 = document.getElementById('eftModalStatusLine2');
    const cancelBtn = document.getElementById('eftModalCancelBtn');
    const keyBtns = { ok: document.getElementById('eftModalKeyOk'), yes: document.getElementById('eftModalKeyYes'), no: document.getElementById('eftModalKeyNo'), authorise: document.getElementById('eftModalKeyAuthorise') };
    let provider = null, linklySession = null, pollStop = false;
    function setStatus(lines, state) { statusBox.classList.remove('pending', 'success', 'error'); statusBox.classList.add(state); line1.textContent = lines[0] || ''; line2.textContent = lines[1] || ''; }
    function showModal(amount) {
        amountEl.textContent = CURRENCY_CODE + ' ' + Number(amount).toFixed(2);
        setStatus(['Starting…'], 'pending');
        document.getElementById('eftModalActionFramework').hidden = true;
        document.getElementById('eftModalOverride').hidden = true;
        cancelBtn.hidden = false; cancelBtn.textContent = 'Cancel Payment';
        overlay.classList.add('active');
    }
    function hideModal() { overlay.classList.remove('active'); provider = null; linklySession = null; setKeys(null); }
    function setKeys(controls, sid) {
        let any = false;
        Object.keys(keyBtns).forEach(function (k) {
            const show = !!(controls && controls[k]); keyBtns[k].hidden = !show; if (show) { any = true; }
            keyBtns[k].onclick = show ? function () { fetch(EFT_KEY + '/' + encodeURIComponent(sid) + '?event_id=' + EVENT_ID, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'key=' + k + '&event_id=' + EVENT_ID }); } : null;
        });
        document.getElementById('eftModalKeys').classList.toggle('active', any);
    }
    const sciFlow = window.SciActionFramework ? SciActionFramework.createFlow({
        startUrl: @json(route('admin.cba-sci.charge.start')),
        statusUrlBase: @json(url('/admin/cba-sci/charge/status')),
        actionUrlBase: @json(url('/admin/cba-sci/charge/action')),
        cancelUrlBase: @json(url('/admin/cba-sci/charge/cancel')),
        overrideUrlBase: @json(url('/admin/cba-sci/charge/override')),
        thermalPrintUrl: @json(route('admin.thermal-print.receipt')),
        csrfToken: CSRF, currencyCode: CURRENCY_CODE, eventId: EVENT_ID, attemptStorageKey: 'sciEventTicketAttempt',
        el: { overlay: overlay, amount: amountEl, statusBox: statusBox, statusLine1: line1, statusLine2: line2,
            actionContainer: document.getElementById('eftModalActionFramework'), cancelBtn: cancelBtn,
            overrideBox: document.getElementById('eftModalOverride'), overrideYesBtn: document.getElementById('eftModalOverrideYes'),
            overrideNoBtn: document.getElementById('eftModalOverrideNo'), overrideKeepWaitingBtn: document.getElementById('eftModalOverrideKeepWaiting'),
            overrideQuestion: document.getElementById('eftModalOverrideQuestion'), overrideSaving: document.getElementById('eftModalOverrideSaving'),
            countdown: document.getElementById('eftModalCountdown'), headerTitleError: document.getElementById('eftModalHeaderTitleError') },
        buildStartBody: function (attempt) { return { record_type: 'event_ticket_order', cart_json: attempt.cartJson }; },
        onToast: function (m, e) { toast(m, e); },
        onApproved: function (orderId) { provider = null; payBtn.disabled = false; window.open(PRINT_BASE + '/' + orderId + '/print?auto=1', '_blank'); toast('Card approved — printing tickets…'); reset(); },
        onDeclined: function () { provider = null; payBtn.disabled = false; },
        onUnresolved: function () { provider = null; payBtn.disabled = false; },
        onLocalCancel: function () { provider = null; payBtn.disabled = false; toast('Sale cancelled.', true); },
    }) : null;

    cancelBtn.addEventListener('click', function () {
        if (provider !== 'linkly') { return; }
        if (!linklySession) { pollStop = true; hideModal(); payBtn.disabled = false; return; }
        cancelBtn.disabled = true; setStatus(['Cancelling…'], 'pending');
        fetch(EFT_CANCEL + '/' + encodeURIComponent(linklySession) + '?event_id=' + EVENT_ID, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { cancelBtn.disabled = false; if (d.success) { pollStop = true; hideModal(); payBtn.disabled = false; toast('Cancelled on the terminal.'); } else { toast(d.message || 'Could not cancel — wait for the result.', true); } })
            .catch(function () { cancelBtn.disabled = false; });
    });
    function poll(sid, startedAt) {
        if (pollStop) { return; }
        if (Date.now() - startedAt > 90000) { setStatus(['No response from the terminal yet', 'Check the terminal before trying again'], 'error'); payBtn.disabled = false; setTimeout(hideModal, 3000); return; }
        fetch(EFT_STATUS + '/' + encodeURIComponent(sid) + '?event_id=' + EVENT_ID, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (pollStop) { return; }
                if (d.display && d.display.length) { setStatus(d.display, 'pending'); }
                setKeys(d.done ? null : d.controls, sid);
                if (!d.done) { setTimeout(function () { poll(sid, startedAt); }, 1200); return; }
                payBtn.disabled = false;
                if (d.success && d.donation_id) {
                    setStatus(['PAYMENT APPROVED', d.auth_code ? 'Auth ' + d.auth_code : ''], 'success');
                    setTimeout(function () { hideModal(); window.open(PRINT_BASE + '/' + d.donation_id + '/print?auto=1', '_blank'); toast('Card approved — printing tickets…'); reset(); }, 1200);
                } else if (d.success) {
                    setStatus(['PAYMENT APPROVED', 'Booking could not be saved — call a coordinator'], 'error');
                } else {
                    setStatus([d.payment_status === 'unknown' ? 'RESULT UNKNOWN' : 'PAYMENT DECLINED', d.message || ''], 'error');
                    setTimeout(hideModal, 2600);
                }
            })
            .catch(function () { setTimeout(function () { poll(sid, startedAt); }, 2500); });
    }

    const payBtn = document.getElementById('payBtn');
    payBtn.addEventListener('click', function () {
        if (!lastQuote) { return; }
        const cartJson = JSON.stringify(payload());
        const name = document.getElementById('custName').value.trim();
        const mobile = document.getElementById('custMobile').value.trim();
        const email = document.getElementById('custEmail').value.trim();
        payBtn.disabled = true;
        if (method === 'EFT Terminal' && lastQuote.total > 0) {
            const sel = document.getElementById('terminalSelect');
            const term = TERMINALS.find(function (t) { return sel && String(t.id) === String(sel.value); });
            if (!term) { toast('No paired EFTPOS terminal.', true); payBtn.disabled = false; return; }
            if (term.provider === 'cba_sci' && sciFlow) {
                provider = 'cba_sci';
                sciFlow.start(payBtn, { clientRef: newRef(), amount: lastQuote.total, name: name || 'Customer', email: email, mobile: mobile, cartJson: cartJson, terminalId: term.id });
                return;
            }
            provider = 'linkly'; pollStop = false; linklySession = null;
            showModal(lastQuote.total);
            const b = new URLSearchParams();
            b.set('record_type', 'event_ticket_order'); b.set('event_id', EVENT_ID); b.set('amount', lastQuote.total.toFixed(2));
            b.set('client_ref', newRef()); b.set('donor_name', name || 'Customer'); b.set('email', email); b.set('mobile', mobile);
            b.set('cart_json', cartJson); b.set('terminal_id', term.id);
            fetch(EFT_START, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: b.toString() })
                .then(function (r) { return r.json().then(function (d) { return { s: r.status, d: d }; }); })
                .then(function (res) {
                    if (!(res.s < 300 && res.d.success)) { hideModal(); payBtn.disabled = false; toast(res.d.message || 'Could not start the terminal.', true); return; }
                    linklySession = res.d.session_id; poll(res.d.session_id, Date.now());
                })
                .catch(function () { hideModal(); payBtn.disabled = false; toast('Could not reach the terminal.', true); });
            return;
        }
        const b = new URLSearchParams();
        b.set('cart_json', cartJson); b.set('customer_name', name); b.set('mobile', mobile); b.set('email', email); b.set('client_ref', newRef());
        fetch(CASH_URL, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: b.toString() })
            .then(function (r) { return r.json(); })
            .then(function (d) { payBtn.disabled = false; if (d.success) { done(d.order_id, d.reference); } else { toast(d.message || (d.errors ? Object.values(d.errors)[0][0] : 'Could not save.'), true); } })
            .catch(function () { payBtn.disabled = false; toast('Network error — check before trying again.', true); });
    });

    changed();
})();
</script>
</body>
</html>
