@php
    $evKey = $event->slug ?? $event->event_id;
    $cur = $temple['currency'] ?? 'AUD';
    $sym = $cur === 'AUD' ? '$' : $cur . ' ';
    $hasSessions = $sessions->isNotEmpty();
@endphp
@extends('event-tickets.layouts.pos', ['posActive' => $view, 'posView' => $view, 'posLocalViews' => true])
@section('title', 'Tickets')

@push('styles')
    <style>
        .tk-sessions { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .tk-session { border: 1.5px solid var(--border); background: var(--white); border-radius: 10px; padding: 10px 16px; font-weight: 600; color: var(--text-primary); }
        .tk-session small { color: var(--text-secondary); font-weight: 500; margin-left: 4px; }
        .tk-session.active { border-color: var(--maroon); background: rgba(var(--primary-rgb),0.07); color: var(--maroon); }
        .tk-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
        .tk-tile { position: relative; display: flex; flex-direction: column; justify-content: space-between; gap: 10px; min-height: 112px; padding: 14px 16px 14px 20px; text-align: left;
            border: 1.5px solid var(--border); border-radius: 12px; background: var(--white); color: var(--text-primary); box-shadow: 0 1px 2px rgba(15,23,42,0.05); overflow: hidden; }
        .tk-tile::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 6px; background: var(--tk-color, var(--maroon)); }
        .tk-tile:hover { border-color: rgba(var(--primary-rgb),0.45); }
        .tk-tile:active { transform: scale(0.98); }
        .tk-tile.in-cart { border-color: var(--maroon); box-shadow: 0 0 0 2px rgba(var(--primary-rgb),0.15); }
        .tk-tile:disabled { opacity: 0.45; }
        .tk-tile .tk-name { font-weight: 700; font-size: 1.02rem; line-height: 1.25; padding-right: 30px; }
        .tk-tile .tk-price { font-weight: 800; font-size: 1.45rem; color: var(--maroon); line-height: 1; }
        .tk-tile .tk-meta { font-size: 0.78rem; color: var(--text-secondary); margin-top: 4px; }
        .tk-tile .tk-count { position: absolute; top: 10px; right: 10px; min-width: 30px; height: 30px; padding: 0 8px; border-radius: 99px; background: var(--maroon); color: #fff; font-weight: 800; display: flex; align-items: center; justify-content: center; }
        .tk-empty { color: var(--text-secondary); padding: 18px 0; }
        .tk-lines { display: flex; flex-direction: column; }
        .tk-line { display: flex; align-items: center; gap: 8px; padding: 9px 0; border-bottom: 1px solid var(--shade); }
        .tk-line .tk-line-name { flex: 1; font-weight: 600; min-width: 0; }
        .tk-q { width: 36px; height: 36px; border-radius: 9px; border: 1.5px solid var(--border); background: var(--white); font-weight: 800; color: var(--text-primary); }
        .tk-line .tk-line-qty { min-width: 24px; text-align: center; font-weight: 800; }
        .tk-line .tk-line-amt { min-width: 78px; text-align: right; font-weight: 600; }
        .tk-sum-row { display: flex; justify-content: space-between; padding: 3px 0; color: var(--text-secondary); }
        .tk-sum-row b { color: var(--text-primary); font-weight: 600; }
        .tk-extras { display: flex; gap: 8px; margin-top: 12px; }
        .tk-extras input { height: 46px; border: 1.5px solid var(--border); border-radius: 10px; padding: 0 12px; min-width: 0; flex: 1; background: var(--white); }
        .tk-err { margin-top: 10px; padding: 10px 12px; border-radius: 10px; background: #FEF2F2; color: #B91C1C; font-weight: 600; font-size: 0.9rem; }
        .tk-closed { margin: 0 0 14px; padding: 12px 16px; border-radius: 10px; background: var(--banner-bg); border: 1px solid var(--banner-border); color: var(--banner-text); font-weight: 600; }
        .tk-terminal { display: flex; align-items: center; gap: 8px; margin-top: 10px; font-size: 0.88rem; color: var(--text-secondary); }
        .tk-terminal select { width: auto; flex: 1; }
        .tk-recent-view, .tk-checkin-view { display: none; }
        body[data-pos-view="recent"] .tk-recent-view, body[data-pos-view="checkin"] .tk-checkin-view { display: block; }
        body[data-pos-view="recent"] #posEntryView, body[data-pos-view="checkin"] #posEntryView { display: none; }
        .tk-recent-table { width: 100%; border-collapse: collapse; }
        .tk-recent-table td, .tk-recent-table th { padding: 10px 12px; border-bottom: 1px solid var(--shade); vertical-align: middle; }
        .tk-recent-table th { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--text-secondary); }
        .tk-pill { display: inline-block; padding: 2px 10px; border-radius: 99px; font-size: 0.78rem; font-weight: 700; background: var(--shade); }
        .tk-pill.Paid { background: #DCFCE7; color: #166534; }
        .tk-pill.Cancelled, .tk-pill.Refunded { background: #FEE2E2; color: #991B1B; }

        /* Check-in */
        .ci-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; }
        @media (max-width: 899px) { .ci-grid { grid-template-columns: 1fr; } }
        .ci-cam { position: relative; background: #0F172A; border-radius: 12px; overflow: hidden; aspect-ratio: 4/3; display: flex; align-items: center; justify-content: center; }
        .ci-cam video { width: 100%; height: 100%; object-fit: cover; }
        .ci-cam .frame { position: absolute; inset: 18%; border: 3px solid rgba(255,255,255,.85); border-radius: 14px; pointer-events: none; }
        .ci-cam .hint { color: #CBD5E1; position: absolute; text-align: center; padding: 20px; }
        .ci-code { display: flex; gap: 8px; margin-top: 12px; }
        .ci-code input { flex: 1; min-width: 0; height: 52px; font-size: 1.05rem; border: 1.5px solid var(--border); border-radius: 10px; padding: 0 14px; background: var(--white); }
        .ci-code input:focus { outline: none; border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .12); }
        .ci-btn { height: 52px; padding: 0 18px; border-radius: 10px; border: 0; background: var(--maroon); color: #fff; font-weight: 700; }
        .ci-btn.alt { background: var(--white); color: var(--text-primary); border: 1.5px solid var(--border); }
        .ci-result { border-radius: 14px; padding: 20px; color: #fff; min-height: 220px; }
        .ci-result.r-ok { background: #15803D; } .ci-result.r-warn { background: #B45309; } .ci-result.r-bad { background: #B91C1C; } .ci-result.r-idle { background: var(--maroon-dark); }
        .ci-result.r-list { background: var(--white); color: var(--text-primary); border: 1px solid var(--border); }
        .ci-result .big { font-size: 1.7rem; font-weight: 800; line-height: 1.2; }
        .ci-result .sub { font-size: 1rem; opacity: .95; margin-top: 4px; }
        .ci-seat { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--shade); }
        .ci-seat .nm { flex: 1; } .ci-seat .nm small { display: block; color: var(--text-secondary); }
        .ci-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
    </style>
@endpush

@section('content')
        <div id="posEntryView">
        <div class="pos-grid">
            <div class="pos-col-left">
                <div class="pos-page-head">
                    <h2>Sell tickets</h2>
                    <button type="button" class="pos-page-clear" id="clearBtn" title="Clear"><i class="bi bi-arrow-counterclockwise"></i><span>Clear</span></button>
                </div>
                @if(session('error'))<div class="tk-closed">{{ session('error') }}</div>@endif
                @if(!$settings->exists || !$settings->enabled)
                    <div class="tk-closed"><i class="bi bi-lock me-1"></i>Tickets are switched off for this event. Set up your ticket types and design, then switch tickets on in Settings.@if($canManage) <a href="{{ route('admin.events.tickets', $evKey) }}?tab=settings">Open settings</a>@endif</div>
                @elseif(!$selling)
                    <div class="tk-closed"><i class="bi bi-lock me-1"></i>Counter ticket sales are closed for this event (switched off or outside the sales dates).@if($canManage) <a href="{{ route('admin.events.tickets', $evKey) }}?tab=settings">Settings</a>@endif</div>
                @endif
                <div class="pos-card pos-entry-card">
                    <section class="pos-section" aria-label="Tickets">
                        <div class="pos-card-title"><span class="pos-card-title-text">Tickets</span></div>
                        <div class="pos-card-subtitle">Tap a ticket to add it to the order</div>
                        @if($hasSessions)
                        <div class="tk-sessions" id="sessionChips">
                            @foreach($sessions as $s)<button type="button" class="tk-session session-chip" data-session="{{ $s->id }}">{{ $s->name }}@if($s->starts_at)<small>{{ $s->starts_at->format('D g:i A') }}</small>@endif</button>@endforeach
                        </div>
                        @endif
                        <div class="tk-tiles" id="tiles"></div>
                    </section>
                    <section class="pos-section" aria-label="Customer details">
                        <div class="pos-card-title"><span class="pos-card-title-text">Customer details</span></div>
                        <div class="pos-card-subtitle">Optional: add an email to send the e-tickets</div>
                        <div class="pos-row">
                            <div class="pos-field-box">
                                <i class="bi bi-person pos-field-icon"></i>
                                <div class="pos-field-stack">
                                    <span class="pos-field-inline-label">Name (optional)</span>
                                    <input type="text" id="custName" placeholder="Customer name" autocomplete="off" maxlength="255" class="pos-field-inline-input">
                                </div>
                            </div>
                        </div>
                        <div class="pos-row two-col">
                            <div class="pos-field-box">
                                <i class="bi bi-envelope pos-field-icon"></i>
                                <div class="pos-field-stack">
                                    <span class="pos-field-inline-label">Email for e-tickets</span>
                                    <input type="email" id="custEmail" placeholder="example@email.com" autocomplete="off" maxlength="255" class="pos-field-inline-input">
                                </div>
                            </div>
                            <div class="pos-field-box">
                                <i class="bi bi-phone pos-field-icon"></i>
                                <div class="pos-field-stack">
                                    <span class="pos-field-inline-label">Mobile</span>
                                    <input type="text" id="custMobile" placeholder="04XX XXX XXX" autocomplete="off" maxlength="30" class="pos-field-inline-input">
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <div class="pos-side">
                <div class="pos-summary-card">
                    <div class="pos-summary-label">Order summary</div>
                    <div class="pos-summary-total-center">
                        <span class="pos-summary-total-value" id="sTotal">{{ $sym }}0.00</span>
                    </div>
                    <div class="tk-lines" id="cartLines"><div class="tk-empty">No tickets yet.</div></div>
                    <div id="sumBox" style="display:none;" class="mt-2">
                        <div class="tk-sum-row"><span>Tickets</span><b id="sSub"></b></div>
                        <div class="tk-sum-row text-success" id="rDisc" style="display:none !important;"><span>Discount</span><b id="sDisc"></b></div>
                        <div class="tk-sum-row" id="rDon" style="display:none !important;"><span>Donation</span><b id="sDon"></b></div>
                    </div>
                    <div class="tk-extras">
                        <input class="text-uppercase" id="promoInput" placeholder="Promo code" maxlength="40" autocomplete="off">
                        @if($settings->donation_addon)<input type="number" min="0" step="1" id="donationInput" placeholder="Donation {{ $sym }}">@endif
                    </div>
                    <div class="tk-err" id="quoteErr" style="display:none;"></div>
                </div>
                <section class="pos-section pos-method-section pos-method-card" aria-label="Payment method">
                    <div class="pos-card-title"><span class="pos-card-title-text">Payment method</span></div>
                    <div class="pos-method-container"><div class="pos-method-row" id="methodRow">
                        @foreach($methods as $m)
                            <button type="button" class="pos-method-btn method-btn" data-method="{{ $m }}"><span class="pos-method-icon-badge"><i class="bi {{ $m === 'Cash' ? 'bi-cash-stack' : 'bi-credit-card-2-front' }}"></i></span><span class="pos-method-text"><span class="pos-method-name">{{ $m === 'EFT Terminal' ? 'Card' : $m }}</span><span class="pos-method-sub">{{ $m === 'EFT Terminal' ? 'EFTPOS terminal' : 'Paid now' }}</span></span></button>
                        @endforeach
                    </div></div>
                    @if(in_array('EFT Terminal', $methods, true))
                    <div class="tk-terminal" id="terminalRow"><i class="bi bi-credit-card-2-front"></i>Terminal
                        <select class="form-select form-select-sm" id="terminalSelect">
                            @forelse($eftTerminals as $t)<option value="{{ $t['id'] }}" @selected($t['is_default'])>{{ $t['label'] }}</option>@empty<option value="">No paired terminal</option>@endforelse
                        </select>
                    </div>
                    @endif
                </section>
                <div class="pos-actions-row">
                    <button type="button" class="pos-save-btn" id="payBtn" disabled><i class="bi bi-check-circle-fill"></i><span id="payLabel">Add tickets</span></button>
                </div>
            </div>
        </div>
        </div>

        <div class="tk-recent-view">
            <div class="pos-panel">
                <div class="pos-panel-head"><div class="pos-pending-title"><h2>My recent sales</h2><p>Your last 15 counter sales for this event. Tap the printer to reprint.</p></div></div>
                @if($recent->isEmpty())
                    <div class="tk-empty">No sales yet.</div>
                @else
                <div class="table-responsive"><table class="tk-recent-table">
                    <thead><tr><th>Booking</th><th>Time</th><th>Tickets</th><th>Paid by</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach($recent as $o)
                        <tr><td class="fw-bold">{{ $o->reference }}</td><td>{{ $o->created_at->format('D g:i A') }}</td><td>{{ $o->items->map(fn ($i) => $i->quantity . ' × ' . $i->ticket_name)->implode(', ') }}</td><td>{{ $o->payment_method === 'EFT Terminal' ? 'Card' : $o->payment_method }}</td><td class="text-end">{{ $sym }}{{ number_format($o->total_amount, 2) }}</td>
                            <td><span class="tk-pill {{ $o->status }}">{{ $o->status }}</span></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('admin.events.tickets.print', [$evKey, $o->id]) }}" title="Print"><i class="bi bi-printer"></i></a></td></tr>
                    @endforeach
                    </tbody>
                </table></div>
                @endif
            </div>
        </div>

        <div class="tk-checkin-view">
            <div class="tk-head">
                <div><h2>Check-in</h2><div class="tk-head-sub">Scan a QR code, or type a ticket number, booking reference or name.</div></div>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    @if($hasSessions)
                    <select class="form-select" id="ciSession" style="width:auto;"><option value="">Any session</option>@foreach($sessions as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                    @endif
                    <a class="btn btn-outline-secondary" target="_blank" href="{{ route('admin.events.tickets.doorList', $evKey) }}"><i class="bi bi-printer"></i> Door list</a>
                </div>
            </div>
            <div class="ci-stats">
                <div class="kpi"><div class="l">Checked in</div><div class="v" id="ciIn">—</div><div class="bar"><span id="ciBar" style="width:0%;background:#16a34a;"></span></div></div>
                <div class="kpi"><div class="l">Tickets sold (people)</div><div class="v" id="ciSold">—</div></div>
            </div>
            <div class="ci-grid">
                <div class="pos-card" style="padding:16px;">
                    <div class="ci-cam"><div class="hint" id="ciHint"><i class="bi bi-camera" style="font-size:2rem;"></i><br>Tap "Start camera" to scan QR codes</div><video id="ciVideo" playsinline muted hidden></video><div class="frame" id="ciFrame" hidden></div></div>
                    <button type="button" class="ci-btn w-100 mt-2" id="ciCamBtn"><i class="bi bi-camera-video"></i> Start camera</button>
                    <form id="ciForm" class="ci-code" autocomplete="off">
                        <input id="ciCode" placeholder="Ticket number, booking, name or scan…">
                        <button class="ci-btn alt">Find</button>
                    </form>
                    <div class="help mt-2">A USB or Bluetooth barcode scanner works too: scan into this box. A person's QR code checks them in straight away. A paper-book ticket or booking reference shows everyone on it.</div>
                </div>
                <div><div class="ci-result r-idle" id="ciResult"><div class="big">Ready</div><div class="sub">Scan a ticket or type a number.</div></div></div>
            </div>
        </div>
@endsection

@push('scripts')
@include('event-tickets.partials.eft-modal', ['withStyles' => false])
<script src="{{ asset('js/sci-action-framework.js') }}?v={{ @filemtime(public_path('js/sci-action-framework.js')) }}"></script>
<script src="{{ asset('vendor/jsqr/jsQR.js') }}"></script>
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
    const payLabel = document.getElementById('payLabel');

    let session = HAS_SESSIONS ? null : '0';
    let cart = {};
    let method = document.querySelector('.method-btn') ? document.querySelector('.method-btn').dataset.method : null;
    let lastQuote = null;
    const money = function (v) { return SYM + Number(v).toFixed(2); };
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); };
    function toast(msg, err) { window.tkToast(msg, err); }
    function offer() { return session === null ? [] : (OFFERS[session] || []); }
    function find(id) { return offer().find(function (t) { return String(t.id) === String(id); }); }

    function renderTiles() {
        const tiles = document.getElementById('tiles');
        if (session === null) { tiles.innerHTML = '<div class="tk-empty">Choose a session above.</div>'; return; }
        const list = offer();
        if (!list.length) { tiles.innerHTML = '<div class="tk-empty">No ticket types on sale.</div>'; return; }
        tiles.innerHTML = list.map(function (t, i) {
            const out = t.remaining === 0 || !SELLING;
            const meta = (t.seats > 1 ? 'Admits ' + t.seats : (t.seats === 0 ? 'Add-on' : '')) ;
            const left = t.remaining == null ? '' : (t.remaining === 0 ? 'Sold out' : t.remaining + ' left');
            return '<button type="button" class="tk-tile' + (cart[t.id] ? ' in-cart' : '') + '" data-id="' + t.id + '" style="--tk-color:' + esc(t.color || PALETTE[i % PALETTE.length]) + '"' + (out ? ' disabled' : '') + '>'
                + (cart[t.id] ? '<span class="tk-count">' + cart[t.id] + '</span>' : '')
                + '<div class="tk-name">' + esc(t.name) + (t.hidden ? ' <i class="bi bi-lock-fill"></i>' : '') + '</div>'
                + '<div><div class="tk-price">' + (t.price > 0 ? money(t.price) : 'Free') + '</div><div class="tk-meta">' + [meta, left].filter(Boolean).join(' · ') + '</div></div></button>';
        }).join('');
    }
    function renderCart() {
        const box = document.getElementById('cartLines');
        const ids = Object.keys(cart).filter(function (k) { return cart[k] > 0; });
        if (!ids.length) { box.innerHTML = '<div class="tk-empty">No tickets yet.</div>'; return; }
        box.innerHTML = ids.map(function (id) {
            const t = find(id);
            return '<div class="tk-line"><span class="tk-line-name">' + esc(t ? t.name : id) + '</span><button type="button" class="tk-q" data-q="-1" data-id="' + id + '">−</button><span class="tk-line-qty">' + cart[id] + '</span><button type="button" class="tk-q" data-q="1" data-id="' + id + '">+</button><span class="tk-line-amt">' + money((t ? t.price : 0) * cart[id]) + '</span></div>';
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
        if (!Object.keys(cart).some(function (k) { return cart[k] > 0; })) { document.getElementById('sumBox').style.display = 'none'; err.style.display = 'none'; payBtn.disabled = true; payLabel.textContent = 'Add tickets'; document.getElementById('sTotal').textContent = money(0); return; }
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
                payLabel.textContent = q.total > 0 ? 'Take ' + money(q.total) + (method === 'EFT Terminal' ? ' by card' : ' cash') : 'Issue free tickets';
            });
    }
    function changed() { renderTiles(); renderCart(); quote(); }
    function reset() {
        cart = {}; ['custName', 'custMobile', 'custEmail', 'promoInput'].forEach(function (id) { document.getElementById(id).value = ''; });
        const don = document.getElementById('donationInput'); if (don) { don.value = ''; }
        changed();
    }

    document.getElementById('tiles').addEventListener('click', function (e) {
        const tile = e.target.closest('.tk-tile'); if (!tile || tile.disabled) { return; }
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
@include('event-tickets.partials.checkin-script')
@endpush
