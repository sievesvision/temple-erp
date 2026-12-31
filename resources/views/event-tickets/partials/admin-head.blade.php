<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" type="image/gif" href="{{ $temple['logo'] ?? '' }}">
<link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/fonts/inter/inter.css') }}" rel="stylesheet">
<style>
    :root { --maroon:#6B0F1A; --maroon-dark:#4A0A12; --gold:#C89B3C; --ink:#1f2937; --muted:#6b7280; --line:#e5e7eb; --bg:#f6f4f1; }
    body { background:var(--bg); color:var(--ink); font-family:'Inter',system-ui,sans-serif; font-size:.92rem; }
    .et-top { background:linear-gradient(135deg,var(--maroon),var(--maroon-dark)); color:#fff; padding:14px 0; }
    .et-top a { color:#fff; text-decoration:none; }
    .et-top .crumb { font-size:.8rem; opacity:.85; }
    .et-top h1 { font-size:1.35rem; margin:2px 0 0; font-weight:700; }
    .et-actions .btn { font-weight:600; }
    .et-top .et-actions .btn-light { color:var(--maroon); }
    .et-top .et-actions .btn-light:hover { color:var(--maroon-dark); }
    .btn-gold { background:var(--gold); color:#1f1300; border:0; font-weight:700; }
    .btn-gold:hover { background:#b8892f; color:#1f1300; }
    .btn-maroon { background:var(--maroon); color:#fff; border:0; font-weight:600; }
    .btn-maroon:hover { background:var(--maroon-dark); color:#fff; }
    .et-card { background:#fff; border:1px solid var(--line); border-radius:12px; box-shadow:0 4px 14px rgba(0,0,0,.03); margin-bottom:16px; }
    .et-card > .hd { padding:14px 18px; border-bottom:1px solid var(--line); display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; }
    .et-card > .hd h2 { font-size:1rem; font-weight:700; margin:0; }
    .et-card > .bd { padding:16px 18px; }
    .et-tabs { display:flex; gap:4px; flex-wrap:wrap; border-bottom:1px solid var(--line); margin-bottom:16px; }
    .et-tabs a { padding:9px 14px; border-radius:8px 8px 0 0; color:var(--muted); font-weight:600; text-decoration:none; border-bottom:2px solid transparent; }
    .et-tabs a.active { color:var(--maroon); border-bottom-color:var(--maroon); background:#fff; }
    .kpi { background:#fff; border:1px solid var(--line); border-radius:12px; padding:14px 16px; height:100%; }
    .kpi .l { color:var(--muted); font-size:.75rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; }
    .kpi .v { font-size:1.45rem; font-weight:800; margin-top:4px; }
    .kpi .s { color:var(--muted); font-size:.8rem; }
    .bar { height:8px; background:#f1f5f9; border-radius:999px; overflow:hidden; margin-top:8px; }
    .bar > span { display:block; height:100%; background:var(--maroon); }
    table.et { width:100%; }
    table.et th { font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); font-weight:700; padding:8px 10px; border-bottom:1px solid var(--line); white-space:nowrap; }
    table.et td { padding:9px 10px; border-bottom:1px solid #f1f1f1; vertical-align:middle; }
    table.et tr:hover td { background:#fcfbf9; }
    .pill { display:inline-block; padding:2px 9px; border-radius:999px; font-size:.72rem; font-weight:700; }
    .p-Paid { background:#dcfce7; color:#166534; } .p-Held { background:#fef3c7; color:#92400e; } .p-Expired, .p-Cancelled { background:#f1f5f9; color:#475569; } .p-Refunded { background:#fee2e2; color:#991b1b; }
    .p-unissued { background:#f1f5f9; color:#475569; } .p-issued { background:#dbeafe; color:#1e40af; } .p-returned { background:#dcfce7; color:#166534; }
    .p-waiting { background:#fef3c7; color:#92400e; } .p-offered { background:#dbeafe; color:#1e40af; } .p-booked { background:#dcfce7; color:#166534; } .p-removed { background:#f1f5f9; color:#475569; }
    .p-on { background:#dcfce7; color:#166534; } .p-off { background:#f1f5f9; color:#475569; }
    .mono { font-family:ui-monospace,Menlo,Consolas,monospace; }
    .muted { color:var(--muted); }
    .form-label { font-size:.78rem; font-weight:600; color:#374151; margin-bottom:3px; }
    .help { font-size:.78rem; color:var(--muted); margin-top:3px; }
    .sec-title { font-size:.8rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--maroon); margin:18px 0 10px; }
    .filter-bar { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
    .filter-bar .form-control, .filter-bar .form-select { max-width:220px; }
</style>
