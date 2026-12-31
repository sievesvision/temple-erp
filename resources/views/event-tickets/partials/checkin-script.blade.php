{{-- Door check-in, as a view of the ticket POS (counter.blade.php). Camera (BarcodeDetector,
     or jsQR as the fallback), scanner/typed lookups, admit, undo and live counts. --}}
<script>
(function () {
    const CSRF = {!! json_encode(csrf_token()) !!};
    const LOOKUP = {!! json_encode(route('admin.events.tickets.checkin.lookup', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const ADMIT = {!! json_encode(route('admin.events.tickets.checkin.admit', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const UNDO = {!! json_encode(route('admin.events.tickets.checkin.undo', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const STATS = {!! json_encode(route('admin.events.tickets.checkin.stats', $evKey), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const CAN_UNDO = {!! json_encode((bool) $canCoordinate) !!};
    const result = document.getElementById('ciResult');
    if (!result) { return; }
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); };
    const sessionId = function () { const s = document.getElementById('ciSession'); return s ? s.value : ''; };
    function post(url, data) {
        return fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(data) }).then(function (r) { return r.json(); });
    }
    function setStats(s) {
        if (!s) { return; }
        document.getElementById('ciIn').textContent = s.in;
        document.getElementById('ciSold').textContent = s.sold;
        document.getElementById('ciBar').style.width = (s.sold ? Math.min(100, Math.round(s.in / s.sold * 100)) : 0) + '%';
    }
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
        result.className = 'ci-result ' + cls;
        result.innerHTML = '<div class="big">' + big + '</div>'
            + (a ? '<div class="sub" style="font-size:1.3rem;font-weight:700;">' + esc(a.name) + '</div><div class="sub">' + esc(a.type) + ' · ' + esc(a.seat) + '</div><div class="sub mono">' + esc(a.pass_number) + (a.reference ? ' · ' + esc(a.reference) : '') + '</div>' : '')
            + (extra || '');
    }
    function renderList(data) {
        result.className = 'ci-result r-list';
        const list = data.attendees;
        // "Check in all" lets people in; add-ons (meals …) are collected one by one.
        const open = list.filter(function (a) { return !a.problem && !a.checked_in_at && !a.addon; });
        result.innerHTML = '<div class="d-flex justify-content-between align-items-center mb-2"><strong>' + list.length + ' ' + (list.length === 1 ? 'person' : 'people') + '</strong>'
            + (open.length ? '<button class="btn btn-success" id="ciAdmitAll">Check in ' + (open.length === list.length ? 'all ' : '') + open.length + '</button>' : '') + '</div>'
            + list.map(function (a) {
                let state;
                if (a.problem) { state = '<span class="pill p-Refunded">' + esc(a.problem) + '</span>'; }
                else if (a.checked_in_at) { state = '<span class="pill p-Paid">' + (a.addon ? 'Collected ' : 'In ') + esc(a.checked_in_at) + '</span>' + (CAN_UNDO ? ' <button class="btn btn-sm btn-link p-0 ci-undo" data-id="' + a.id + '">undo</button>' : ''); }
                else { state = '<button class="btn btn-sm ' + (a.addon ? 'btn-outline-success' : 'btn-success') + ' ci-admit1" data-id="' + a.id + '">' + (a.addon ? 'Mark collected' : 'Check in') + '</button>'; }
                return '<div class="ci-seat"><div class="nm"><strong>' + esc(a.name) + '</strong><small>' + esc(a.type) + ' · ' + esc(a.seat) + ' · <span class="mono">' + esc(a.pass_number) + '</span></small></div>' + state + '</div>';
            }).join('');
        const all = document.getElementById('ciAdmitAll');
        if (all) { all.onclick = function () { admit(open.map(function (a) { return a.id; })); }; }
        result.querySelectorAll('.ci-admit1').forEach(function (b) { b.onclick = function () { admit([parseInt(b.dataset.id, 10)]); }; });
        result.querySelectorAll('.ci-undo').forEach(function (b) { b.onclick = function () { post(UNDO, { id: parseInt(b.dataset.id, 10) }).then(function (r) { setStats(r.stats); lookup(lastCode, false); }); }; });
    }
    function admit(ids) {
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
    document.getElementById('ciForm').addEventListener('submit', function (e) {
        e.preventDefault();
        const input = document.getElementById('ciCode');
        // A scanner types a bare token: treat 24-character codes as a person's QR.
        const v = input.value.trim();
        lookup(v, /^[a-z0-9]{24}$/.test(v));
        input.value = ''; input.focus();
    });

    // ---------- camera ----------
    const video = document.getElementById('ciVideo');
    const camBtn = document.getElementById('ciCamBtn');
    let stream = null, detector = null, canvas = null, ctx = null, lastScan = '', lastScanAt = 0;
    function onCode(text) {
        const now = Date.now();
        if (text === lastScan && now - lastScanAt < 4000) { return; }
        lastScan = text; lastScanAt = now;
        lookup(text.trim().split('/').pop(), true);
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
    function stopCamera() {
        if (!stream) { return; }
        stream.getTracks().forEach(function (t) { t.stop(); }); stream = null;
        video.hidden = true; document.getElementById('ciFrame').hidden = true; document.getElementById('ciHint').hidden = false;
        camBtn.innerHTML = '<i class="bi bi-camera-video"></i> Start camera';
    }
    camBtn.addEventListener('click', function () {
        if (stream) { stopCamera(); return; }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { single('r-bad', 'Camera not available', null, '<div class="sub">Use the box below, a barcode scanner, or open this page in Chrome.</div>'); return; }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
            stream = s; video.srcObject = s; video.hidden = false; video.play();
            document.getElementById('ciFrame').hidden = false; document.getElementById('ciHint').hidden = true;
            camBtn.innerHTML = '<i class="bi bi-stop-circle"></i> Stop camera';
            if ('BarcodeDetector' in window) {
                try { detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
            }
            if (!detector) { canvas = document.createElement('canvas'); ctx = canvas.getContext('2d', { willReadFrequently: true }); }
            tick();
        }).catch(function () { single('r-bad', 'Camera blocked', null, '<div class="sub">Allow camera access for this site, or use the box below.</div>'); });
    });

    // Counts refresh while the view is open; the camera stops when you leave it.
    let timer = null;
    function onView(view) {
        if (view === 'checkin') {
            refreshStats();
            if (!timer) { timer = setInterval(refreshStats, 20000); }
            setTimeout(function () { document.getElementById('ciCode').focus(); }, 50);
        } else {
            stopCamera();
            if (timer) { clearInterval(timer); timer = null; }
        }
    }
    document.addEventListener('tk:view', function (e) { onView(e.detail); });
    onView(document.body.dataset.posView);
})();
</script>
