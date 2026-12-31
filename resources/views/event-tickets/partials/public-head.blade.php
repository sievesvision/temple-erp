<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/gif" href="{{ $temple['logo'] }}">
<link href="{{ asset('vendor/fonts/dm-sans-playfair/dm-sans-playfair.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
<style>
    :root { --primary: {{ $eventTheme['primary'] }}; --accent: {{ $eventTheme['accent'] }}; --dark: {{ $eventTheme['dark'] }}; --cream: {{ $eventTheme['body'] }}; --ink:#25231f; --muted:#716c64; --line:#e9e1d5; --serif:'Playfair Display',Georgia,serif; --sans:'DM Sans',sans-serif; }
    * { box-sizing:border-box; } body { margin:0; color:var(--ink); background:var(--cream); font-family:var(--sans); } h1,h2,h3 { font-family:var(--serif); }
    .hero { background:var(--dark); color:#fff; padding:1.8rem 0 2rem; }
    .hero .kicker { color:var(--accent); font-weight:700; font-size:.78rem; letter-spacing:.15em; text-transform:uppercase; }
    .hero h1 { font-size:clamp(1.6rem,4vw,2.4rem); margin:.4rem 0 .4rem; }
    .hero .meta { color:#e8e4d8; } .hero .meta i { color:var(--accent); margin-right:.35rem; }
    .hero a.back { color:#e8e4d8; font-size:.88rem; text-decoration:none; }
    .card-x { background:#fff; border:1px solid var(--line); border-radius:14px; box-shadow:0 16px 35px rgba(37,35,31,.07); padding:1.5rem; margin-bottom:1.25rem; }
    .small-muted { color:var(--muted); font-size:.86rem; }
    .notice { border-radius:10px; padding:1rem 1.2rem; margin-bottom:1rem; }
    .n-err { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; } .n-ok { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; } .n-info { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
    .btn-main { display:inline-flex; align-items:center; gap:.4rem; background:linear-gradient(135deg, var(--primary), color-mix(in srgb, var(--primary) 55%, black)); color:#fff; border:0; font-weight:800; padding:.75rem 1.3rem; border-radius:10px; text-decoration:none; }
    .btn-main:hover { color:#fff; }
    .btn-ghost { display:inline-flex; align-items:center; gap:.4rem; border:1.5px solid var(--line); background:#fff; border-radius:10px; font-weight:600; padding:.7rem 1.1rem; color:var(--dark); text-decoration:none; }
    .form-label { font-size:.78rem; font-weight:700; color:var(--dark); }
    .form-control { border:1.5px solid var(--line); border-radius:8px; padding:.62rem .85rem; }
</style>
