@php
    $currency = $temple['currency'] ?? 'AUD';
    $sym = $currency === 'AUD' ? '$' : $currency . ' ';
    $hasSessions = $sessions->isNotEmpty();
    $bookingQuestions = $questions->where('applies_to', 'booking')->values();
    $attendeeQuestions = $questions->where('applies_to', 'attendee')->values();
    $when = !$event->date_tbc && $event->event_date ? date('l j F Y', strtotime($event->event_date)) . ($event->start_time ? ' · ' . date('g:i A', strtotime($event->start_time)) : '') : null;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tickets · {{ $event->event_name }} | {{ $temple['name'] }}</title>
    <link rel="icon" type="image/gif" href="{{ $temple['logo'] }}">
    <link href="{{ asset('vendor/fonts/dm-sans-playfair/dm-sans-playfair.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <style>
        :root { --primary: {{ $eventTheme['primary'] }}; --accent: {{ $eventTheme['accent'] }}; --dark: {{ $eventTheme['dark'] }}; --cream: {{ $eventTheme['body'] }}; --ink:#25231f; --muted:#716c64; --line:#e9e1d5; --serif:'Playfair Display',Georgia,serif; --sans:'DM Sans',sans-serif; }
        * { box-sizing:border-box; } body { margin:0; color:var(--ink); background:var(--cream); font-family:var(--sans); } h1,h2,h3 { font-family:var(--serif); }
        .hero { background:var(--dark); color:#fff; padding:2.2rem 0 2.6rem; }
        .hero .kicker { color:var(--accent); font-weight:700; font-size:.78rem; letter-spacing:.15em; text-transform:uppercase; }
        .hero h1 { font-size:clamp(1.8rem,4vw,2.7rem); margin:.5rem 0 .8rem; }
        .hero .meta { display:flex; flex-wrap:wrap; gap:1.25rem; color:#e8e4d8; }
        .hero .meta i { color:var(--accent); margin-right:.35rem; }
        .hero a.back { color:#e8e4d8; font-size:.88rem; text-decoration:none; }
        .wrap { max-width:1040px; }
        .card-x { background:#fff; border:1px solid var(--line); border-radius:14px; box-shadow:0 16px 35px rgba(37,35,31,.07); padding:1.5rem; margin-bottom:1.25rem; }
        .card-x h2 { font-size:1.3rem; color:var(--dark); margin:0 0 1rem; }
        .step { display:inline-flex; width:28px; height:28px; border-radius:50%; background:var(--primary); color:#fff; align-items:center; justify-content:center; font-size:.85rem; font-weight:700; margin-right:.5rem; font-family:var(--sans); }
        .session-chips { display:flex; flex-wrap:wrap; gap:.5rem; }
        .session-chip { border:1.5px solid var(--line); background:#fff; border-radius:10px; padding:.65rem 1rem; cursor:pointer; font-weight:600; text-align:left; }
        .session-chip small { display:block; color:var(--muted); font-weight:500; }
        .session-chip.active { border-color:var(--primary); background:color-mix(in srgb, var(--primary) 8%, white); }
        .tt-row { display:flex; align-items:center; gap:1rem; padding:1rem 0; border-top:1px solid var(--line); }
        .tt-row:first-child { border-top:0; }
        .tt-info { flex:1; min-width:0; }
        .tt-name { font-weight:700; font-size:1.02rem; color:var(--dark); }
        .tt-desc { color:var(--muted); font-size:.88rem; margin-top:2px; }
        .tt-price { font-weight:700; color:var(--primary); white-space:nowrap; }
        .tt-price s { color:var(--muted); font-weight:500; margin-left:.35rem; font-size:.85rem; }
        .badge-soft { display:inline-block; font-size:.7rem; font-weight:700; padding:.2rem .5rem; border-radius:999px; margin-left:.35rem; vertical-align:middle; }
        .b-early { background:#fef3c7; color:#92400e; } .b-low { background:#fee2e2; color:#991b1b; } .b-seats { background:#eef2ff; color:#3730a3; } .b-code { background:#dcfce7; color:#166534; }
        .stepper { display:flex; align-items:center; border:1.5px solid var(--line); border-radius:10px; overflow:hidden; }
        .stepper button { width:40px; height:40px; border:0; background:#faf7f2; font-size:1.2rem; font-weight:700; color:var(--dark); }
        .stepper button:disabled { opacity:.35; }
        .stepper input { width:46px; height:40px; border:0; text-align:center; font-weight:700; font-size:1rem; -moz-appearance:textfield; }
        .stepper input::-webkit-outer-spin-button, .stepper input::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
        .soldout { color:#991b1b; font-weight:700; font-size:.9rem; }
        .form-label { font-size:.78rem; font-weight:700; color:var(--dark); }
        .form-control, .form-select { border:1.5px solid var(--line); border-radius:8px; padding:.62rem .85rem; }
        .form-control:focus, .form-select:focus { border-color:var(--primary); box-shadow:0 0 0 4px color-mix(in srgb, var(--primary) 15%, transparent); }
        .attendee-block { border:1px solid var(--line); border-radius:10px; padding:.85rem 1rem; margin-bottom:.65rem; background:#fcfbf8; }
        .attendee-block .lbl { font-size:.78rem; font-weight:700; color:var(--primary); margin-bottom:.4rem; }
        .summary { position:sticky; top:16px; }
        .sum-line { display:flex; justify-content:space-between; padding:.35rem 0; font-size:.95rem; }
        .sum-total { border-top:1px solid var(--line); margin-top:.5rem; padding-top:.75rem; font-weight:800; font-size:1.2rem; color:var(--dark); }
        .btn-pay { width:100%; background:linear-gradient(135deg, var(--primary), color-mix(in srgb, var(--primary) 55%, black)); color:#fff; border:0; font-weight:800; padding:.9rem; border-radius:10px; font-size:1.05rem; margin-top:1rem; }
        .btn-pay:disabled { opacity:.5; }
        .btn-ghost { border:1.5px solid var(--line); background:#fff; border-radius:8px; font-weight:600; padding:.55rem .9rem; }
        .notice { border-radius:10px; padding:1rem 1.2rem; margin-bottom:1rem; }
        .n-err { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; } .n-ok { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; } .n-info { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
        .small-muted { color:var(--muted); font-size:.84rem; }
        .hp { position:absolute; left:-9999px; }
        @media (max-width:991px) { .summary { position:static; } }
        @media (max-width:576px) { .tt-row { flex-wrap:wrap; } .tt-buy { width:100%; display:flex; justify-content:space-between; align-items:center; } .card-x { padding:1.1rem; } }
    </style>
</head>
<body>
<div class="hero">
    <div class="container wrap">
        <a class="back" href="{{ route('events.show', $event->slug) }}"><i class="bi bi-arrow-left"></i> {{ $event->event_name }}</a>
        <div class="kicker mt-3">Tickets</div>
        <h1>{{ $event->event_name }}</h1>
        <div class="meta">
            @if($when && !$hasSessions)<span><i class="bi bi-calendar-event"></i>{{ $when }}</span>@endif
            @if($hasSessions)<span><i class="bi bi-calendar-event"></i>{{ $sessions->count() }} session{{ $sessions->count() > 1 ? 's' : '' }}</span>@endif
            @if($event->location)<span><i class="bi bi-geo-alt"></i>{{ $event->location }}</span>@endif
        </div>
    </div>
</div>

<div class="container wrap py-4">
    @if(session('error'))<div class="notice n-err"><i class="bi bi-exclamation-triangle-fill me-1"></i> {{ session('error') }}</div>@endif
    @if(session('success'))<div class="notice n-ok"><i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="notice n-err">{{ $errors->first() }}</div>@endif

    @if(!$selling)
        <div class="card-x text-center py-5">
            <i class="bi bi-ticket-perforated" style="font-size:2.4rem;color:var(--primary)"></i>
            @if($settings->sales_open_at && now()->lt($settings->sales_open_at))
                <h2 class="mt-3">Tickets go on sale {{ $settings->sales_open_at->format('l j F, g:i A') }}</h2>
                <p class="small-muted mb-0">Please come back then.</p>
            @else
                <h2 class="mt-3">Online ticket sales are closed</h2>
                <p class="small-muted mb-0">Please contact the temple or buy at the counter if tickets are still available.</p>
            @endif
        </div>
    @elseif($soldOut)
        <div class="card-x text-center py-4">
            <i class="bi bi-emoji-frown" style="font-size:2.2rem;color:var(--primary)"></i>
            <h2 class="mt-3">Sold out</h2>
            @if($settings->sold_out_action === 'waitlist')
                <p class="small-muted">Join the waitlist and we will email you if tickets become available.</p>
                <form method="POST" action="{{ route('event-tickets.waitlist', $event->slug) }}" class="row g-2 justify-content-center text-start" style="max-width:640px;margin:0 auto;">
                    @csrf
                    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off">
                    <div class="col-md-6"><label class="form-label">Name</label><input class="form-control" name="name" required maxlength="255"></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" required maxlength="255"></div>
                    <div class="col-md-6"><label class="form-label">Mobile (optional)</label><input class="form-control" name="mobile" maxlength="30"></div>
                    <div class="col-md-3"><label class="form-label">How many</label><input class="form-control" type="number" name="quantity" min="1" max="50" value="1" required></div>
                    @if($hasSessions)
                    <div class="col-md-3"><label class="form-label">Session</label><select class="form-select" name="session_id">@foreach($sessions as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-12 text-center"><button class="btn-pay" style="max-width:260px;">Join the waitlist</button></div>
                </form>
            @else
                <p class="small-muted mb-0">All tickets have been sold. Thank you for your support.</p>
            @endif
        </div>
    @else
    <form method="POST" action="{{ route('event-tickets.checkout', $event->slug) }}" id="buyForm" novalidate>
        @csrf
        <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off">
        <input type="hidden" name="session_id" id="sessionInput" value="{{ old('session_id', $hasSessions ? '' : '') }}">
        <div class="row g-4">
            <div class="col-lg-8">
                @if($hasSessions)
                <div class="card-x">
                    <h2><span class="step">1</span>Choose a session</h2>
                    <div class="session-chips">
                        @foreach($sessions as $s)
                        <button type="button" class="session-chip" data-session="{{ $s->id }}">{{ $s->name }}@if($s->starts_at)<small>{{ $s->starts_at->format('D j M, g:i A') }}</small>@endif</button>
                        @endforeach
                    </div>
                </div>
                @endif

                <div class="card-x">
                    <h2><span class="step">{{ $hasSessions ? 2 : 1 }}</span>Choose tickets</h2>
                    <div id="ticketList"><p class="small-muted mb-0">{{ $hasSessions ? 'Choose a session first.' : '' }}</p></div>
                    <div class="d-flex gap-2 mt-3 align-items-end flex-wrap">
                        <div style="flex:1;min-width:180px;max-width:260px;">
                            <label class="form-label">Promo code</label>
                            <input class="form-control text-uppercase" name="promo_code" id="promoInput" value="{{ old('promo_code', $promo?->code ?? request('code')) }}" maxlength="40" autocomplete="off">
                        </div>
                        <button type="button" class="btn-ghost" id="promoApply">Apply</button>
                        <div class="small-muted" id="promoMsg" style="flex-basis:100%;"></div>
                    </div>
                </div>

                <div class="card-x">
                    <h2><span class="step">{{ $hasSessions ? 3 : 2 }}</span>Your details</h2>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Full name</label><input class="form-control" name="customer_name" value="{{ old('customer_name') }}" required maxlength="255" autocomplete="name"></div>
                        <div class="col-md-6"><label class="form-label">Email (tickets are sent here)</label><input class="form-control" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"></div>
                        <div class="col-md-6"><label class="form-label">Mobile{{ $settings->require_mobile ? '' : ' (optional)' }}</label><input class="form-control" name="mobile" value="{{ old('mobile') }}" maxlength="30" autocomplete="tel" {{ $settings->require_mobile ? 'required' : '' }}></div>
                        @foreach($bookingQuestions as $q)
                        <div class="col-md-6">
                            <label class="form-label">{{ $q->label }}{{ $q->required ? '' : ' (optional)' }}</label>
                            @include('event-tickets.partials.question-input', ['q' => $q, 'name' => 'answers[' . $q->id . ']', 'value' => old('answers.' . $q->id)])
                        </div>
                        @endforeach
                    </div>
                    <div id="attendeeWrap" class="mt-3" style="display:none;">
                        <div class="form-label mb-2">{{ $settings->attendee_names === 'each' ? 'Who is coming? (a name for each ticket holder)' : 'Attendee details' }}</div>
                        <div id="attendeeList"></div>
                    </div>
                </div>

                @if($settings->donation_addon)
                <div class="card-x">
                    <h2><i class="bi bi-heart-fill me-2" style="color:var(--primary)"></i>{{ $settings->donation_addon_label ?: 'Add a donation (optional)' }}</h2>
                    <p class="small-muted">A donation is separate from your tickets and gets its own donation receipt.</p>
                    <div class="d-flex gap-2 flex-wrap mb-2">
                        @foreach([10, 25, 50, 100] as $amt)<button type="button" class="btn-ghost don-chip" data-amt="{{ $amt }}">{{ $sym }}{{ $amt }}</button>@endforeach
                    </div>
                    <input class="form-control" style="max-width:200px;" type="number" min="0" step="1" name="donation" id="donationInput" value="{{ old('donation') }}" placeholder="Other amount">
                </div>
                @endif
            </div>

            <div class="col-lg-4">
                <div class="card-x summary">
                    <h2>Order summary</h2>
                    <div id="sumLines" class="small-muted">No tickets chosen yet.</div>
                    <div id="sumTotals" style="display:none;">
                        <div class="sum-line"><span>Tickets</span><span id="sSub"></span></div>
                        <div class="sum-line" id="rDisc" style="display:none;"><span>Discount</span><span id="sDisc"></span></div>
                        <div class="sum-line" id="rDon" style="display:none;"><span>Donation</span><span id="sDon"></span></div>
                        <div class="sum-line" id="rFee" style="display:none;"><span>{{ $settings->fee_label }}</span><span id="sFee"></span></div>
                        <div class="sum-line sum-total"><span>Total</span><span id="sTotal"></span></div>
                    </div>
                    <div class="notice n-err mt-2 mb-0" id="quoteErr" style="display:none;"></div>
                    @if($settings->terms)
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="accept_terms" value="1" id="termsChk" {{ old('accept_terms') ? 'checked' : '' }}>
                        <label class="form-check-label small" for="termsChk">I accept the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">terms and conditions</a></label>
                    </div>
                    @endif
                    @include('partials.recaptcha-widget')
                    <button type="submit" class="btn-pay" id="payBtn" disabled><i class="bi bi-lock-fill me-1"></i> <span id="payLabel">Continue to payment</span></button>
                    <div class="small-muted mt-2 text-center"><i class="bi bi-shield-check"></i> Secure card payment by Stripe. Seats are held for {{ max(30, (int) $settings->hold_minutes) }} minutes while you pay.</div>
                    @if($settings->refund_policy)<div class="small-muted mt-3" style="white-space:pre-line;"><strong>Refunds:</strong> {{ trim($settings->refund_policy) }}</div>@endif
                    <div class="small-muted mt-3">Ticket purchases are not tax-deductible donations.</div>
                    <div class="mt-3 text-center"><a class="small" href="{{ route('event-tickets.find', $event->slug) }}">Already booked? Resend my tickets</a></div>
                </div>
            </div>
        </div>
    </form>
    @endif
</div>

@if($settings->terms)
<div class="modal fade" id="termsModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Terms and conditions</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" style="white-space:pre-line;">{{ $settings->terms }}</div>
</div></div></div>
@endif

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
@if($selling && !$soldOut)
<script>
(function () {
    const OFFERS = @json($offers);
    const HAS_SESSIONS = @json($hasSessions);
    const NAMES_EACH = @json($settings->attendee_names === 'each');
    const ATTENDEE_QUESTIONS = {!! json_encode($attendeeQuestions->map(fn ($q) => ['id' => $q->id, 'label' => $q->label, 'type' => $q->field_type, 'required' => (bool) $q->required, 'options' => $q->optionList()])->values(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const QUOTE_URL = {!! json_encode(route('event-tickets.quote', $event->slug), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const CSRF = @json(csrf_token());
    const SYM = @json($sym);
    const OLD_QTY = {!! json_encode((object) old('qty', []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const OLD_ATT = {!! json_encode(old('attendees', []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const OLD_SESSION = @json(old('session_id'));
    let unlocked = @json($promo ? array_values((array) $promo->unlocks) : []);
    let session = HAS_SESSIONS ? (OLD_SESSION ? String(OLD_SESSION) : null) : '0';
    const qty = {};
    Object.keys(OLD_QTY).forEach(function (k) { qty[k] = parseInt(OLD_QTY[k], 10) || 0; });

    const money = function (v) { return SYM + Number(v).toFixed(2); };
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); };

    function currentOffer() { return session === null ? [] : (OFFERS[session] || []); }

    function renderTickets() {
        const list = document.getElementById('ticketList');
        const offer = currentOffer().filter(function (t) { return !t.hidden || unlocked.indexOf(t.id) !== -1; });
        if (session === null) { list.innerHTML = '<p class="small-muted mb-0">Choose a session first.</p>'; return; }
        if (!offer.length) { list.innerHTML = '<p class="small-muted mb-0">No tickets are on sale for this session.</p>'; return; }
        list.innerHTML = offer.map(function (t) {
            const q = qty[t.id] || 0;
            const out = t.remaining === 0;
            const max = Math.min(t.max || 99, t.remaining == null ? 99 : t.remaining);
            let badges = '';
            if (t.early_bird) { badges += '<span class="badge-soft b-early">Early bird' + (t.early_bird_until ? ' until ' + esc(t.early_bird_until) : '') + '</span>'; }
            if (t.seats > 1) { badges += '<span class="badge-soft b-seats">Admits ' + t.seats + '</span>'; }
            if (t.seats === 0) { badges += '<span class="badge-soft b-seats">Add-on · no seat</span>'; }
            if (t.hidden) { badges += '<span class="badge-soft b-code">Code</span>'; }
            if (!out && t.remaining != null && t.remaining <= 10) { badges += '<span class="badge-soft b-low">Only ' + t.remaining + ' left</span>'; }
            return '<div class="tt-row"><div class="tt-info"><div class="tt-name">' + esc(t.name) + badges + '</div>'
                + (t.description ? '<div class="tt-desc">' + esc(t.description) + '</div>' : '')
                + (t.seats > 1 ? '<div class="tt-desc">' + esc(t.seat_labels.join(', ')) + '</div>' : '') + '</div>'
                + '<div class="tt-buy d-flex align-items-center gap-3"><div class="tt-price">' + (t.price > 0 ? money(t.price) : 'Free') + (t.early_bird && t.full_price > t.price ? '<s>' + money(t.full_price) + '</s>' : '') + '</div>'
                + (out ? '<span class="soldout">Sold out</span>'
                    : '<div class="stepper"><button type="button" data-d="-1" data-id="' + t.id + '"' + (q <= 0 ? ' disabled' : '') + '>−</button>'
                    + '<input type="number" inputmode="numeric" name="qty[' + t.id + ']" value="' + q + '" min="0" max="' + max + '" data-id="' + t.id + '">'
                    + '<button type="button" data-d="1" data-id="' + t.id + '"' + (q >= max ? ' disabled' : '') + '>+</button></div>')
                + '</div></div>';
        }).join('');
    }

    function seatList() {
        const seats = [];
        currentOffer().forEach(function (t) {
            for (let i = 0; i < (qty[t.id] || 0); i++) {
                for (let s = 0; s < t.seats; s++) { seats.push(t.name + (t.seats > 1 ? ' — ' + (t.seat_labels[s] || ('Seat ' + (s + 1))) : '')); }
            }
        });
        return seats;
    }

    function renderAttendees() {
        const wrap = document.getElementById('attendeeWrap');
        const listEl = document.getElementById('attendeeList');
        const seats = seatList();
        if (!(NAMES_EACH || ATTENDEE_QUESTIONS.length) || !seats.length) { wrap.style.display = 'none'; listEl.innerHTML = ''; return; }
        const keep = {};
        listEl.querySelectorAll('[data-keep]').forEach(function (el) { keep[el.name] = el.value; });
        wrap.style.display = '';
        listEl.innerHTML = seats.map(function (label, i) {
            const oldA = OLD_ATT[i] || {};
            const nm = 'attendees[' + i + '][name]';
            let html = '<div class="attendee-block"><div class="lbl">Ticket ' + (i + 1) + ' · ' + esc(label) + '</div><div class="row g-2">';
            if (NAMES_EACH) {
                html += '<div class="col-md-6"><input class="form-control" data-keep name="' + nm + '" placeholder="Full name" maxlength="255" value="' + esc(keep[nm] != null ? keep[nm] : (oldA.name || '')) + '"></div>';
            }
            ATTENDEE_QUESTIONS.forEach(function (q) {
                const n = 'attendees[' + i + '][answers][' + q.id + ']';
                const v = keep[n] != null ? keep[n] : ((oldA.answers || {})[q.id] || '');
                html += '<div class="col-md-6">';
                if (q.type === 'select' || q.type === 'yesno') {
                    const opts = q.type === 'yesno' ? ['Yes', 'No'] : q.options;
                    html += '<select class="form-select" data-keep name="' + n + '"><option value="">' + esc(q.label) + (q.required ? '' : ' (optional)') + '</option>'
                        + opts.map(function (o) { return '<option' + (o === v ? ' selected' : '') + '>' + esc(o) + '</option>'; }).join('') + '</select>';
                } else {
                    html += '<input class="form-control" data-keep name="' + n + '" placeholder="' + esc(q.label) + (q.required ? '' : ' (optional)') + '" maxlength="1000" value="' + esc(v) + '">';
                }
                html += '</div>';
            });
            return html + '</div></div>';
        }).join('');
    }

    let quoteTimer = null;
    function requestQuote() {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(doQuote, 250);
    }
    function doQuote() {
        const lines = currentOffer().filter(function (t) { return (qty[t.id] || 0) > 0; });
        const payBtn = document.getElementById('payBtn');
        const err = document.getElementById('quoteErr');
        if (!lines.length) {
            document.getElementById('sumLines').innerHTML = 'No tickets chosen yet.';
            document.getElementById('sumTotals').style.display = 'none';
            err.style.display = 'none';
            payBtn.disabled = true;
            return;
        }
        document.getElementById('sumLines').innerHTML = lines.map(function (t) {
            return '<div class="sum-line"><span>' + qty[t.id] + ' × ' + esc(t.name) + '</span><span>' + money(qty[t.id] * t.price) + '</span></div>';
        }).join('');
        const body = new URLSearchParams();
        lines.forEach(function (t) { body.set('qty[' + t.id + ']', qty[t.id]); });
        if (HAS_SESSIONS && session) { body.set('session_id', session); }
        body.set('promo_code', document.getElementById('promoInput').value.trim());
        const don = document.getElementById('donationInput');
        if (don) { body.set('donation', don.value || 0); }
        fetch(QUOTE_URL, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
            .then(function (r) { return r.json(); })
            .then(function (q) {
                if (!q.ok) { err.textContent = q.message; err.style.display = ''; payBtn.disabled = true; document.getElementById('sumTotals').style.display = 'none'; return; }
                err.style.display = 'none';
                document.getElementById('sumTotals').style.display = '';
                document.getElementById('sSub').textContent = money(q.subtotal);
                document.getElementById('rDisc').style.display = q.discount > 0 ? '' : 'none';
                document.getElementById('sDisc').textContent = '− ' + money(q.discount);
                document.getElementById('rDon').style.display = q.donation > 0 ? '' : 'none';
                document.getElementById('sDon').textContent = money(q.donation);
                document.getElementById('rFee').style.display = q.fee > 0 ? '' : 'none';
                document.getElementById('sFee').textContent = money(q.fee);
                document.getElementById('sTotal').textContent = money(q.total);
                document.getElementById('payLabel').textContent = q.total > 0 ? 'Pay ' + money(q.total) : 'Book free tickets';
                payBtn.disabled = false;
            })
            .catch(function () { err.textContent = 'Could not check the price. Please try again.'; err.style.display = ''; });
    }

    function changed() { renderTickets(); renderAttendees(); requestQuote(); }

    document.getElementById('ticketList').addEventListener('click', function (e) {
        const b = e.target.closest('button[data-d]');
        if (!b) { return; }
        const id = b.dataset.id;
        const t = currentOffer().find(function (x) { return String(x.id) === id; });
        const max = Math.min(t.max || 99, t.remaining == null ? 99 : t.remaining);
        let next = (qty[id] || 0) + parseInt(b.dataset.d, 10);
        if (next > 0 && next < t.min) { next = parseInt(b.dataset.d, 10) > 0 ? t.min : 0; }
        qty[id] = Math.max(0, Math.min(max, next));
        changed();
    });
    document.getElementById('ticketList').addEventListener('change', function (e) {
        if (!e.target.matches('input[data-id]')) { return; }
        const t = currentOffer().find(function (x) { return String(x.id) === e.target.dataset.id; });
        const max = Math.min(t.max || 99, t.remaining == null ? 99 : t.remaining);
        qty[e.target.dataset.id] = Math.max(0, Math.min(max, parseInt(e.target.value, 10) || 0));
        changed();
    });
    document.querySelectorAll('.session-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            document.querySelectorAll('.session-chip').forEach(function (c) { c.classList.remove('active'); });
            chip.classList.add('active');
            session = chip.dataset.session;
            document.getElementById('sessionInput').value = session;
            Object.keys(qty).forEach(function (k) { qty[k] = 0; });
            changed();
        });
        if (session && chip.dataset.session === session) { chip.classList.add('active'); document.getElementById('sessionInput').value = session; }
    });
    document.getElementById('promoApply').addEventListener('click', function () {
        const code = document.getElementById('promoInput').value.trim();
        const url = new URL(window.location.href);
        if (code) { url.searchParams.set('code', code); } else { url.searchParams.delete('code'); }
        // Reload so any tickets the code unlocks appear.
        window.location.href = url.toString();
    });
    const don = document.getElementById('donationInput');
    if (don) {
        don.addEventListener('input', requestQuote);
        document.querySelectorAll('.don-chip').forEach(function (c) { c.addEventListener('click', function () { don.value = c.dataset.amt; requestQuote(); }); });
    }
    document.getElementById('buyForm').addEventListener('submit', function (e) {
        const btn = document.getElementById('payBtn');
        if (btn.disabled) { e.preventDefault(); return; }
        btn.disabled = true;
        document.getElementById('payLabel').textContent = 'Please wait…';
    });
    @if($promo && $promo->unusableReason() === null)
    document.getElementById('promoMsg').innerHTML = '<span style="color:#166534;font-weight:700;"><i class="bi bi-check-circle-fill"></i> Code {{ $promo->code }} applied.</span>';
    @elseif(request('code'))
    document.getElementById('promoMsg').innerHTML = '<span style="color:#991b1b;font-weight:700;">{{ $promo ? $promo->unusableReason() : 'That promo code was not found.' }}</span>';
    @endif
    changed();
})();
</script>
@endif
</body>
</html>
