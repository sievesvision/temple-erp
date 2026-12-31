@php
    $evKey = $event->slug ?? $event->event_id;
    $title = 'Door check-in';
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('event-tickets.partials.admin-head')
    <title>Check-in · {{ $event->event_name }}</title>
    <style>
        body { background:#0f172a; }
        .ci-wrap { max-width:980px; margin:0 auto; }
        .ci-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
        @media (max-width:860px) { .ci-grid { grid-template-columns:1fr; } }
        .ci-card { background:#fff; border-radius:14px; padding:16px; }
        .cam { position:relative; background:#000; border-radius:12px; overflow:hidden; aspect-ratio:4/3; display:flex; align-items:center; justify-content:center; }
        .cam video { width:100%; height:100%; object-fit:cover; }
        .cam .frame { position:absolute; inset:18%; border:3px solid rgba(255,255,255,.8); border-radius:14px; pointer-events:none; }
        .cam .hint { color:#cbd5e1; position:absolute; text-align:center; padding:20px; }
        .stats { display:flex; gap:12px; }
        .stat { flex:1; background:#1e293b; color:#fff; border-radius:12px; padding:12px 14px; }
        .stat .v { font-size:1.6rem; font-weight:800; } .stat .l { font-size:.75rem; color:#94a3b8; text-transform:uppercase; letter-spacing:.05em; }
        .result { border-radius:14px; padding:18px; color:#fff; min-height:150px; }
        .r-ok { background:#15803d; } .r-warn { background:#b45309; } .r-bad { background:#b91c1c; } .r-idle { background:#334155; } .r-list { background:#fff; color:#111; border:1px solid #e5e7eb; }
        .result .big { font-size:1.6rem; font-weight:800; line-height:1.2; }
        .result .sub { font-size:1rem; opacity:.95; margin-top:4px; }
        .seat-row { display:flex; align-items:center; gap:10px; padding:9px 0; border-bottom:1px solid #eee; }
        .seat-row .nm { flex:1; } .seat-row .nm small { display:block; color:#6b7280; }
        .codebox { font-size:1.1rem; padding:12px; }
    </style>
</head>
<body>
@include('partials.test-banner')
@include('event-tickets.partials.admin-top')
<div class="ci-wrap p-3">
    <div class="stats mb-3">
        <div class="stat"><div class="l">Checked in</div><div class="v" id="stIn">—</div></div>
        <div class="stat"><div class="l">Tickets sold (people)</div><div class="v" id="stSold">—</div></div>
        @if($sessions->isNotEmpty())
        <div class="stat"><div class="l">Session</div><select class="form-select form-select-sm mt-1" id="sessionSel"><option value="">Any session</option>@foreach($sessions as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
        @endif
    </div>
    <div class="ci-grid">
        <div class="ci-card">
            <div class="cam" id="cam"><div class="hint" id="camHint"><i class="bi bi-camera" style="font-size:2rem;"></i><br>Tap "Start camera" to scan QR codes</div><video id="video" playsinline muted hidden></video><div class="frame" id="frame" hidden></div></div>
            <div class="d-flex gap-2 mt-2">
                <button class="btn btn-maroon flex-fill" id="camBtn"><i class="bi bi-camera-video"></i> Start camera</button>
            </div>
            <form id="codeForm" class="d-flex gap-2 mt-3" autocomplete="off">
                <input class="form-control codebox" id="codeInput" placeholder="Ticket number, booking ref, name or scan…" autofocus>
                <button class="btn btn-dark px-3">Find</button>
            </form>
            <div class="muted small mt-2">A USB or Bluetooth barcode scanner works too: scan into this box. Scanning a person's QR code checks them in straight away. A paper-book ticket or booking reference shows everyone on it.</div>
            <div class="d-flex gap-2 mt-3 flex-wrap">
                <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('admin.events.tickets.doorList', $evKey) }}"><i class="bi bi-printer"></i> Printable door list</a>
                @if($canSellAtDoor)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.events.tickets.counter', $evKey) }}"><i class="bi bi-cart-plus"></i> Sell at the door</a>@endif
            </div>
        </div>
        <div>
            <div class="result r-idle" id="result"><div class="big">Ready</div><div class="sub">Scan a ticket or type a number.</div></div>
        </div>
    </div>
</div>

<script src="{{ asset('vendor/jsqr/jsQR.js') }}"></script>
<script>
(function () {
    const CSRF = @json(csrf_token());
    const LOOKUP = {!! json_encode(route('admin.events.tickets.checkin.lookup', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const ADMIT = {!! json_encode(route('admin.events.tickets.checkin.admit', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const UNDO = {!! json_encode(route('admin.events.tickets.checkin.undo', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const STATS = {!! json_encode(route('admin.events.tickets.checkin.stats', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const CAN_UNDO = {!! json_encode(\App\Services\EventTicketAccess::canCoordinate($event, auth()->user()), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const result = document.getElementById('result');
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); };
    const sessionId = function () { const s = document.getElementById('sessionSel'); return s ? s.value : ''; };
    function post(url, data) {
        return fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(data) }).then(function (r) { return r.json(); });
    }
    function setStats(s) { if (!s) { return; } document.getElementById('stIn').textContent = s.in; document.getElementById('stSold').textContent = s.sold; }
    function refreshStats() { fetch(STATS, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(setStats).catch(function () {}); }
    function beep(ok) {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const o = ctx.createOscillator(); const g = ctx.createGain();
            o.frequency.value = ok ? 880 : 220; o.connect(g); g.connect(ctx.destination); g.gain.value = 0.15;
            o.start(); o.stop(ctx.currentTime + (ok ? 0.15 : 0.4));
        } catch (e) {}
        if (navigator.vibrate) { navigator.vibrate(ok ? 80 : [120, 60, 120]); }
    }
    function single(cls, big, a, extra) {
        result.className = 'result ' + cls;
        result.innerHTML = '<div class="big">' + big + '</div>'
            + (a ? '<div class="sub" style="font-size:1.3rem;font-weight:700;">' + esc(a.name) + '</div><div class="sub">' + esc(a.type) + ' · ' + esc(a.seat) + '</div><div class="sub mono">' + esc(a.pass_number) + (a.reference ? ' · ' + esc(a.reference) : '') + '</div>' : '')
            + (extra || '');
    }
    function renderList(data) {
        result.className = 'result r-list';
        const list = data.attendees;
        // "Check in all" lets people in; add-ons (meals …) are collected one by one.
        const open = list.filter(function (a) { return !a.problem && !a.checked_in_at && !a.addon; });
        result.innerHTML = '<div class="d-flex justify-content-between align-items-center mb-2"><strong>' + list.length + ' ' + (list.length === 1 ? 'person' : 'people') + '</strong>'
            + (open.length ? '<button class="btn btn-success" id="admitAll">Check in ' + (open.length === list.length ? 'all ' : '') + open.length + '</button>' : '') + '</div>'
            + list.map(function (a) {
                let state;
                if (a.problem) { state = '<span class="pill p-Refunded">' + esc(a.problem) + '</span>'; }
                else if (a.checked_in_at) { state = '<span class="pill p-Paid">' + (a.addon ? 'Collected ' : 'In ') + esc(a.checked_in_at) + '</span>' + (CAN_UNDO ? ' <button class="btn btn-sm btn-link p-0 undo" data-id="' + a.id + '">undo</button>' : ''); }
                else { state = '<button class="btn btn-sm ' + (a.addon ? 'btn-outline-success' : 'btn-success') + ' admit1" data-id="' + a.id + '">' + (a.addon ? 'Mark collected' : 'Check in') + '</button>'; }
                return '<div class="seat-row"><div class="nm"><strong>' + esc(a.name) + '</strong><small>' + esc(a.type) + ' · ' + esc(a.seat) + ' · <span class="mono">' + esc(a.pass_number) + '</span></small></div>' + state + '</div>';
            }).join('');
        const all = document.getElementById('admitAll');
        if (all) { all.onclick = function () { admit(open.map(function (a) { return a.id; }), data); }; }
        result.querySelectorAll('.admit1').forEach(function (b) { b.onclick = function () { admit([parseInt(b.dataset.id, 10)], data); }; });
        result.querySelectorAll('.undo').forEach(function (b) { b.onclick = function () { post(UNDO, { id: parseInt(b.dataset.id, 10) }).then(function (r) { setStats(r.stats); lookup(lastCode, false); }); }; });
    }
    function admit(ids, data) {
        post(ADMIT, { ids: ids, session_id: sessionId() || null }).then(function (r) {
            setStats(r.stats);
            beep(r.admitted > 0);
            if (r.admitted > 0) { single('r-ok', '<i class="bi bi-check-circle-fill"></i> Done (' + r.admitted + ')', null); }
            setTimeout(function () { lookup(lastCode, false); }, 900);
        });
    }
    let lastCode = '', busy = false;
    function lookup(code, auto) {
        code = (code || '').trim();
        if (!code || busy) { return; }
        lastCode = code; busy = true;
        post(LOOKUP, { code: code, session_id: sessionId() || null, auto: !!auto }).then(function (d) {
            busy = false;
            setStats(d.stats);
            const a = d.attendees && d.attendees[0];
            if (d.result === 'not_found') { beep(false); single('r-bad', '<i class="bi bi-x-octagon-fill"></i> Not found', null, '<div class="sub">' + esc(d.message) + '</div>'); return; }
            if (d.result === 'admitted') { beep(true); single('r-ok', '<i class="bi bi-check-circle-fill"></i> ' + (a.addon ? esc(a.type) + ' collected' : 'Welcome'), a); return; }
            if (d.result === 'already') { beep(false); single('r-warn', '<i class="bi bi-exclamation-triangle-fill"></i> ' + (a.addon ? 'Already collected' : 'Already checked in'), a, '<div class="sub">at ' + esc(a.checked_in_at) + (a.checked_in_by ? ' by ' + esc(a.checked_in_by) : '') + '</div>'); return; }
            if (d.result === 'invalid') { beep(false); single('r-bad', '<i class="bi bi-x-octagon-fill"></i> Not valid', a, '<div class="sub">' + esc(a.problem) + '</div>'); return; }
            renderList(d);
        }).catch(function () { busy = false; single('r-bad', 'No connection', null, '<div class="sub">Check the internet, or use the printed door list.</div>'); });
    }
    document.getElementById('codeForm').addEventListener('submit', function (e) {
        e.preventDefault();
        const input = document.getElementById('codeInput');
        // A scanner types a bare token: treat 24-character codes as a person's QR.
        const v = input.value.trim();
        lookup(v, /^[a-z0-9]{24}$/.test(v));
        input.value = ''; input.focus();
    });

    // ---------- camera ----------
    const video = document.getElementById('video');
    let stream = null, detector = null, canvas = null, ctx = null, lastScan = '', lastScanAt = 0;
    function onCode(text) {
        const now = Date.now();
        if (text === lastScan && now - lastScanAt < 4000) { return; }
        lastScan = text; lastScanAt = now;
        const token = text.trim().split('/').pop();
        lookup(token, true);
    }
    function tick() {
        if (!stream) { return; }
        if (video.readyState >= 2) {
            if (detector) {
                detector.detect(video).then(function (codes) { if (codes.length) { onCode(codes[0].rawValue); } }).catch(function () {});
            } else if (window.jsQR) {
                const w = video.videoWidth, h = video.videoHeight;
                const scale = Math.min(1, 640 / Math.max(w, h));
                canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
                if (code && code.data) { onCode(code.data); }
            }
        }
        setTimeout(function () { requestAnimationFrame(tick); }, 180);
    }
    document.getElementById('camBtn').addEventListener('click', function () {
        const btn = this;
        if (stream) {
            stream.getTracks().forEach(function (t) { t.stop(); }); stream = null;
            video.hidden = true; document.getElementById('frame').hidden = true; document.getElementById('camHint').hidden = false;
            btn.innerHTML = '<i class="bi bi-camera-video"></i> Start camera';
            return;
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { single('r-bad', 'Camera not available', null, '<div class="sub">Use the box below, a barcode scanner, or open this page in Chrome.</div>'); return; }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
            stream = s; video.srcObject = s; video.hidden = false; video.play();
            document.getElementById('frame').hidden = false; document.getElementById('camHint').hidden = true;
            btn.innerHTML = '<i class="bi bi-stop-circle"></i> Stop camera';
            if ('BarcodeDetector' in window) {
                try { detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
            }
            if (!detector) { canvas = document.createElement('canvas'); ctx = canvas.getContext('2d', { willReadFrequently: true }); }
            tick();
        }).catch(function () { single('r-bad', 'Camera blocked', null, '<div class="sub">Allow camera access for this site, or use the box below.</div>'); });
    });
    refreshStats();
    setInterval(refreshStats, 20000);
})();
</script>
</body>
</html>
