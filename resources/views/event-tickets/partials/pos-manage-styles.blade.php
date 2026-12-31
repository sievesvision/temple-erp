{{-- Ticket POS: the side menu, section tabs and the cards, tables and forms used by the
     manager sections (dashboard, orders, ticket types, design, settings …). Sits on top of
     admin.partials.event-pos-styles and follows the event's POS theme. --}}
<style>
    body.tk-pos { --muted: var(--text-secondary); --ink: var(--text-primary); }
    /* Side menu: more entries than the donation counter, so a little tighter and scrollable. */
    body.tk-pos .pos-rail { overflow-y: auto; gap: 4px; scrollbar-width: thin; }
    body.tk-pos .pos-rail-btn { padding: 10px 4px; gap: 4px; font-size: 0.82rem; text-decoration: none; text-align: center; line-height: 1.15; }
    body.tk-pos .pos-rail-btn i { font-size: 1.4rem; }
    body.tk-pos .pos-rail-btn span { white-space: nowrap; }
    body.tk-pos .pos-rail-sep { height: 1px; background: var(--line); margin: 6px 6px; flex: 0 0 auto; }
    body.tk-pos .pos-rail-tools { gap: 4px; }
    body.tk-pos.pos-rail-collapsed .pos-rail-sep { margin: 6px 2px; }
    @media (max-width: 899px) {
        body.tk-pos .pos-rail { overflow-x: auto; overflow-y: hidden; }
        body.tk-pos .pos-rail-btn { flex: 0 0 auto; padding: 8px 12px; }
        body.tk-pos .pos-rail-sep { width: 1px; height: auto; margin: 4px 2px; }
        body.tk-pos .pos-rail-logo { display: none; }
    }

    /* Section head and its tabs. */
    .tk-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 2px 0 14px; }
    .tk-head h2 { font-size: 1.35rem; font-weight: 800; margin: 0; color: var(--text-primary); }
    .tk-head .tk-head-sub { color: var(--text-secondary); font-size: .88rem; margin-top: 2px; }
    .tk-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin: 0 0 16px; }
    .tk-tabs a { padding: 8px 16px; border-radius: 99px; border: 1.5px solid var(--border); background: var(--white); color: var(--text-secondary); font-weight: 600; text-decoration: none; font-size: .9rem; }
    .tk-tabs a:hover { border-color: rgba(var(--primary-rgb), .4); color: var(--maroon); }
    .tk-tabs a.active { background: var(--maroon); border-color: var(--maroon); color: #fff; }
    .tk-alert { padding: 12px 16px; border-radius: 10px; margin-bottom: 14px; font-weight: 500; }
    .tk-alert.ok { background: #ECFDF3; border: 1px solid #ABEFC6; color: #067647; }
    .tk-alert.err { background: #FEF3F2; border: 1px solid #FECDCA; color: #B42318; }
    .tk-alert.warn { background: var(--banner-bg); border: 1px solid var(--banner-border); color: var(--banner-text); }
    .tk-page { max-width: 1500px; }

    /* Cards, KPIs, tables and pills (same names the sections have always used). */
    body.tk-pos .btn-maroon { background: var(--maroon); color: #fff; border: 0; font-weight: 600; }
    body.tk-pos .btn-maroon:hover { background: var(--maroon-dark); color: #fff; }
    body.tk-pos .btn-gold { background: var(--gold); color: #fff; border: 0; font-weight: 700; }
    .et-card { background: var(--white); border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 1px 4px rgba(15,23,42,.05); margin-bottom: 16px; }
    .et-card > .hd { padding: 14px 18px; border-bottom: 1px solid var(--shade, #eee); display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
    .et-card > .hd h2 { font-size: 1rem; font-weight: 700; margin: 0; }
    .et-card > .bd { padding: 16px 18px; }
    .kpi { background: var(--white); border: 1px solid var(--border); border-radius: 14px; padding: 14px 16px; height: 100%; box-shadow: 0 1px 4px rgba(15,23,42,.05); }
    .kpi .l { color: var(--muted); font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
    .kpi .v { font-size: 1.5rem; font-weight: 800; margin-top: 4px; color: var(--text-primary); }
    .kpi .s { color: var(--muted); font-size: .8rem; }
    .bar { height: 8px; background: var(--shade, #f1f5f9); border-radius: 999px; overflow: hidden; margin-top: 8px; }
    .bar > span { display: block; height: 100%; background: var(--maroon); }
    table.et { width: 100%; }
    table.et th { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); font-weight: 700; padding: 9px 12px; border-bottom: 1px solid var(--border); white-space: nowrap; }
    table.et td { padding: 10px 12px; border-bottom: 1px solid var(--shade, #f1f1f1); vertical-align: middle; }
    table.et tr:hover td { background: rgba(var(--primary-rgb), .025); }
    .pill { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: .72rem; font-weight: 700; }
    .p-Paid { background: #dcfce7; color: #166534; } .p-Held { background: #fef3c7; color: #92400e; } .p-Expired, .p-Cancelled { background: #f1f5f9; color: #475569; } .p-Refunded { background: #fee2e2; color: #991b1b; }
    .p-unissued { background: #f1f5f9; color: #475569; } .p-issued { background: #dbeafe; color: #1e40af; } .p-returned { background: #dcfce7; color: #166534; }
    .p-waiting { background: #fef3c7; color: #92400e; } .p-offered { background: #dbeafe; color: #1e40af; } .p-booked { background: #dcfce7; color: #166534; } .p-removed { background: #f1f5f9; color: #475569; }
    .p-on { background: #dcfce7; color: #166534; } .p-off { background: #f1f5f9; color: #475569; }
    .mono { font-family: ui-monospace, Menlo, Consolas, monospace; }
    .muted { color: var(--muted); }
    body.tk-pos .form-label { font-size: .78rem; font-weight: 600; color: var(--text-primary); margin-bottom: 3px; }
    body.tk-pos .form-control, body.tk-pos .form-select { border-radius: 9px; border-color: var(--border); }
    body.tk-pos .form-control:focus, body.tk-pos .form-select:focus { border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .12); }
    body.tk-pos .form-check-input:checked { background-color: var(--maroon); border-color: var(--maroon); }
    .help { font-size: .78rem; color: var(--muted); margin-top: 3px; }
    .sec-title { font-size: .8rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--maroon); margin: 18px 0 10px; }
    .filter-bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    .filter-bar .form-control, .filter-bar .form-select { max-width: 220px; }
    .tk-toast { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); background: #111827; color: #fff; padding: 12px 18px; border-radius: 10px; z-index: 2000; display: none; font-weight: 600; max-width: 90vw; }
    .tk-toast.err { background: #b91c1c; }
</style>
