<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Donate · {{ $event->event_name }} | {{ $temple['name'] }}</title>
    <link rel="icon" type="image/gif" href="{{ $temple['logo'] }}">
    <link href="{{ asset('vendor/fonts/dm-sans-playfair/dm-sans-playfair.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <style>
        :root { --primary: {{ $eventTheme['primary'] }}; --accent: {{ $eventTheme['accent'] }}; --dark: {{ $eventTheme['dark'] }}; --cream: {{ $eventTheme['body'] }}; --ink:#25231f; --muted:#716c64; --line:#e9e1d5; --serif:'Playfair Display',Georgia,serif; --sans:'DM Sans',sans-serif; }
        * { box-sizing:border-box; } html { scroll-behavior:smooth; } body { margin:0; color:var(--ink); background:var(--cream); font-family:var(--sans); } h1,h2,h3 { font-family:var(--serif); }
        #donate-now { scroll-margin-top:20px; }

        .event-header-banner { line-height:0; margin-bottom:2rem; }
        .event-header-banner img { width:100%; height:auto; display:block; border-radius:10px; box-shadow:0 16px 35px rgba(37,35,31,.1); }
        .event-hero { background:var(--dark); color:#fff; padding:2.5rem 0 3rem; position:relative; overflow:hidden; }
        .event-hero .kicker { color:var(--accent); font-weight:700; font-size:.8rem; letter-spacing:.15em; text-transform:uppercase; }
        .event-hero h1 { font-size:clamp(1.9rem,4vw,3rem); margin:.6rem 0 1rem; }
        .event-hero .hero-tagline { font-size:1.1rem; color:#e8e4d8; max-width:640px; margin-bottom:1.25rem; }
        .event-meta { display:flex; flex-wrap:wrap; gap:1.5rem; color:#e8e4d8; }
        .event-meta span i { color:var(--accent); margin-right:.4rem; }
        .raised-pill { background:rgba(255,255,255,.12); border-radius:999px; padding:.6rem 1.2rem; display:inline-flex; gap:.5rem; align-items:center; margin-top:1.25rem; margin-right:.75rem; }
        .btn-donate-hero { display:inline-flex; align-items:center; gap:.5rem; background:linear-gradient(135deg, var(--primary), color-mix(in srgb, var(--primary) 55%, black)); color:#fff; font-weight:800; font-size:1.05rem; padding:.85rem 1.75rem; border-radius:8px; text-decoration:none; margin-top:1.25rem; box-shadow:0 14px 30px rgba(0,0,0,.25); transition:transform .15s; }
        .btn-donate-hero:hover { color:#fff; transform:translateY(-2px); }
        .closed-badge { display:inline-flex; align-items:center; gap:.5rem; background:rgba(255,255,255,.1); color:#e8e4d8; font-weight:700; font-size:.95rem; padding:.75rem 1.5rem; border-radius:999px; margin-top:1.25rem; border:1px solid rgba(255,255,255,.22); }

        /* Plain, information-first contact cards — replaces an earlier gradient-capsule
           pill design that read as more decorative than a phone number list needs to. */
        .contact-card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:1.75rem; margin-bottom:2.5rem; box-shadow:0 16px 35px rgba(37,35,31,.08); }
        .contact-card-head { display:flex; align-items:center; gap:.85rem; }
        .contact-card-icon { width:44px; height:44px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.1rem; flex-shrink:0; }
        .contact-card-head h2 { font-size:1.35rem; color:var(--primary); margin:0; }
        .contact-card-sub { color:var(--muted); font-size:.92rem; margin:.5rem 0 1.25rem; }
        .contact-rows { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; }
        @media (max-width:576px) { .contact-rows { grid-template-columns:1fr; } }
        {{-- Plain white card, no tinted background or coloured ring competing with the avatar —
             the phone number itself is now the tap-to-call target, so the separate circular
             Call button (redundant with the number already shown) is gone too. --}}
        .contact-row { display:flex; align-items:center; gap:.85rem; background:#fff; border:1px solid var(--line); border-radius:10px; padding:.75rem .95rem; transition:border-color .15s, box-shadow .15s; }
        .contact-row:hover { border-color:var(--primary); box-shadow:0 6px 16px rgba(37,35,31,.08); }
        .contact-row-avatar { width:40px; height:40px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.05rem; flex-shrink:0; }
        .contact-row-info { flex:1; min-width:0; }
        .contact-row-name { color:var(--dark); font-weight:700; font-size:.92rem; }
        .contact-row-phone { display:inline-block; margin-top:1px; color:var(--primary); font-weight:600; font-size:.86rem; text-decoration:none; }
        .contact-row-phone:hover { text-decoration:underline; }

        .section-pad { padding:4rem 0; }
        /* No background/shadow/padding of its own any more — .donate-anchor-body (its parent)
           already provides the inset, and it just lays out the method-info panel and the
           group-cards inside it, which carry their own visual weight. A second box around
           all of them was redundant double-framing once those existed. */
        .donate-tabs-card { padding: 0; }
        .donate-method-tabs .nav-link { border-radius:8px; color:var(--ink); font-weight:600; font-size:.85rem; padding:.55rem 1.1rem; border:1px solid var(--line); margin-right:.5rem; }
        .donate-method-tabs .nav-link.active { background:var(--primary); color:#fff; border-color:var(--primary); }
        .donation-bank-card { background:color-mix(in srgb, var(--accent) 18%, white); border-top:4px solid var(--primary); border-radius:8px; padding:1.5rem; }
        .bank-label { display:block; color:var(--muted); font-size:.72rem; font-weight:700; letter-spacing:.1em; text-transform:uppercase; margin-bottom:.3rem; }
        .bank-value { display:block; color:var(--dark); font-size:1.05rem; }
        .locked-event-badge { background:color-mix(in srgb, var(--accent) 18%, white); border-radius:6px; padding:.75rem 1rem; font-weight:700; color:var(--dark); }
        .donation-form label { font-size:.76rem; font-weight:700; letter-spacing:.03em; color:var(--dark); margin-bottom:.35rem; display:inline-block; }
        .donation-form .form-control,.donation-form .form-select {
            border:1.5px solid var(--line); border-radius:8px; padding:.7rem .9rem; font-size:.97rem; color:var(--ink);
            background:color-mix(in srgb, var(--line) 20%, white); transition:border-color .15s ease, box-shadow .15s ease, background .15s ease;
        }
        .donation-form .form-control:hover,.donation-form .form-select:hover { border-color:color-mix(in srgb, var(--primary) 45%, var(--line)); }
        .donation-form .form-control:focus,.donation-form .form-select:focus {
            border-color:var(--primary); background:#fff; outline:none;
            box-shadow:0 0 0 4px color-mix(in srgb, var(--primary) 16%, transparent);
        }
        .donation-form .form-control::placeholder { color:color-mix(in srgb, var(--muted) 85%, transparent); }
        .donation-form textarea.form-control { min-height:90px; }
        .donation-form .btn { background:linear-gradient(135deg, var(--primary), color-mix(in srgb, var(--primary) 55%, black)); border-color:var(--primary); color:#fff; font-weight:700; border-radius:8px; transition:transform .15s ease, box-shadow .15s ease; }
        .donation-form .btn:hover { transform:translateY(-1px); box-shadow:0 10px 22px color-mix(in srgb, var(--primary) 35%, transparent); }

        /* Equal-width segmented control instead of Bootstrap's default wrapping pill list —
           there are always exactly 3 payment methods here, so a fixed 3-column grid keeps
           them on one row at every width down to a small phone, rather than each pill
           claiming only its own content width and wrapping onto its own line once two no
           longer fit side by side (what happens with the default nav-pills flex-wrap). */
        .donate-method-tabs { display:grid !important; grid-template-columns:repeat(3, 1fr); align-items:stretch; gap:.5rem; margin-right:0 !important; }
        .donate-method-tabs .nav-item { width:100%; display:flex; }
        .donate-method-tabs .nav-link {
            width:100%; flex:1 0 auto; margin-right:0 !important; display:flex; flex-direction:column; align-items:center;
            justify-content:center; gap:.25rem; text-align:center; white-space:normal; line-height:1.2; min-height:84px;
            box-sizing:border-box;
        }
        .donate-method-tabs .nav-link i { margin:0 !important; font-size:1.05rem; }
        .donate-method-tabs .nav-link .badge { margin-left:0 !important; }

        .festival-brief { background:#fff; border:1px solid var(--line); border-left:4px solid var(--accent); border-radius:8px; padding:1.25rem 1.5rem; margin-bottom:2.5rem; box-shadow:0 12px 30px rgba(37,35,31,.06); }

        .event-story { background:#fff; border-radius:14px; padding:2rem clamp(1.25rem,4vw,2.5rem); margin-bottom:2.5rem; box-shadow:0 16px 35px rgba(37,35,31,.08); }
        .event-story .story-lead { font-family:var(--serif); font-size:1.4rem; line-height:1.5; color:var(--dark); margin-bottom:1.5rem; }
        .event-story .story-body p { color:var(--ink); line-height:1.85; margin-bottom:1.15rem; font-size:1.02rem; }
        .story-callout { background:linear-gradient(135deg, color-mix(in srgb, var(--accent) 22%, white), color-mix(in srgb, var(--accent) 8%, white)); border-radius:10px; padding:1.5rem 1.75rem; margin-top:1.5rem; border-left:4px solid var(--primary); }
        .story-callout p { font-family:var(--serif); font-style:italic; font-size:1.15rem; color:var(--dark); margin:0 0 1rem; line-height:1.6; }

        .section-heading { display:flex; align-items:center; gap:.75rem; margin-bottom:1.25rem; }
        .section-heading .icon-badge { width:42px; height:42px; border-radius:12px; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.1rem; flex-shrink:0; }
        .section-heading h2 { font-size:1.4rem; color:var(--dark); margin:0; }
        .section-subnote { color:var(--muted); font-size:.85rem; margin:-.75rem 0 1.25rem; }

        .gallery-section { margin-bottom:2.5rem; }
        .gallery-grid { display:grid; grid-template-columns:repeat(2, 1fr); gap:1rem; }
        @media (max-width:576px) { .gallery-grid { grid-template-columns:1fr; } }
        .gallery-item { position:relative; border-radius:10px; overflow:hidden; box-shadow:0 12px 28px rgba(37,35,31,.1); cursor:zoom-in; background:#fff; }
        .gallery-item img { width:100%; height:220px; object-fit:cover; display:block; transition:transform .3s; }
        .gallery-item:hover img { transform:scale(1.04); }
        .gallery-item .gallery-caption { position:absolute; bottom:0; left:0; right:0; background:linear-gradient(0deg, rgba(0,0,0,.65), transparent); color:#fff; font-size:.78rem; font-weight:600; padding:1.5rem .8rem .5rem; }
        .gallery-lightbox { position:fixed; inset:0; background:rgba(15,13,10,.92); display:none; align-items:center; justify-content:center; z-index:1000; padding:2rem; }
        .gallery-lightbox.show { display:flex; }
        .gallery-lightbox img { max-width:100%; max-height:88vh; border-radius:8px; box-shadow:0 20px 50px rgba(0,0,0,.4); }
        .gallery-lightbox .lightbox-close { position:absolute; top:1.5rem; right:1.5rem; color:#fff; font-size:2rem; background:none; border:none; cursor:pointer; line-height:1; }

        .donation-intro { margin-bottom:1.75rem; }
        .donation-intro h2 { font-size:1.5rem; color:var(--dark); margin:0 0 .5rem; }
        .donation-intro p { color:var(--muted); line-height:1.75; }
        .donation-tier-options { display:flex; flex-direction:column; gap:.6rem; }
        .donation-tier-option { border:1px solid var(--line); border-radius:8px; padding:.85rem 1rem; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.6rem; }
        .donation-tier-option:has(input:checked), .donation-tier-option.selected { border-color:var(--primary); background:color-mix(in srgb, var(--primary) 8%, white); }
        .tier-option-label { display:flex; align-items:center; gap:.7rem; cursor:pointer; margin:0; flex:1; min-width:200px; }
        .tier-option-text { display:flex; flex-direction:column; }
        .tier-amount { color:var(--muted); font-size:.8rem; }
        .tier-qty-wrap { display:flex; align-items:center; }
        .tier-qty-input, .tier-free-amount-input { width:100px; }
        .event-flyer img { border-radius:10px; box-shadow:0 16px 35px rgba(37,35,31,.1); }

        .donate-section-anchor { background:#fff; border-radius:14px; box-shadow:0 20px 50px rgba(37,35,31,.1); border:1px solid var(--line); }
        .donate-section-anchor .section-heading h2 { font-size:1.75rem; }
        .donate-anchor-body { padding:2.5rem; }

        /* Mobile pass — the desktop paddings/sizes above were tuned for a wide viewport and
           feel oversized once everything is a single narrow column; this tightens spacing,
           imagery and type across every card on the page for a phone screen, without
           changing any content, field, or behaviour. */
        @media (max-width:640px) {
            .event-hero { padding:1.85rem 0 2.1rem; }
            .event-hero h1 { margin:.5rem 0 .85rem; }
            .event-meta { gap:.9rem; font-size:.92rem; }
            .raised-pill { padding:.5rem 1rem; font-size:.92rem; }
            .btn-donate-hero, .closed-badge { width:100%; justify-content:center; padding:.8rem 1.25rem; }

            .section-pad { padding:2.25rem 0; }
            .event-header-banner { margin-bottom:1.5rem; }

            .festival-brief { padding:1rem 1.15rem; margin-bottom:1.75rem; }
            .event-story { padding:1.5rem 1.15rem; margin-bottom:1.75rem; border-radius:12px; }
            .event-story .story-lead { font-size:1.18rem; margin-bottom:1.1rem; }
            .event-story .story-body p { font-size:.97rem; line-height:1.75; }
            .story-callout { padding:1.15rem 1.25rem; margin-top:1.1rem; }
            .story-callout p { font-size:1.02rem; }

            .section-heading { gap:.6rem; margin-bottom:1rem; }
            .section-heading .icon-badge { width:36px; height:36px; font-size:.95rem; border-radius:10px; }
            .section-heading h2 { font-size:1.18rem; }
            .gallery-section { margin-bottom:1.75rem; }
            .gallery-item img { height:170px; }

            .donation-bank-card { padding:1.1rem; }
            .contact-card { padding:1.15rem; margin-bottom:1.75rem; border-radius:12px; }
            .contact-card-icon { width:38px; height:38px; font-size:1rem; }
            .contact-card-head h2 { font-size:1.15rem; }

            /* These two cards used to nest 1.25–1.35rem of padding inside each other, on top
               of the .container's own side padding — three stacked insets squeezing the
               actual form down to a narrow column in the middle of the screen. Cut right
               back so the form stretches much closer to the screen edges, the way a phone
               checkout normally does. */
            .container { padding-left:12px; padding-right:12px; }
            .donate-section-anchor { border-radius:12px; }
            .donate-anchor-body { padding:1rem .7rem; }
            .donate-section-anchor .section-heading h2 { font-size:1.3rem; }
            .donate-method-tabs .nav-link { font-size:.7rem; padding:.5rem .25rem; min-height:76px; }

            /* Equal thirds instead of flex-wrap's content-width pills, so a short amount
               ("101") and a long one ("2001") line up the same instead of the last chip
               being left to wrap onto its own half-empty row. */
            .quick-amount-row { display:grid !important; grid-template-columns:repeat(3, 1fr); }
            .quick-amount-chip { width:100%; padding:.6rem .5rem; font-size:.85rem; }
            .donation-tier-option { padding:.75rem .85rem; }
            .tier-option-label { min-width:0; }

            .event-flyer { margin-top:2.5rem !important; }
        }

        /* The Google reCAPTCHA checkbox has a fixed intrinsic width (~304px) that doesn't
           shrink on its own — past this point the donate card's own inner width drops below
           that, so without this it's the one element that pushes the whole page into
           horizontal scroll. Scaled down rather than hidden/clipped, so it stays fully
           usable; the negative margin below it removes the empty space the scale leaves
           behind (its box keeps the original, unscaled height). */
        @media (max-width:360px) {
            .g-recaptcha { transform:scale(0.86); transform-origin:0 0; margin-bottom:-14px !important; }
        }
        .coming-soon-card .donate-anchor-body { padding:2.5rem 1.5rem; }
        .coming-soon-icon { width:58px; height:58px; border-radius:16px; background:var(--primary); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:1.6rem; margin-bottom:1rem; }
        .coming-soon-title { font-weight:800; font-size:1.9rem; color:var(--dark); margin-bottom:.6rem; }
        @media (max-width:576px) { .coming-soon-title { font-size:1.4rem; } }
    </style>
</head>
<body>
    <div class="event-hero">
        <div class="container">
            @php $detailsOnly = $event->isDetailsOnly(); $ticketsOnSale = \App\Services\EventTicketAccess::sellingOnline($event); @endphp
            <div class="kicker">{{ $detailsOnly ? 'Event' : 'Event Donation' }}</div>
            <h1>{{ $event->event_name }}</h1>
            <div class="event-meta">
                @if($event->date_tbc)
                    <span><i class="bi bi-calendar-event"></i>Date to be confirmed</span>
                @else
                    <span><i class="bi bi-calendar-event"></i>{{ date('d M Y', strtotime($event->event_date)) }}</span>
                    @if($event->start_time)<span><i class="bi bi-clock"></i>{{ date('g:i A', strtotime($event->start_time)) }}</span>@endif
                @endif
                @if($event->location)<span><i class="bi bi-geo-alt"></i>{{ $event->location }}</span>@endif
            </div>
            <div>
                @if($event->show_donation_summary)
                    <div class="raised-pill"><i class="bi bi-heart-fill" style="color:var(--accent)"></i> {{ $temple['currency'] }} {{ number_format($raised, 2) }} raised so far</div>
                @endif
            </div>
            @if($detailsOnly && !$ticketsOnSale)
                <a href="#coming-soon" class="btn-donate-hero" style="background:var(--accent); color:var(--dark);"><i class="bi bi-stars"></i> Tickets coming soon</a>
            @elseif($isClosed)
                <span class="closed-badge"><i class="bi bi-lock-fill"></i> Donations Closed</span>
            @else
                <a href="#donate-now" class="btn-donate-hero"><i class="bi bi-hand-thumbs-up-fill"></i> Donate Now</a>
            @endif
            @if($ticketsOnSale)
                <a href="{{ route('event-tickets.show', $event->slug) }}" class="btn-donate-hero" style="background:#fff; color:#1f2937;"><i class="bi bi-ticket-perforated-fill"></i> Buy Tickets</a>
            @endif
        </div>
    </div>

    <div class="section-pad">
        <div class="container" style="max-width:800px;">
            @if($event->header_image)
                <div class="event-header-banner">
                    <img src="{{ asset($event->header_image) }}" alt="{{ $event->event_name }}">
                </div>
            @endif

            @php
                $storyParagraphs = $event->description ? array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', trim($event->description))))) : [];
            @endphp

            @if(count($storyParagraphs) > 1)
                <div class="event-story">
                    <p class="story-lead">{{ $storyParagraphs[0] }}</p>
                    <div class="story-body">
                        @foreach(array_slice($storyParagraphs, 1, -1) as $para)
                            <p>{{ $para }}</p>
                        @endforeach
                    </div>
                    <div class="story-callout">
                        <p>&ldquo;{{ end($storyParagraphs) }}&rdquo;</p>
                        @unless($detailsOnly)
                        <a href="#donate-now" class="btn-donate-hero" style="box-shadow:none; padding:.7rem 1.5rem; font-size:.95rem;"><i class="bi bi-hand-thumbs-up-fill"></i> Donate Now</a>
                        @endunless
                    </div>
                </div>
            @elseif($event->description)
                <div class="festival-brief">
                    <div class="section-kicker" style="color:var(--primary);font-weight:700;font-size:.72rem;letter-spacing:.1em;text-transform:uppercase;">About this event</div>
                    <p class="mb-0 mt-1" style="color:var(--ink);">{{ $event->description }}</p>
                </div>
            @endif

            @if($event->galleryImages())
                <div class="gallery-section">
                    <div class="section-heading">
                        <div class="icon-badge"><i class="bi bi-images"></i></div>
                        <h2>Tentative Renovation Plans</h2>
                    </div>
                    <div class="section-subnote">Visual drafts of the proposed renovation — designs are indicative only and subject to change.</div>
                    <div class="gallery-grid">
                        @foreach($event->galleryImages() as $i => $imagePath)
                        <div class="gallery-item" onclick="openGalleryLightbox('{{ asset($imagePath) }}')">
                            <img src="{{ asset($imagePath) }}" alt="Tentative renovation plan {{ $i + 1 }}" loading="lazy">
                            <div class="gallery-caption">Visual Draft {{ $i + 1 }}</div>
                        </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @php
                // A details-only page is for an event that may be away from the temple, so
                // its location card shows the event's own venue.
                $locationText = $detailsOnly ? ($event->location ?: $temple['address']) : $temple['address'];
            @endphp
            @if($detailsOnly && $event->flyer_image)
                <div class="event-flyer mb-4 text-center">
                    <img src="{{ asset($event->flyer_image) }}" class="img-fluid" alt="{{ $event->event_name }} flyer">
                </div>
            @endif

            @if((!$detailsOnly && $event->qr_code_image) || $locationText)
                <div class="row g-3 mb-4">
                    @if(!$detailsOnly && $event->qr_code_image)
                    <div class="col-md-4">
                        <div class="donation-bank-card text-center h-100 d-flex flex-column justify-content-center">
                            <img src="{{ asset($event->qr_code_image) }}" alt="Scan to donate" class="img-fluid mb-2" style="max-width:160px; margin:0 auto;">
                            <span class="bank-label mb-0">Scan to donate online</span>
                        </div>
                    </div>
                    @endif
                    @if($locationText)
                    <div class="col-md-{{ !$detailsOnly && $event->qr_code_image ? 8 : 12 }}">
                        <div class="donation-bank-card h-100">
                            <span class="bank-label">Location</span>
                            <span class="bank-value mb-0" style="display:block;">{{ $locationText }}</span>
                        </div>
                    </div>
                    @endif
                </div>
            @endif

            @if($event->contactList())
                <div class="contact-card">
                    <div class="contact-card-head">
                        <span class="contact-card-icon"><i class="bi bi-telephone-fill"></i></span>
                        <h2>Contact</h2>
                    </div>
                    <p class="contact-card-sub">For any enquiries or assistance, please contact:</p>
                    <div class="contact-rows">
                        @foreach($event->contactList() as $contact)
                        <div class="contact-row">
                            <span class="contact-row-avatar"><i class="bi bi-person-fill"></i></span>
                            <div class="contact-row-info">
                                <div class="contact-row-name">{{ $contact['name'] }}</div>
                                @if($contact['phone'])<a class="contact-row-phone" href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}">{{ $contact['phone'] }}</a>@endif
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($detailsOnly)
            <div id="coming-soon" class="donate-section-anchor coming-soon-card">
                <div class="donate-anchor-body text-center">
                    <div class="coming-soon-icon"><i class="bi bi-ticket-perforated-fill"></i></div>
                    @if($ticketsOnSale)
                    <h2 class="coming-soon-title">Tickets are on sale now</h2>
                    <p style="color:var(--muted);">More details coming soon.@if($event->contactList()) For enquiries, please call the contacts above.@endif</p>
                    <a href="{{ route('event-tickets.show', $event->slug) }}" class="btn-donate-hero" style="margin-top:.25rem;"><i class="bi bi-ticket-perforated-fill"></i> Buy Tickets</a>
                    @else
                    <h2 class="coming-soon-title">More details and tickets coming soon</h2>
                    <p class="mb-0" style="color:var(--muted);">Check back here for tickets, sponsorship and donations.@if($event->contactList()) For enquiries, please call the contacts above.@endif</p>
                    @endif
                </div>
            </div>
            @else
            <div id="donate-now" class="donate-section-anchor">
                <div class="donate-anchor-body">
                @if($isClosed)
                    <div class="section-heading">
                        <div class="icon-badge" style="background:#94a3b8;"><i class="bi bi-lock-fill"></i></div>
                        <h2>Donations Closed</h2>
                    </div>
                    <p class="mb-0" style="color:var(--muted); line-height:1.8;">This event is marked <strong>{{ $event->status }}</strong> and is no longer accepting donations. Thank you to everyone who contributed — your generosity made this possible.</p>
                @else
                    {{-- Success/error feedback is now a prominent popup rendered inside the
                         shared donate-form partial itself (so it's visible regardless of
                         scroll position after the post-submit redirect lands back at the top
                         of the page), not a plain inline alert here. --}}
                    @include('frontend.partials.donate-form', ['temple' => $temple, 'lockedEvent' => $event, 'donationOptions' => $donationOptions, 'formAction' => route('donate.without.login'), 'formId' => 'event-donate-form', 'pledgeMode' => true, 'stripeEnabled' => $stripeEnabled, 'requireDonorEmail' => $requireDonorEmail, 'requireDonorMobile' => $requireDonorMobile, 'requireCaptcha' => true])
                @endif
                </div>
            </div>
            @endif

            @if(!$detailsOnly && $event->flyer_image)
                <div class="event-flyer mt-5 text-center">
                    <img src="{{ asset($event->flyer_image) }}" class="img-fluid" alt="{{ $event->event_name }} flyer">
                </div>
            @endif
        </div>
    </div>

    <div class="gallery-lightbox" id="galleryLightbox" onclick="closeGalleryLightbox()">
        <button type="button" class="lightbox-close" onclick="closeGalleryLightbox(event)">&times;</button>
        <img id="galleryLightboxImg" src="" alt="Tentative renovation plan — enlarged view">
    </div>
    <script>
        function openGalleryLightbox(src) {
            document.getElementById('galleryLightboxImg').src = src;
            document.getElementById('galleryLightbox').classList.add('show');
        }
        function closeGalleryLightbox(e) {
            if (e) { e.stopPropagation(); }
            document.getElementById('galleryLightbox').classList.remove('show');
        }
    </script>
</body>
</html>
