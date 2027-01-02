@php
    $currency = $temple['currency'] ?? 'AUD';
    $sym = $currency === 'AUD' ? '$' : $currency . ' ';
    $hasSessions = $sessions->isNotEmpty();
    $bookingQuestions = $questions->where('applies_to', 'booking')->values();
    $attendeeQuestions = $questions->where('applies_to', 'attendee')->values();
    $dateLine = !$event->date_tbc && $event->event_date ? date('l j F Y', strtotime($event->event_date)) : null;
    $timeLine = $event->start_time ? date('g:i A', strtotime($event->start_time)) . ($event->end_time ? ' – ' . date('g:i A', strtotime($event->end_time)) : '') : null;
    $eventImage = $event->flyer_image ?: $event->header_image;
    $mapUrl = $event->location ? 'https://www.google.com/maps/search/?api=1&query=' . urlencode($event->location) : null;
    $donationLink = $settings->donationLinkUrl();
    $stepTickets = $hasSessions ? 2 : 1;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $eventTheme['dark'] }}">
    <title>Tickets · {{ $event->event_name }} | {{ $temple['name'] }}</title>
    <link rel="icon" type="image/gif" href="{{ $temple['logo'] }}">
    <link href="{{ asset('vendor/fonts/dm-sans-playfair/dm-sans-playfair.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <style>
        :root {
            --primary: {{ $eventTheme['primary'] }}; --accent: {{ $eventTheme['accent'] }}; --dark: {{ $eventTheme['dark'] }};
            --bg:#f4f5f7; --card:#fff; --ink:#1d2430; --muted:#667085; --line:#e4e7ec; --soft:#f8f9fb;
            --ok:#067647; --bad:#b42318; --radius:14px;
            --serif:'Playfair Display',Georgia,serif; --sans:'DM Sans',system-ui,-apple-system,sans-serif;
        }
        * { box-sizing:border-box; }
        html { -webkit-text-size-adjust:100%; }
        body { margin:0; color:var(--ink); background:var(--bg); font-family:var(--sans); font-size:15px; }
        a { color:var(--primary); }

        /* Top bar */
        .topbar { background:var(--dark); color:#fff; }
        .topbar .inner { max-width:1120px; margin:0 auto; padding:.7rem 1rem; display:flex; align-items:center; justify-content:space-between; gap:1rem; }
        .brand { display:flex; align-items:center; gap:.6rem; color:#fff; text-decoration:none; min-width:0; }
        .brand img { width:34px; height:34px; object-fit:contain; background:#fff; border-radius:8px; padding:3px; flex-shrink:0; }
        .brand span { font-weight:700; font-size:.95rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .secure { font-size:.8rem; color:rgba(255,255,255,.8); white-space:nowrap; }
        .secure i { color:var(--accent); }

        /* Event card */
        .page { max-width:1120px; margin:0 auto; padding:1.25rem 1rem 7rem; }
        .event-card { background:var(--card); border:1px solid var(--line); border-radius:var(--radius); display:flex; gap:1.25rem; padding:1rem; align-items:center; margin-bottom:1.25rem; box-shadow:0 1px 2px rgba(16,24,40,.04); }
        .event-card .thumb { width:120px; height:150px; border-radius:10px; overflow:hidden; flex-shrink:0; background:var(--soft); cursor:zoom-in; }
        .event-card .thumb img { width:100%; height:100%; object-fit:cover; object-position:top; }
        .event-card h1 { font-family:var(--serif); font-size:clamp(1.35rem,3.2vw,1.9rem); margin:0 0 .55rem; color:var(--dark); line-height:1.2; }
        .event-facts { display:grid; gap:.35rem; }
        .fact { display:flex; gap:.55rem; color:var(--ink); font-size:.92rem; align-items:flex-start; }
        .fact i { color:var(--primary); margin-top:.1rem; width:16px; text-align:center; }
        .fact a { color:var(--ink); text-decoration:underline; text-decoration-color:var(--line); text-underline-offset:3px; }
        .back-link { display:inline-flex; align-items:center; gap:.3rem; font-size:.85rem; color:var(--muted); text-decoration:none; margin-bottom:.4rem; }

        /* Progress */
        .progress-steps { display:flex; gap:.5rem; margin-bottom:1rem; }
        .ps { flex:1; display:flex; align-items:center; gap:.5rem; font-size:.82rem; font-weight:700; color:var(--muted); }
        .ps .dot { width:26px; height:26px; border-radius:50%; border:2px solid var(--line); background:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:.78rem; flex-shrink:0; }
        .ps::after { content:''; flex:1; height:2px; background:var(--line); border-radius:2px; }
        .ps:last-child::after { display:none; }
        .ps.active { color:var(--dark); } .ps.active .dot { border-color:var(--primary); color:var(--primary); }
        .ps.done .dot { background:var(--primary); border-color:var(--primary); color:#fff; } .ps.done::after { background:var(--primary); }

        /* Sections */
        .section { background:var(--card); border:1px solid var(--line); border-radius:var(--radius); padding:1.35rem; margin-bottom:1rem; box-shadow:0 1px 2px rgba(16,24,40,.04); scroll-margin-top:12px; }
        .section h2 { font-size:1.15rem; font-weight:700; margin:0 0 .25rem; color:var(--dark); font-family:var(--sans); }
        .section .sub { color:var(--muted); font-size:.88rem; margin-bottom:1rem; }
        .step-label { color:var(--primary); font-weight:800; }

        /* Sessions */
        .session-chips { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:.6rem; }
        .session-chip { border:1.5px solid var(--line); background:#fff; border-radius:12px; padding:.8rem 1rem; text-align:left; font-weight:700; color:var(--dark); }
        .session-chip small { display:block; color:var(--muted); font-weight:500; margin-top:2px; }
        .session-chip.active { border-color:var(--primary); box-shadow:0 0 0 3px color-mix(in srgb, var(--primary) 14%, transparent); }

        /* Ticket rows */
        .tt { display:flex; align-items:center; gap:1rem; padding:1rem 0; border-top:1px solid var(--line); }
        .tt:first-child { border-top:0; padding-top:.25rem; }
        .tt.selected .tt-name { color:var(--primary); }
        .tt-info { flex:1; min-width:0; }
        .tt-name { font-weight:700; font-size:1rem; color:var(--dark); }
        .tt-desc { color:var(--muted); font-size:.85rem; margin-top:2px; }
        .tt-price { font-weight:800; font-size:1rem; color:var(--ink); margin-top:.3rem; }
        .tt-price s { color:var(--muted); font-weight:500; margin-left:.35rem; font-size:.85rem; }
        .tt-price .free { color:var(--ok); }
        .tag { display:inline-block; font-size:.68rem; font-weight:700; padding:.18rem .5rem; border-radius:999px; margin-left:.35rem; vertical-align:middle; letter-spacing:.01em; }
        .t-early { background:#fef0c7; color:#93370d; } .t-low { background:#fee4e2; color:#912018; } .t-seats { background:#eef4ff; color:#3538cd; } .t-code { background:#dcfae6; color:#085d3a; } .t-addon { background:#f2f4f7; color:#344054; }
        .stepper { display:flex; align-items:center; border:1.5px solid var(--line); border-radius:12px; overflow:hidden; background:#fff; flex-shrink:0; }
        .stepper button { width:44px; height:44px; border:0; background:#fff; font-size:1.25rem; font-weight:700; color:var(--primary); line-height:1; }
        .stepper button:disabled { color:#c4c9d2; }
        .stepper button:not(:disabled):active { background:var(--soft); }
        .stepper input { width:42px; height:44px; border:0; border-left:1px solid var(--line); border-right:1px solid var(--line); text-align:center; font-weight:800; font-size:1rem; color:var(--ink); -moz-appearance:textfield; }
        .stepper input::-webkit-outer-spin-button, .stepper input::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
        .soldout { color:var(--bad); font-weight:700; font-size:.88rem; }

        /* Forms */
        .form-label { font-size:.85rem; font-weight:700; color:#344054; margin-bottom:.35rem; }
        .form-label .req { color:var(--bad); }
        .form-control, .form-select { border:1px solid #d0d5dd; border-radius:10px; padding:.72rem .9rem; font-size:16px; box-shadow:0 1px 2px rgba(16,24,40,.05); }
        .form-control:focus, .form-select:focus { border-color:var(--primary); box-shadow:0 0 0 4px color-mix(in srgb, var(--primary) 14%, transparent); }
        .form-control.is-invalid { border-color:var(--bad); }
        .hint { color:var(--muted); font-size:.8rem; margin-top:.3rem; }
        .attendee-block { border:1px solid var(--line); border-radius:12px; padding:.9rem 1rem; margin-bottom:.65rem; background:var(--soft); }
        .attendee-block .lbl { font-size:.8rem; font-weight:700; color:var(--primary); margin-bottom:.45rem; }

        /* Donation link card */
        .give-card { display:flex; gap:1rem; align-items:center; background:linear-gradient(135deg, color-mix(in srgb, var(--accent) 16%, white), #fff); border:1px solid color-mix(in srgb, var(--accent) 35%, white); }
        .give-card .ic { width:46px; height:46px; border-radius:12px; background:var(--accent); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.3rem; flex-shrink:0; }
        .give-card .txt { flex:1; min-width:0; }
        .give-card .txt strong { display:block; color:var(--dark); }
        .give-card .txt span { color:var(--muted); font-size:.86rem; }
        .btn-outline-x { display:inline-flex; align-items:center; gap:.35rem; border:1.5px solid var(--dark); color:var(--dark); background:#fff; border-radius:10px; padding:.6rem 1rem; font-weight:700; text-decoration:none; white-space:nowrap; }
        .btn-outline-x:hover { background:var(--dark); color:#fff; }
        .chip { border:1.5px solid var(--line); background:#fff; border-radius:10px; font-weight:700; padding:.55rem .95rem; color:var(--dark); }
        .chip.on { border-color:var(--primary); color:var(--primary); }

        /* Summary */
        .summary { position:sticky; top:16px; padding:0; overflow:hidden; }
        .summary .hd { padding:1.1rem 1.35rem; border-bottom:1px solid var(--line); display:flex; align-items:center; gap:.55rem; }
        .summary .hd h2 { margin:0; font-size:1.1rem; }
        .summary .bd { padding:1.1rem 1.35rem; }
        .sum-event { font-weight:700; color:var(--dark); line-height:1.3; }
        .sum-when { color:var(--muted); font-size:.84rem; margin-top:.2rem; }
        .sum-empty { color:var(--muted); font-size:.9rem; padding:.75rem 0 .25rem; display:flex; gap:.5rem; align-items:center; }
        .sum-line { display:flex; justify-content:space-between; gap:1rem; padding:.3rem 0; font-size:.92rem; }
        .sum-line .muted { color:var(--muted); }
        .sum-line.small { font-size:.84rem; color:var(--muted); }
        .sum-divider { border-top:1px solid var(--line); margin:.75rem 0; }
        .sum-total { display:flex; justify-content:space-between; align-items:baseline; font-weight:800; }
        .sum-total .l { font-size:1.15rem; color:var(--dark); }
        .sum-total .v { font-size:1.6rem; color:var(--dark); letter-spacing:-.01em; }
        .promo-row { display:flex; gap:.5rem; }
        .promo-row .form-control { text-transform:uppercase; }
        .btn-apply { border:1.5px solid var(--dark); background:#fff; color:var(--dark); font-weight:800; border-radius:10px; padding:0 1rem; letter-spacing:.03em; }
        .promo-msg { font-size:.84rem; margin-top:.4rem; font-weight:600; }
        .btn-pay { width:100%; background:var(--primary); color:#fff; border:0; font-weight:800; padding:1rem; border-radius:12px; font-size:1.05rem; margin-top:1rem; display:flex; align-items:center; justify-content:center; gap:.5rem; box-shadow:0 8px 20px color-mix(in srgb, var(--primary) 30%, transparent); }
        .btn-pay:hover { background:color-mix(in srgb, var(--primary) 85%, black); }
        .btn-pay:disabled { background:#98a2b3; box-shadow:none; }
        .pay-note { display:flex; gap:.5rem; align-items:center; justify-content:center; color:var(--muted); font-size:.8rem; margin-top:.75rem; text-align:center; }
        .cards { display:flex; gap:.35rem; justify-content:center; margin-top:.5rem; color:#98a2b3; font-size:1.35rem; }
        .policy { margin-top:1rem; border-top:1px solid var(--line); padding-top:.75rem; }
        .policy summary { cursor:pointer; font-weight:700; font-size:.86rem; color:var(--dark); list-style:none; display:flex; justify-content:space-between; }
        .policy summary::-webkit-details-marker { display:none; }
        .policy summary::after { content:'\F282'; font-family:'bootstrap-icons'; color:var(--muted); transition:transform .15s; }
        .policy[open] summary::after { transform:rotate(180deg); }
        .policy .body { white-space:pre-line; color:var(--muted); font-size:.82rem; margin-top:.5rem; line-height:1.55; }
        .notice { border-radius:12px; padding:.9rem 1.1rem; margin-bottom:1rem; font-size:.92rem; }
        .n-err { background:#fef3f2; color:#912018; border:1px solid #fecdca; } .n-ok { background:#ecfdf3; color:#085d3a; border:1px solid #abefc6; }
        .terms { font-size:.86rem; margin-top:1rem; }
        .terms .form-check-input { width:1.15em; height:1.15em; margin-top:.15em; }
        .hp { position:absolute; left:-9999px; }
        .foot { text-align:center; color:var(--muted); font-size:.8rem; margin-top:1.5rem; }
        .foot a { color:var(--muted); }

        /* Phone bottom bar */
        .mobile-bar { display:none; }
        @media (max-width:991.98px) {
            .summary { position:static; }
            .mobile-bar { display:flex; position:fixed; left:0; right:0; bottom:0; z-index:30; background:#fff; border-top:1px solid var(--line); padding:.7rem 1rem calc(.7rem + env(safe-area-inset-bottom)); gap:.75rem; align-items:center; box-shadow:0 -8px 24px rgba(16,24,40,.08); transform:translateY(110%); transition:transform .2s; }
            .mobile-bar.show { transform:none; }
            .mobile-bar .tot { flex:1; min-width:0; }
            .mobile-bar .tot small { display:block; color:var(--muted); font-size:.75rem; }
            .mobile-bar .tot strong { font-size:1.2rem; color:var(--dark); }
            .mobile-bar button { background:var(--primary); color:#fff; border:0; border-radius:12px; font-weight:800; padding:.8rem 1.3rem; font-size:1rem; }
        }
        @media (max-width:575.98px) {
            body { font-size:14.5px; }
            .page { padding:.75rem .75rem 7rem; }
            .event-card { padding:.8rem; gap:.85rem; align-items:flex-start; }
            .event-card .thumb { width:84px; height:106px; }
            .section { padding:1.1rem; border-radius:12px; }
            .section.summary { padding:0; }
            .summary .hd, .summary .bd { padding-left:1.1rem; padding-right:1.1rem; }
            .progress-steps .lbl { display:none; }
            .give-card { flex-wrap:wrap; }
            .give-card .btn-outline-x { width:100%; justify-content:center; }
            .secure span { display:none; }
        }
        .lightbox { position:fixed; inset:0; background:rgba(10,12,16,.9); display:none; align-items:center; justify-content:center; z-index:50; padding:1rem; }
        .lightbox.show { display:flex; }
        .lightbox img { max-width:100%; max-height:92vh; border-radius:8px; }
    </style>
</head>
<body>
<header class="topbar">
    <div class="inner">
        <a class="brand" href="{{ route('events.show', $event->slug) }}">
            @if($temple['logo'] ?? null)<img src="{{ $temple['logo'] }}" alt="">@endif
            <span>{{ $temple['name'] }}</span>
        </a>
        <div class="secure"><i class="bi bi-lock-fill"></i> <span>Secure checkout</span></div>
    </div>
</header>

<main class="page">
    <a class="back-link" href="{{ route('events.show', $event->slug) }}"><i class="bi bi-chevron-left"></i> Event details</a>
    <div class="event-card">
        @if($eventImage)
        <div class="thumb" id="thumb"><img src="{{ asset($eventImage) }}" alt="{{ $event->event_name }}"></div>
        @endif
        <div style="min-width:0;">
            <h1>{{ $event->event_name }}</h1>
            <div class="event-facts">
                @if($hasSessions)
                    <div class="fact"><i class="bi bi-calendar3"></i><span>{{ $sessions->count() }} session{{ $sessions->count() > 1 ? 's' : '' }} — choose below</span></div>
                @elseif($dateLine)
                    <div class="fact"><i class="bi bi-calendar3"></i><span>{{ $dateLine }}</span></div>
                    @if($timeLine)<div class="fact"><i class="bi bi-clock"></i><span>{{ $timeLine }}</span></div>@endif
                @endif
                @if($event->location)<div class="fact"><i class="bi bi-geo-alt"></i><a href="{{ $mapUrl }}" target="_blank" rel="noopener">{{ $event->location }}</a></div>@endif
            </div>
        </div>
    </div>

    @if(session('error'))<div class="notice n-err"><i class="bi bi-exclamation-circle-fill me-1"></i> {{ session('error') }}</div>@endif
    @if(session('success'))<div class="notice n-ok"><i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="notice n-err"><i class="bi bi-exclamation-circle-fill me-1"></i> {{ $errors->first() }}</div>@endif

    @if($testMode)
        <div class="notice n-err"><i class="bi bi-cone-striped me-1"></i> <strong>Test mode.</strong> Payments on this page go to the Stripe sandbox and no real money is taken. Pay with the test card 4242 4242 4242 4242, any future expiry date and any CVC.</div>
    @endif
    @if(!$selling)
        <div class="section text-center py-5">
            <i class="bi bi-ticket-perforated" style="font-size:2.4rem;color:var(--primary)"></i>
            @if($salesStatus === 'soon')
                <h2 class="mt-3">Tickets will open soon</h2>
                @if($settings->enabled && $settings->online_sales && $settings->sales_open_at && now()->lt($settings->sales_open_at))
                    <p class="sub mb-0">Online booking opens {{ $settings->sales_open_at->format('l j F, g:i A') }}. Please come back then.</p>
                @else
                    <p class="sub mb-0">Online booking for this event hasn't opened yet. Please check back soon.</p>
                @endif
            @else
                <h2 class="mt-3">Ticket sales have closed</h2>
                <p class="sub mb-0">Tickets for this event have been sold and online booking is now closed. Thank you for your support.</p>
            @endif
        </div>
    @elseif($soldOut)
        <div class="section text-center py-4">
            <i class="bi bi-emoji-frown" style="font-size:2.2rem;color:var(--primary)"></i>
            <h2 class="mt-3">Sold out</h2>
            @if($settings->sold_out_action === 'waitlist')
                <p class="sub">Join the waitlist and we'll email you if tickets become available.</p>
                <form method="POST" action="{{ route('event-tickets.waitlist', $event->slug) }}" class="row g-3 justify-content-center text-start" style="max-width:640px;margin:0 auto;">
                    @csrf
                    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off">
                    <div class="col-md-6"><label class="form-label">Name <span class="req">*</span></label><input class="form-control" name="name" required maxlength="255" autocomplete="name"></div>
                    <div class="col-md-6"><label class="form-label">Email <span class="req">*</span></label><input class="form-control" type="email" name="email" required maxlength="255" autocomplete="email"></div>
                    <div class="col-md-6"><label class="form-label">Mobile</label><input class="form-control" type="tel" name="mobile" maxlength="30" autocomplete="tel"></div>
                    <div class="col-md-3"><label class="form-label">How many</label><input class="form-control" type="number" inputmode="numeric" name="quantity" min="1" max="50" value="1" required></div>
                    @if($hasSessions)
                    <div class="col-md-3"><label class="form-label">Session</label><select class="form-select" name="session_id">@foreach($sessions as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-12"><button class="btn-pay" style="max-width:280px;margin:0 auto;">Join the waitlist</button></div>
                </form>
            @else
                <p class="sub mb-0">All tickets have been sold. Thank you for your support.</p>
            @endif
        </div>
        @if($donationLink)
        <div class="section give-card">
            <div class="ic"><i class="bi bi-heart-fill"></i></div>
            <div class="txt"><strong>{{ $settings->donation_addon_label ?: 'Support the temple' }}</strong><span>You can still help with a donation.</span></div>
            <a class="btn-outline-x" href="{{ $donationLink }}">Donate <i class="bi bi-arrow-right"></i></a>
        </div>
        @endif
    @else
    <div class="progress-steps" aria-hidden="true">
        <div class="ps active" id="ps1"><span class="dot">1</span><span class="lbl">Tickets</span></div>
        <div class="ps" id="ps2"><span class="dot">2</span><span class="lbl">Your details</span></div>
        <div class="ps" id="ps3"><span class="dot">3</span><span class="lbl">Review &amp; pay</span></div>
    </div>

    <form method="POST" action="{{ route('event-tickets.checkout', $event->slug) }}" id="buyForm" novalidate>
        @csrf
        <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off">
        <input type="hidden" name="session_id" id="sessionInput" value="{{ old('session_id') }}">
        <div class="row g-3 g-lg-4">
            <div class="col-lg-7 col-xl-8">
                @if($hasSessions)
                <section class="section" id="secSession">
                    <h2><span class="step-label">Step 1:</span> Choose a session</h2>
                    <div class="sub">Pick the date and time you'd like to attend.</div>
                    <div class="session-chips">
                        @foreach($sessions as $s)
                        <button type="button" class="session-chip" data-session="{{ $s->id }}">{{ $s->name }}@if($s->starts_at)<small>{{ $s->starts_at->format('D j M, g:i A') }}</small>@endif</button>
                        @endforeach
                    </div>
                </section>
                @endif

                <section class="section" id="secTickets">
                    <h2><span class="step-label">Step {{ $stepTickets }}:</span> Select tickets</h2>
                    <div class="sub">Choose how many of each ticket you'd like.</div>
                    <div id="ticketList"></div>
                </section>

                <section class="section" id="secDetails">
                    <h2><span class="step-label">Step {{ $stepTickets + 1 }}:</span> Contact details</h2>
                    <div class="sub">Where should we send your tickets?</div>
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label" for="fName">Full name <span class="req">*</span></label><input class="form-control" id="fName" name="customer_name" value="{{ old('customer_name') }}" required maxlength="255" autocomplete="name"></div>
                        <div class="col-md-6"><label class="form-label" for="fEmail">Email address <span class="req">*</span></label><input class="form-control" id="fEmail" type="email" inputmode="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"><div class="hint">Your tickets and receipt are emailed here.</div></div>
                        <div class="col-md-6"><label class="form-label" for="fMobile">Mobile number @if($settings->require_mobile)<span class="req">*</span>@endif</label><input class="form-control" id="fMobile" type="tel" inputmode="tel" name="mobile" value="{{ old('mobile') }}" maxlength="30" autocomplete="tel" placeholder="04xx xxx xxx" {{ $settings->require_mobile ? 'required' : '' }}></div>
                        @foreach($bookingQuestions as $q)
                        <div class="col-md-6">
                            <label class="form-label">{{ $q->label }} @if($q->required)<span class="req">*</span>@endif</label>
                            @include('event-tickets.partials.question-input', ['q' => $q, 'name' => 'answers[' . $q->id . ']', 'value' => old('answers.' . $q->id)])
                        </div>
                        @endforeach
                    </div>
                    <div id="attendeeWrap" class="mt-3" style="display:none;">
                        <div class="form-label mb-2">{{ $settings->attendee_names === 'each' ? 'Who is coming? (a name for each ticket holder)' : 'Attendee details' }}</div>
                        <div id="attendeeList"></div>
                    </div>
                </section>

                @if($settings->donation_addon && $event->acceptsDonationsSwitch())
                <section class="section">
                    <h2><i class="bi bi-heart-fill me-1" style="color:var(--accent)"></i> {{ $settings->donation_addon_label ?: 'Add a donation (optional)' }}</h2>
                    <div class="sub">A donation is separate from your tickets and gets its own donation receipt.</div>
                    <div class="d-flex gap-2 flex-wrap mb-2">
                        @foreach([10, 25, 50, 100] as $amt)<button type="button" class="chip don-chip" data-amt="{{ $amt }}">{{ $sym }}{{ $amt }}</button>@endforeach
                    </div>
                    <input class="form-control" style="max-width:200px;" type="number" inputmode="decimal" min="0" step="1" name="donation" id="donationInput" value="{{ old('donation') }}" placeholder="Other amount">
                </section>
                @elseif($donationLink)
                <section class="section give-card">
                    <div class="ic"><i class="bi bi-heart-fill"></i></div>
                    <div class="txt"><strong>{{ $settings->donation_addon_label ?: 'Support the temple' }}</strong><span>Donations are made separately and receive their own tax receipt.</span></div>
                    <a class="btn-outline-x" href="{{ $donationLink }}" target="_blank" rel="noopener">Donate <i class="bi bi-box-arrow-up-right"></i></a>
                </section>
                @endif
            </div>

            <div class="col-lg-5 col-xl-4">
                <aside class="section summary" id="secSummary">
                    <div class="hd"><i class="bi bi-cart3" style="font-size:1.2rem;color:var(--dark)"></i><h2><span class="step-label d-lg-none">Step {{ $stepTickets + 2 }}:</span> <span class="d-lg-none">Review &amp; pay</span><span class="d-none d-lg-inline">Booking summary</span></h2></div>
                    <div class="bd">
                        <div class="sum-event">{{ $event->event_name }}</div>
                        <div class="sum-when" id="sumWhen">{{ $hasSessions ? 'Choose a session' : trim(($dateLine ?? '') . ($timeLine ? ' · ' . $timeLine : '')) }}</div>
                        <div class="sum-divider"></div>
                        <div id="sumLines"><div class="sum-empty"><i class="bi bi-ticket-perforated"></i> No tickets selected yet.</div></div>

                        <div class="sum-divider"></div>
                        <label class="form-label" for="promoInput">Gift / promotion code</label>
                        <div class="promo-row">
                            <input class="form-control" name="promo_code" id="promoInput" value="{{ old('promo_code', $promo?->code ?? request('code')) }}" maxlength="40" autocomplete="off" placeholder="Code">
                            <button type="button" class="btn-apply" id="promoApply">APPLY</button>
                        </div>
                        <div class="promo-msg" id="promoMsg"></div>

                        <div id="sumTotals" style="display:none;">
                            <div class="sum-divider"></div>
                            <div class="sum-line"><span id="sTicketsLbl">Tickets</span><span id="sSub"></span></div>
                            <div class="sum-line" id="rDisc" style="display:none;"><span>Discount</span><span id="sDisc" style="color:var(--ok)"></span></div>
                            <div class="sum-line" id="rDon" style="display:none;"><span>Donation</span><span id="sDon"></span></div>
                            <div class="sum-line" id="rFee" style="display:none;"><span class="muted">{{ $settings->fee_label }}</span><span id="sFee" class="muted"></span></div>
                            <div class="sum-divider"></div>
                            <div class="sum-total"><span class="l">Total</span><span class="v" id="sTotal"></span></div>
                            <div class="sum-line small" style="justify-content:flex-end;">{{ $currency }}, incl. GST where applicable</div>
                        </div>
                        <div class="notice n-err mt-3 mb-0" id="quoteErr" style="display:none;"></div>

                        @if($settings->terms)
                        <div class="form-check terms">
                            <input class="form-check-input" type="checkbox" name="accept_terms" value="1" id="termsChk" {{ old('accept_terms') ? 'checked' : '' }}>
                            <label class="form-check-label" for="termsChk">I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">terms and conditions</a> and refund policy.</label>
                        </div>
                        @endif
                        <div class="mt-3">@include('partials.recaptcha-widget')</div>
                        <button type="submit" class="btn-pay" id="payBtn" disabled><i class="bi bi-lock-fill"></i> <span id="payLabel">Select tickets</span></button>
                        <div class="pay-note"><i class="bi bi-shield-lock"></i> You'll pay securely on Stripe's payment page. Seats are held for {{ max(30, (int) $settings->hold_minutes) }} minutes.</div>
                        <div class="cards" aria-hidden="true"><i class="bi bi-credit-card-2-front"></i><i class="bi bi-apple"></i><i class="bi bi-google"></i></div>

                        @if($settings->refund_policy)
                        <details class="policy"><summary>Refund policy</summary><div class="body">{{ trim($settings->refund_policy) }}</div></details>
                        @endif
                        <div class="sum-line small mt-2" style="justify-content:flex-start;"><i class="bi bi-info-circle me-1"></i> Ticket purchases are not tax-deductible donations.</div>
                    </div>
                </aside>
                <div class="foot"><a href="{{ route('event-tickets.find', $event->slug) }}">Already booked? Resend my tickets</a></div>
            </div>
        </div>
    </form>

    <div class="mobile-bar" id="mobileBar">
        <div class="tot"><small id="mbCount">0 tickets</small><strong id="mbTotal">{{ $sym }}0.00</strong></div>
        <button type="button" id="mbBtn">Continue</button>
    </div>
    @endif

    <div class="foot">{{ $temple['name'] }}@if($temple['address'] ?? null) · {{ $temple['address'] }}@endif</div>
</main>

@if($eventImage)
<div class="lightbox" id="lightbox"><img src="{{ asset($eventImage) }}" alt="{{ $event->event_name }}"></div>
@endif

@if($settings->terms)
<div class="modal fade" id="termsModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Terms and conditions</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" style="white-space:pre-line;font-size:.92rem;">{{ trim($settings->terms) }}@if($settings->refund_policy)

<strong>Refund policy</strong>
{{ trim($settings->refund_policy) }}@endif</div>
</div></div></div>
@endif

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script>
(function () {
    const thumb = document.getElementById('thumb'), lb = document.getElementById('lightbox');
    if (thumb && lb) {
        thumb.addEventListener('click', function () { lb.classList.add('show'); });
        lb.addEventListener('click', function () { lb.classList.remove('show'); });
    }
})();
</script>
@if($selling && !$soldOut)
<script>
(function () {
    const OFFERS = @json($offers);
    const HAS_SESSIONS = @json($hasSessions);
    const NAMES_EACH = @json($settings->attendee_names === 'each');
    const ATTENDEE_QUESTIONS = {!! json_encode($attendeeQuestions->map(fn ($q) => ['id' => $q->id, 'label' => $q->label, 'type' => $q->field_type, 'required' => (bool) $q->required, 'options' => $q->optionList()])->values(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const SESSION_LABELS = {!! json_encode($sessions->mapWithKeys(fn ($s) => [$s->id => $s->displayName()]), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const QUOTE_URL = {!! json_encode(route('event-tickets.quote', $event->slug), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const CSRF = @json(csrf_token());
    const SYM = @json($sym);
    const REQUIRE_MOBILE = @json((bool) $settings->require_mobile);
    const HAS_TERMS = @json((bool) $settings->terms);
    const OLD_QTY = {!! json_encode((object) old('qty', []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const OLD_ATT = {!! json_encode(old('attendees', []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
    const OLD_SESSION = @json(old('session_id'));
    let unlocked = @json($promo ? array_values((array) $promo->unlocks) : []);
    let session = HAS_SESSIONS ? (OLD_SESSION ? String(OLD_SESSION) : null) : '0';
    const qty = {};
    Object.keys(OLD_QTY).forEach(function (k) { qty[k] = parseInt(OLD_QTY[k], 10) || 0; });
    let lastQuote = null;
    const $ = function (id) { return document.getElementById(id); };

    const money = function (v) { return SYM + Number(v).toFixed(2); };
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); };

    function currentOffer() { return session === null ? [] : (OFFERS[session] || []); }
    function maxFor(t) { return Math.min(t.max || 99, t.remaining == null ? 99 : t.remaining); }
    function ticketCount() { return currentOffer().reduce(function (n, t) { return n + (qty[t.id] || 0); }, 0); }

    function renderTickets() {
        const list = $('ticketList');
        const offer = currentOffer().filter(function (t) { return !t.hidden || unlocked.indexOf(t.id) !== -1; });
        if (session === null) { list.innerHTML = '<p class="sub mb-0">Choose a session first.</p>'; return; }
        if (!offer.length) { list.innerHTML = '<p class="sub mb-0">No tickets are on sale for this session.</p>'; return; }
        list.innerHTML = offer.map(function (t) {
            const q = qty[t.id] || 0;
            const out = t.remaining === 0;
            const max = maxFor(t);
            let tags = '';
            if (t.early_bird) { tags += '<span class="tag t-early">Early bird' + (t.early_bird_until ? ' until ' + esc(t.early_bird_until) : '') + '</span>'; }
            if (t.seats > 1) { tags += '<span class="tag t-seats">Admits ' + t.seats + '</span>'; }
            if (t.seats === 0) { tags += '<span class="tag t-addon">Add-on</span>'; }
            if (t.hidden) { tags += '<span class="tag t-code">Unlocked</span>'; }
            if (!out && t.remaining != null && t.remaining <= 10) { tags += '<span class="tag t-low">Only ' + t.remaining + ' left</span>'; }
            const price = t.price > 0 ? money(t.price) : '<span class="free">Free</span>';
            return '<div class="tt' + (q > 0 ? ' selected' : '') + '"><div class="tt-info"><div class="tt-name">' + esc(t.name) + tags + '</div>'
                + (t.description ? '<div class="tt-desc">' + esc(t.description) + '</div>' : '')
                + (t.seats > 1 ? '<div class="tt-desc">' + esc(t.seat_labels.join(' · ')) + '</div>' : '')
                + '<div class="tt-price">' + price + (t.early_bird && t.full_price > t.price ? '<s>' + money(t.full_price) + '</s>' : '') + '</div></div>'
                + (out ? '<span class="soldout">Sold out</span>'
                    : '<div class="stepper" role="group" aria-label="' + esc(t.name) + ' quantity"><button type="button" aria-label="Remove one" data-d="-1" data-id="' + t.id + '"' + (q <= 0 ? ' disabled' : '') + '>−</button>'
                    + '<input type="number" inputmode="numeric" aria-label="Quantity" name="qty[' + t.id + ']" value="' + q + '" min="0" max="' + max + '" data-id="' + t.id + '">'
                    + '<button type="button" aria-label="Add one" data-d="1" data-id="' + t.id + '"' + (q >= max ? ' disabled' : '') + '>+</button></div>')
                + '</div>';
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
        const wrap = $('attendeeWrap'), listEl = $('attendeeList');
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
                html += '<div class="col-md-6"><input class="form-control" data-keep name="' + nm + '" placeholder="Full name" maxlength="255" autocomplete="off" value="' + esc(keep[nm] != null ? keep[nm] : (oldA.name || '')) + '"></div>';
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

    // ---- progress + checks
    function detailsComplete() {
        const name = $('fName').value.trim(), email = $('fEmail').value.trim(), mob = $('fMobile').value.trim();
        return name !== '' && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) && (!REQUIRE_MOBILE || mob.length >= 8);
    }
    function updateProgress() {
        const hasTickets = ticketCount() > 0;
        const det = detailsComplete();
        $('ps1').className = 'ps ' + (hasTickets ? 'done' : 'active');
        $('ps2').className = 'ps ' + (hasTickets && det ? 'done' : (hasTickets ? 'active' : ''));
        $('ps3').className = 'ps ' + (hasTickets && det ? 'active' : '');
        updatePayButton();
        updateMobileBar();
    }
    function updatePayButton() {
        const btn = $('payBtn');
        if (!lastQuote || ticketCount() === 0) { btn.disabled = true; $('payLabel').textContent = 'Select tickets'; return; }
        btn.disabled = false;
        $('payLabel').textContent = lastQuote.total > 0 ? 'Pay ' + money(lastQuote.total) : 'Book free tickets';
    }
    function updateMobileBar() {
        const n = ticketCount();
        const bar = $('mobileBar');
        bar.classList.toggle('show', n > 0 && !payVisible);
        $('mbCount').textContent = n + (n === 1 ? ' ticket' : ' tickets');
        $('mbTotal').textContent = lastQuote ? money(lastQuote.total) : '…';
        $('mbBtn').textContent = detailsComplete() ? 'Review & pay' : 'Continue';
    }

    // ---- live price
    let quoteTimer = null, quoteSeq = 0;
    function requestQuote() { clearTimeout(quoteTimer); quoteTimer = setTimeout(doQuote, 250); }
    function doQuote() {
        const lines = currentOffer().filter(function (t) { return (qty[t.id] || 0) > 0; });
        const err = $('quoteErr');
        if (!lines.length) {
            lastQuote = null;
            $('sumLines').innerHTML = '<div class="sum-empty"><i class="bi bi-ticket-perforated"></i> No tickets selected yet.</div>';
            $('sumTotals').style.display = 'none';
            err.style.display = 'none';
            updateProgress();
            return;
        }
        $('sumLines').innerHTML = lines.map(function (t) {
            return '<div class="sum-line"><span>' + esc(t.name) + ' <span class="muted">× ' + qty[t.id] + '</span></span><span>' + (t.price > 0 ? money(qty[t.id] * t.price) : 'Free') + '</span></div>';
        }).join('');
        const body = new URLSearchParams();
        lines.forEach(function (t) { body.set('qty[' + t.id + ']', qty[t.id]); });
        if (HAS_SESSIONS && session) { body.set('session_id', session); }
        body.set('promo_code', $('promoInput').value.trim());
        const don = $('donationInput');
        if (don) { body.set('donation', don.value || 0); }
        const seq = ++quoteSeq;
        fetch(QUOTE_URL, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
            .then(function (r) { return r.json(); })
            .then(function (q) {
                if (seq !== quoteSeq) { return; }
                if (!q.ok) { lastQuote = null; err.textContent = q.message; err.style.display = ''; $('sumTotals').style.display = 'none'; updateProgress(); return; }
                lastQuote = q;
                err.style.display = 'none';
                $('sumTotals').style.display = '';
                $('sTicketsLbl').textContent = q.tickets === 1 ? 'Tickets × 1' : 'Tickets × ' + q.tickets;
                $('sSub').textContent = money(q.subtotal);
                $('rDisc').style.display = q.discount > 0 ? '' : 'none';
                $('sDisc').textContent = '− ' + money(q.discount);
                $('rDon').style.display = q.donation > 0 ? '' : 'none';
                $('sDon').textContent = money(q.donation);
                $('rFee').style.display = q.fee > 0 ? '' : 'none';
                $('sFee').textContent = money(q.fee);
                $('sTotal').textContent = money(q.total);
                updateProgress();
            })
            .catch(function () { if (seq === quoteSeq) { err.textContent = 'Could not check the price. Please try again.'; err.style.display = ''; } });
    }

    function changed() { renderTickets(); renderAttendees(); requestQuote(); updateProgress(); }

    $('ticketList').addEventListener('click', function (e) {
        const b = e.target.closest('button[data-d]');
        if (!b) { return; }
        const id = b.dataset.id;
        const t = currentOffer().find(function (x) { return String(x.id) === id; });
        const max = maxFor(t);
        let next = (qty[id] || 0) + parseInt(b.dataset.d, 10);
        if (next > 0 && next < t.min) { next = parseInt(b.dataset.d, 10) > 0 ? t.min : 0; }
        qty[id] = Math.max(0, Math.min(max, next));
        changed();
    });
    $('ticketList').addEventListener('change', function (e) {
        if (!e.target.matches('input[data-id]')) { return; }
        const t = currentOffer().find(function (x) { return String(x.id) === e.target.dataset.id; });
        qty[e.target.dataset.id] = Math.max(0, Math.min(maxFor(t), parseInt(e.target.value, 10) || 0));
        changed();
    });
    document.querySelectorAll('.session-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            document.querySelectorAll('.session-chip').forEach(function (c) { c.classList.remove('active'); });
            chip.classList.add('active');
            session = chip.dataset.session;
            $('sessionInput').value = session;
            $('sumWhen').textContent = SESSION_LABELS[session] || '';
            Object.keys(qty).forEach(function (k) { qty[k] = 0; });
            changed();
        });
        if (session && chip.dataset.session === session) { chip.classList.add('active'); $('sessionInput').value = session; $('sumWhen').textContent = SESSION_LABELS[session] || ''; }
    });
    function applyPromo() {
        const code = $('promoInput').value.trim();
        const url = new URL(window.location.href);
        if (code) { url.searchParams.set('code', code); } else { url.searchParams.delete('code'); }
        // Reload so any tickets the code unlocks appear; chosen quantities are kept.
        Object.keys(qty).forEach(function (k) { if (qty[k] > 0) { url.searchParams.set('q' + k, qty[k]); } });
        window.location.href = url.toString();
    }
    $('promoApply').addEventListener('click', applyPromo);
    $('promoInput').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyPromo(); } });
    // Quantities carried over a promo reload.
    new URLSearchParams(window.location.search).forEach(function (v, k) { if (/^q\d+$/.test(k) && !(k.slice(1) in qty)) { qty[k.slice(1)] = parseInt(v, 10) || 0; } });

    const don = $('donationInput');
    if (don) {
        don.addEventListener('input', function () { document.querySelectorAll('.don-chip').forEach(function (c) { c.classList.toggle('on', c.dataset.amt === don.value); }); requestQuote(); });
        document.querySelectorAll('.don-chip').forEach(function (c) { c.addEventListener('click', function () { don.value = don.value === c.dataset.amt ? '' : c.dataset.amt; don.dispatchEvent(new Event('input')); }); });
    }
    ['fName', 'fEmail', 'fMobile'].forEach(function (id) { $(id).addEventListener('input', function () { $(id).classList.remove('is-invalid'); updateProgress(); }); });

    function firstProblem() {
        if (ticketCount() === 0) { return { el: $('secTickets'), msg: null }; }
        if ($('fName').value.trim() === '') { return { el: $('fName'), msg: 'Please enter your name.' }; }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test($('fEmail').value.trim())) { return { el: $('fEmail'), msg: 'Please enter a valid email address.' }; }
        if (REQUIRE_MOBILE && $('fMobile').value.trim().length < 8) { return { el: $('fMobile'), msg: 'Please enter your mobile number.' }; }
        return null;
    }
    $('mbBtn').addEventListener('click', function () {
        const p = firstProblem();
        if (p && p.el.tagName === 'INPUT') { p.el.classList.add('is-invalid'); p.el.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(function () { p.el.focus({ preventScroll: true }); }, 350); return; }
        if (p) { p.el.scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
        $('secSummary').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    $('buyForm').addEventListener('submit', function (e) {
        const btn = $('payBtn');
        const p = firstProblem();
        if (btn.disabled || p) {
            e.preventDefault();
            if (p && p.el.tagName === 'INPUT') { p.el.classList.add('is-invalid'); p.el.focus(); }
            if (p && p.msg) { $('quoteErr').textContent = p.msg; $('quoteErr').style.display = ''; }
            return;
        }
        if (HAS_TERMS && !$('termsChk').checked) {
            e.preventDefault();
            $('quoteErr').textContent = 'Please agree to the terms and conditions.';
            $('quoteErr').style.display = '';
            $('termsChk').focus();
            return;
        }
        btn.disabled = true;
        $('payLabel').textContent = 'Please wait…';
    });

    // Hide the phone bar while the summary's own Pay button is on screen.
    let payVisible = false;
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) { payVisible = entries[0].isIntersecting; updateMobileBar(); }, { threshold: 0.2 }).observe($('payBtn'));
    }

    @if($promo && $promo->unusableReason() === null)
    $('promoMsg').innerHTML = '<span style="color:var(--ok);"><i class="bi bi-check-circle-fill"></i> Code {{ $promo->code }} applied</span>';
    @elseif(request('code'))
    $('promoMsg').innerHTML = '<span style="color:var(--bad);"><i class="bi bi-x-circle-fill"></i> {{ $promo ? $promo->unusableReason() : 'That code was not found.' }}</span>';
    @endif
    changed();
})();
</script>
@endif
</body>
</html>
