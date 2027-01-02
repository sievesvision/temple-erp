<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $event->event_name }} Portal · SievesPOS v{{ config('sievespos.version') }}</title>
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link href="{{ asset('vendor/fonts/inter/inter.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/fonts/dm-sans-playfair/dm-sans-playfair.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/fonts/ibm-plex-mono/ibm-plex-mono.css') }}" rel="stylesheet">
    <link href="{{ asset('css/eft-terminal-registry.css') }}?v={{ @filemtime(public_path('css/eft-terminal-registry.css')) }}" rel="stylesheet">
    <script src="{{ asset('js/eft-terminal-registry.js') }}?v={{ @filemtime(public_path('js/eft-terminal-registry.js')) }}" defer></script>
    <script src="{{ asset('js/sci-action-framework.js') }}?v={{ @filemtime(public_path('js/sci-action-framework.js')) }}"></script>
    <style>
        :root {
            --maroon: #6B0F1A;
            --maroon-dark: #4A0A12;
            --gold: #C89B3C;
            --gold-hover: #A67C2B;
            --cream: #F9F3E7;
            --white: #FFFFFF;
            --border: #F0E5D6;
            --text-primary: #1F2A37;
            --text-secondary: #6B7280;
            --success: #10B981;
            --warning: #F59E0B;
            --error: #EF4444;
            --success-bg: #ECFDF5;
            --pending-bg: #FFF7ED;
            --error-bg: #FEF2F2;
            --serif: 'Playfair Display', Georgia, serif;
            /* Shared with the POS pages' own eft-modal/.sci-af-* CSS below, copied
               verbatim from event-pos-donation.blade.php so the mx51 refund modal matches the
               purchase modal's look exactly. */
            --radius-sm: 8px;
            --radius-md: 10px;
            --radius-lg: 14px;
        }
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        html, body { overflow-x: hidden; }
        body { margin: 0; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; background: var(--cream); color: var(--text-primary); }
        h1, h2, h3, h4 { font-family: var(--serif); }
        button, input, select, textarea { font-family: inherit; }

        /* ---------- App shell: full-width topbar on top, sidebar + main below it ---------- */
        .app-shell-wrap { display: flex; flex-direction: column; height: 100vh; }
        .app-shell { flex: 1; min-height: 0; display: flex; }

        .app-sidebar {
            width: 240px; flex-shrink: 0; background: var(--white); border-right: 1px solid var(--border);
            display: flex; flex-direction: column; justify-content: space-between;
            overflow-y: auto; transition: transform 0.25s ease;
        }
        .sidebar-nav { padding: 20px 14px; display: flex; flex-direction: column; gap: 4px; }
        .sidebar-link {
            display: flex; align-items: center; gap: 12px; padding: 12px 16px; border-radius: 10px; border: none; background: none;
            color: var(--text-secondary); font-weight: 600; font-size: 0.92rem; text-decoration: none; text-align: left; cursor: pointer; transition: 0.15s;
        }
        .sidebar-link i { font-size: 1.05rem; width: 20px; text-align: center; flex-shrink: 0; }
        .sidebar-link:hover { background: var(--cream); color: var(--text-primary); }
        .sidebar-link.active { background: var(--gold); color: white; box-shadow: 0 4px 12px rgba(200,155,60,0.35); }

        .sidebar-decoration { padding: 18px 20px; text-align: center; border-top: 1px solid var(--border); }
        .sidebar-decoration img { height: 16px; width: auto; opacity: 0.8; margin-bottom: 6px; }
        .sidebar-decoration p { font-size: 0.72rem; color: var(--text-secondary); margin: 0; }
        .sidebar-decoration p strong { color: var(--text-primary); font-weight: 700; }
        .sidebar-decoration p .version { opacity: 0.75; }
        .sidebar-decoration .copyright { margin-bottom: 6px; opacity: 0.75; }
        .sidebar-decoration .powered-by-label { margin-bottom: 4px; opacity: 0.55; text-transform: uppercase; font-size: 0.62rem; letter-spacing: 0.5px; }
        .sidebar-brand-row { display: flex; align-items: center; justify-content: center; gap: 6px; margin-bottom: 6px; }
        .sidebar-brand-row img { height: 16px; width: auto; opacity: 0.85; margin-bottom: 0; }
        .sidebar-brand-row .version { font-size: 0.72rem; color: var(--text-secondary); opacity: 0.85; font-weight: 700; }
        .sidebar-site-link { display: block; font-size: 0.72rem; color: var(--text-secondary); opacity: 0.75; text-decoration: none; }
        .sidebar-site-link:hover { opacity: 1; text-decoration: underline; }

        .app-main { flex: 1; min-width: 0; display: flex; flex-direction: column; overflow-y: auto; }

        /* ---------- Topbar (full width, above the sidebar+main row) ---------- */
        .console-topbar {
            background: linear-gradient(135deg, var(--maroon), var(--maroon-dark));
            background-image:
                radial-gradient(circle at 8% 30%, rgba(255,255,255,0.05) 0%, transparent 45%),
                radial-gradient(circle at 92% 70%, rgba(255,255,255,0.05) 0%, transparent 45%),
                linear-gradient(135deg, var(--maroon), var(--maroon-dark));
            color: white; padding: 14px 24px; display: flex; align-items: center; gap: 16px;
            flex-shrink: 0; z-index: 40; box-shadow: 0 4px 18px rgba(74,10,18,0.25);
        }
        .sidebar-toggle { display: none; background: rgba(255,255,255,0.12); border: none; color: white; width: 38px; height: 38px; border-radius: 10px; font-size: 1.1rem; flex-shrink: 0; }
        .topbar-brand { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .topbar-logo { width: 42px; height: 42px; border-radius: 50%; object-fit: cover; background: #fff; padding: 2px; flex-shrink: 0; }
        .topbar-temple-name { font-weight: 800; font-size: 1rem; line-height: 1.2; font-family: var(--serif); }
        .topbar-temple-sub { font-size: 0.72rem; color: rgba(255,255,255,0.6); line-height: 1.2; }

        .topbar-event-title { flex: 1; min-width: 0; display: flex; align-items: center; justify-content: center; gap: 14px; text-align: center; overflow: hidden; }
        .topbar-event-title .flourish-line { flex: 1; max-width: 90px; height: 1px; background: linear-gradient(90deg, transparent, var(--gold), transparent); display: none; flex-shrink: 0; }
        .topbar-event-title-text { min-width: 0; max-width: 100%; }
        .topbar-event-title-text h1 { font-size: clamp(1.05rem, 2.4vw, 1.6rem); font-weight: 800; color: var(--gold); margin: 0; letter-spacing: 0.01em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .topbar-event-title-text .event-motto { font-size: 0.72rem; color: rgba(255,255,255,0.75); letter-spacing: 0.03em; margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        @media (max-width: 900px) { .topbar-event-title-text .event-motto { display: none; } }

        .topbar-right { display: flex; align-items: center; gap: 12px; flex-shrink: 0; }
        .topbar-clock { text-align: right; line-height: 1.25; display: none; }
        .topbar-clock .clock-date { font-size: 0.8rem; font-weight: 700; color: white; }
        .topbar-clock .clock-time { font-size: 0.72rem; color: rgba(255,255,255,0.7); }
        .btn-fullscreen-icon { background: rgba(255,255,255,0.12); border: none; color: white; width: 38px; height: 38px; border-radius: 50%; font-size: 1rem; flex-shrink: 0; }
        .btn-fullscreen-icon:hover { background: rgba(255,255,255,0.22); }

        .admin-pill { display: inline-flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.25); color: white; padding: 7px 14px; border-radius: 999px; font-weight: 700; font-size: 0.85rem; }
        .admin-pill:hover, .admin-pill:focus { background: rgba(255,255,255,0.18); color: white; }
        .admin-pill i:first-child { font-size: 1.2rem; }
        .admin-pill .bi-chevron-down { font-size: 0.7rem; }

        @media (min-width: 640px) { .topbar-clock { display: block; } }
        @media (min-width: 768px) { .topbar-event-title .flourish-line { display: block; } }

        /* ---------- Main content ---------- */
        .console-body { padding: 24px clamp(16px, 2.2vw, 32px); max-width: 100%; }
        .console-pane { display: none; }
        .console-pane.active { display: block; animation: fadeIn 0.2s ease; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

        .page-header { display: flex; align-items: center; gap: 14px; margin-bottom: 20px; flex-wrap: wrap; }
        .page-header-icon { width: 46px; height: 46px; border-radius: 50%; background: var(--maroon); color: white; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0; }
        .page-header h2 { font-size: 1.5rem; font-weight: 800; color: var(--text-primary); margin: 0; }
        .page-header p { color: var(--text-secondary); font-size: 0.87rem; margin: 2px 0 0; }
        .page-header-actions { margin-left: auto; }

        .card-panel { background: var(--white); border: 1px solid var(--border); border-radius: 14px; padding: 24px; box-shadow: 0 1px 3px rgba(31,42,55,0.04); }
        .btn-view-all { display: inline-flex; align-items: center; gap: 6px; background: var(--white); border: 1.5px solid var(--border); color: var(--text-primary); padding: 10px 18px; border-radius: 10px; font-weight: 700; font-size: 0.85rem; }
        .btn-view-all:hover { background: var(--cream); }

        .donation-grid { display: grid; grid-template-columns: 1fr; gap: 20px; align-items: start; }
        @media (min-width: 1100px) { .donation-grid { grid-template-columns: 1.9fr 1fr; } }

        .panel-header { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
        .panel-icon { width: 44px; height: 44px; border-radius: 50%; background: rgba(200,155,60,0.14); color: var(--gold-hover); display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; }
        .panel-header h3 { margin: 0; font-size: 1.05rem; font-weight: 800; color: var(--text-primary); }
        .panel-header p { margin: 0; font-size: 0.8rem; color: var(--text-secondary); }

        .mode-toggle { display: flex; gap: 10px; margin-bottom: 22px; }
        .mode-toggle button { flex: 1; padding: 13px; min-height: 48px; border-radius: 10px; border: 1.5px solid var(--border); background: var(--cream); font-weight: 700; font-size: 0.95rem; color: var(--text-secondary); transition: 0.15s; }
        .mode-toggle button.active { border-color: var(--gold); background: var(--gold); color: white; box-shadow: 0 4px 14px rgba(200,155,60,0.3); }

        .section-title { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 0.98rem; color: var(--text-primary); margin: 24px 0 14px; }
        .section-title:first-child { margin-top: 0; }
        .section-title .icon-badge-sm { width: 30px; height: 30px; border-radius: 50%; background: var(--gold); color: white; display: flex; align-items: center; justify-content: center; font-size: 0.85rem; flex-shrink: 0; }

        .field-row { display: grid; grid-template-columns: 1fr; gap: 16px; margin-bottom: 16px; }
        .field-row.two-col { grid-template-columns: 1fr; }
        @media (min-width: 560px) { .field-row.two-col { grid-template-columns: 1fr 1fr; } }

        .field-label { display: block; font-weight: 600; font-size: 0.85rem; color: var(--text-primary); margin-bottom: 6px; }
        .field-label .required { color: var(--error); }
        .field-group { position: relative; }
        /* The icon centers on the input itself, not the whole field-group (which also
           includes the label above it) — anchored from the bottom edge, where the input
           always sits, rather than top:50% of the group which pushed it down into the gap
           between label and input. */
        .field-group > .field-icon { position: absolute; left: 14px; bottom: 23px; transform: translateY(50%); color: var(--text-secondary); font-size: 0.95rem; pointer-events: none; }
        .field-group input, .field-group select, .field-group textarea {
            width: 100%; padding: 12px 14px; border: 1.5px solid var(--border); border-radius: 10px; font-size: 0.94rem; color: var(--text-primary); background: var(--white);
        }
        .field-group input:not(textarea), .field-group select { padding-left: 40px; min-height: 46px; }
        .field-group input:focus, .field-group select:focus, .field-group textarea:focus { outline: none; border-color: var(--gold); box-shadow: 0 0 0 3px rgba(200,155,60,0.15); }
        .field-group textarea { resize: vertical; min-height: 70px; }

        .devotee-combobox-results { position: absolute; top: 100%; left: 0; right: 0; background: var(--white); border: 1px solid var(--border); border-radius: 10px; max-height: 280px; overflow-y: auto; z-index: 20; box-shadow: 0 16px 40px rgba(31,42,55,0.14); display: none; margin-top: 6px; }
        .devotee-combobox-results.show { display: block; }
        .devotee-combobox-item { padding: 12px 16px; cursor: pointer; border-bottom: 1px solid var(--cream); }
        .devotee-combobox-item:hover, .devotee-combobox-item.highlighted { background: var(--cream); }

        .quick-amount-row { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
        .quick-amount-btn { background: var(--white); border: 1.5px solid var(--border); color: var(--gold-hover); font-weight: 700; padding: 11px 18px; min-height: 44px; border-radius: 10px; font-size: 0.92rem; transition: 0.15s; }
        .quick-amount-btn:hover { background: var(--cream); }
        .quick-amount-btn.active { background: var(--gold); border-color: var(--gold); color: white; box-shadow: 0 4px 12px rgba(200,155,60,0.35); }
        .quick-amount-btn.custom-amount-btn { color: var(--text-secondary); }

        .checkbox-field { display: flex; align-items: flex-start; gap: 10px; padding: 14px 16px; background: var(--cream); border: 1px solid var(--border); border-radius: 10px; margin-bottom: 20px; }
        .checkbox-field input[type="checkbox"] { width: 20px; height: 20px; margin-top: 2px; accent-color: var(--gold); flex-shrink: 0; cursor: pointer; }
        .checkbox-field label { font-weight: 700; font-size: 0.9rem; color: var(--text-primary); cursor: pointer; margin: 0; }
        .checkbox-field .checkbox-note { display: block; font-weight: 400; font-size: 0.78rem; color: var(--text-secondary); margin-top: 2px; }

        .qty-row { display: flex; align-items: center; gap: 10px; margin: -6px 0 16px; max-width: 200px; }
        .qty-row label { font-size: 0.8rem; font-weight: 700; color: var(--text-secondary); margin: 0; white-space: nowrap; }

        /* Multi-select donation type checkboxes, matching admin/manage-donations. */
        .donation-tier-option { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px; border: 1.5px solid var(--border); border-radius: 10px; margin-bottom: 10px; cursor: pointer; transition: 0.15s; flex-wrap: wrap; background: var(--white); }
        .donation-tier-option.selected { border-color: var(--gold); background: #FDF6EA; }
        .donation-tier-option label { display: flex; align-items: center; gap: 10px; margin: 0; cursor: pointer; flex: 1; min-width: 160px; }
        .donation-tier-option input[type="checkbox"] { width: 20px; height: 20px; accent-color: var(--gold); cursor: pointer; flex-shrink: 0; }
        .donation-tier-option .tier-qty, .donation-tier-option .tier-free { padding: 8px 10px; font-size: 0.88rem; min-height: 34px; border: 1.5px solid var(--border); border-radius: 8px; }
        .donation-tier-option .tier-qty { width: 70px; }
        .donation-tier-option .tier-free { width: 110px; }
        .tier-free-quick-amounts { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px; width: 100%; justify-content: flex-end; }
        .tier-free-quick-amounts .quick-amount-btn { padding: 5px 10px; font-size: 0.76rem; min-height: auto; }
        .tier-total-row { display: flex; justify-content: space-between; font-weight: 800; font-size: 0.95rem; color: var(--text-primary); padding: 10px 4px 4px; }

        /* A single donation option has nothing to choose between — it's always "on", so no
           checkbox is shown at all rather than making the user click one pointless toggle. */
        .donation-tier-option.single-option input[type="checkbox"] { display: none; }
        .donation-tier-option.single-option label { cursor: default; }

        /* ---------- Event Settings: same sidebar-nav + categorized-panel structure as
           admin/settings, in the console's own palette. A fixed-width flex column (not a
           percentage-based Bootstrap column) keeps the nav a sensible width on wide desktop
           monitors instead of stretching wider as the viewport grows, leaving the panel
           content the rest of the space. ---------- */
        .settings-layout { display: flex; gap: 28px; align-items: flex-start; flex-wrap: wrap; }
        .settings-sidebar-col { flex: 0 0 200px; max-width: 200px; }
        .settings-content-col { flex: 1 1 420px; min-width: 0; }
        .settings-nav { display: flex; flex-direction: column; gap: 4px; position: sticky; top: 90px; }
        .settings-nav-link { display: flex; align-items: center; gap: 10px; text-align: left; background: transparent; border: none; border-radius: 12px; padding: 12px 16px; font-weight: 600; font-size: 0.9rem; color: var(--text-secondary); transition: 0.15s; width: 100%; }
        .settings-nav-link:hover { background: var(--cream); color: var(--gold-hover); }
        .settings-nav-link.active { background: var(--gold); color: white; box-shadow: 0 4px 12px rgba(200,155,60,0.25); }
        .settings-panel { display: none; }
        .settings-panel.active { display: block; }
        .settings-section { background: var(--cream); border: 1px solid var(--border); border-radius: 16px; padding: 22px; margin-bottom: 20px; }
        .settings-section:last-child { margin-bottom: 0; }
        .settings-section h5 { font-weight: 700; color: var(--gold-hover); margin-bottom: 14px; font-size: 0.98rem; display: flex; align-items: center; gap: 8px; }
        .theme-preset-btn { display: inline-flex; align-items: center; gap: 8px; }
        .theme-preset-btn.active { background: var(--gold); border-color: var(--gold); color: #fff; }
        .theme-preset-swatch { width: 16px; height: 16px; border-radius: 50%; display: inline-block; border: 1px solid rgba(0,0,0,0.15); flex-shrink: 0; }
        .settings-section .form-label { font-weight: 600; color: var(--text-primary); font-size: 0.85rem; }
        .settings-section .form-control, .settings-section .form-select { border-color: var(--border); }
        .settings-section .form-control:focus, .settings-section .form-select:focus { border-color: var(--gold); box-shadow: 0 0 0 3px rgba(200,155,60,0.15); }
        @media (max-width: 991.98px) {
            .settings-layout { flex-direction: column; }
            .settings-sidebar-col { flex-basis: auto; max-width: 100%; width: 100%; }
            .settings-nav { flex-direction: row; overflow-x: auto; position: static; }
            .settings-nav-link { white-space: nowrap; }
        }

        /* A small, compact amount box for the "no donation types configured" case. */
        .field-group.compact { max-width: 180px; }
        .field-group.compact input { padding: 8px 10px 8px 34px; font-size: 0.9rem; min-height: 36px; }
        .field-group.compact .field-icon { font-size: 0.85rem; bottom: 18px; }

        .form-actions { display: flex; gap: 12px; margin-top: 24px; }
        .btn-reset { flex: 0 0 auto; padding: 14px 26px; border-radius: 10px; border: 1.5px solid var(--border); background: var(--white); color: var(--text-secondary); font-weight: 700; font-size: 0.95rem; }
        .btn-reset:hover { background: var(--cream); }
        .btn-save { flex: 1; padding: 14px 26px; border-radius: 10px; border: none; background: linear-gradient(135deg, var(--gold), var(--gold-hover)); color: white; font-weight: 800; font-size: 1.02rem; box-shadow: 0 8px 20px rgba(200,155,60,0.32); }
        .btn-save:disabled { opacity: 0.6; }

        .summary-panel h4 { font-size: 1rem; font-weight: 800; margin: 0 0 16px; display: flex; align-items: center; gap: 8px; color: var(--text-primary); }
        .summary-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .summary-tile { background: var(--cream); border: 1px solid var(--border); border-radius: 10px; padding: 14px; min-width: 0; }
        .summary-tile .icon-badge-sm { width: 26px; height: 26px; font-size: 0.7rem; margin-bottom: 6px; }
        .summary-tile .label { display: flex; align-items: center; gap: 5px; color: var(--text-secondary); font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; margin-bottom: 4px; }
        .summary-tile .value { font-size: 1.1rem; font-weight: 800; color: var(--text-primary); overflow-wrap: break-word; }
        .btn-view-pending { display: block; width: 100%; text-align: center; margin-top: 14px; padding: 11px; border-radius: 10px; border: 1.5px solid var(--gold); background: var(--white); color: var(--gold-hover); font-weight: 700; font-size: 0.85rem; cursor: pointer; }
        .btn-view-pending:hover { background: var(--cream); }

        /* ---------- Dashboard: Donation Trend (weekly/monthly bar chart) ---------- */
        .trend-toggle { display: flex; gap: 8px; }
        .trend-toggle button { background: var(--white); border: 1.5px solid var(--border); color: var(--text-secondary); font-weight: 700; padding: 6px 14px; min-height: 34px; border-radius: 8px; font-size: 0.8rem; }
        .trend-toggle button.active { background: var(--gold); border-color: var(--gold); color: white; }
        .trend-chart { display: flex; align-items: flex-end; gap: 6px; height: 170px; padding-top: 10px; }
        .trend-bar-col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; gap: 6px; min-width: 0; }
        .trend-bar { width: 100%; max-width: 36px; background: linear-gradient(180deg, var(--gold), var(--gold-hover)); border-radius: 6px 6px 0 0; min-height: 3px; }
        .trend-bar-label { font-size: 0.66rem; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }

        /* ---------- All Donations: search + date filter bar ---------- */
        .donations-filter-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
        .donations-search-wrap { position: relative; flex: 1 1 260px; min-width: 220px; }
        .donations-search-wrap i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.9rem; }
        .donations-search-wrap input { width: 100%; padding: 10px 14px 10px 38px; border: 1.5px solid var(--border); border-radius: 8px; font-size: 0.9rem; min-height: 42px; color: var(--text-primary); }
        .donations-date-input { padding: 10px 12px; border: 1.5px solid var(--border); border-radius: 8px; font-size: 0.86rem; min-height: 42px; color: var(--text-primary); }
        .donations-filter-row input:focus, .donations-filter-row select:focus { outline: none; border-color: #adb5bd; box-shadow: 0 0 0 3px rgba(222,226,230,0.6); }
        .donations-filter-row select.donations-date-input { min-width: 150px; background: var(--white); }
        .donations-filter-pills { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 4px; }
        .donations-filter-pills button { background: var(--white); border: 1px solid var(--border); color: var(--text-secondary); font-weight: 600; padding: 7px 14px; min-height: 36px; border-radius: 8px; font-size: 0.8rem; }
        .donations-filter-pills button.active { background: #dee2e6; border-color: #ced4da; color: var(--text-primary); }
        /* A small red "x" pinned to the filter box's own top-right corner, not a button
           competing for space in the filter row below — "clear everything" reads as a
           distinct, slightly destructive action, not a peer of the quick-range pills. */
        /* Extra top padding reserves a header strip for the absolutely-positioned
           Clear (x) button below, so it never overlaps whichever pill group's
           content ends up rendered in that top-right corner. */
        .donations-filter-card { position: relative; padding-top: 52px; }
        .donations-filter-clear-x {
            position: absolute; top: 16px; right: 16px; width: 28px; height: 28px; border-radius: 50%;
            border: 1.5px solid #f5c2c7; background: var(--white); color: #dc3545;
            display: flex; align-items: center; justify-content: center; font-size: 0.8rem; z-index: 2;
        }
        .donations-filter-clear-x:hover { background: #fdf0f0; border-color: #dc3545; }
        /* Quick-range pills, the date range, and Clear now share one row (see
           .donations-filter-row-combined below) — the pills' own standalone margin-bottom
           only made sense as a separate row, so it's dropped here to keep everything on
           one baseline. The search box moves into this same row too, but stays small and
           pinned to the right via margin-left:auto, rather than the wide flex-growing box
           it was before — it's a quick lookup, not the row's main control. */
        .donations-filter-row-combined .donations-filter-pills { margin-bottom: 0; }
        .donations-search-wrap-compact { flex: 0 0 200px; min-width: 160px; margin-left: auto; }
        @media (max-width: 640px) { .donations-search-wrap-compact { flex: 1 1 100%; margin-left: 0; } }
        .donations-filter-summary { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; padding: 10px 2px 2px; font-size: 0.85rem; color: var(--text-secondary); }
        .donations-filter-total { font-weight: 700; color: var(--text-secondary); }

        /* Multi-select pill groups (Status / Payment Method) + the Settlement dropdown —
           each boxed separately so the three filter dimensions read as distinct groups
           rather than one long run-on row of buttons. Pills toggle independently and
           combine with the others and with search/date to narrow the table; a group with
           nothing active behaves as "everything in this group" (same as its own "All"
           pill). Neutral grey for the active state throughout — no accent colour, so a
           filter selection reads as "on/off", not as a brand-coloured call to action. */
        .donations-pill-groups { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
        .donations-pill-group { display: flex; flex-direction: column; gap: 7px; background: #f8f9fa; border: 1px solid #edf0f2; border-radius: 10px; padding: 10px 14px; flex: 1 1 220px; }
        .donations-pill-group-label { font-size: 0.68rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-secondary); }
        .donations-pill-group .donations-filter-pills { margin-bottom: 0; }
        .donations-pill-group select.donations-date-input { width: 100%; }
        .donations-multi-pill { display: inline-flex; align-items: center; gap: 6px; background: var(--white); border: 1px solid #ced4da; color: var(--text-secondary); font-weight: 600; padding: 6px 13px; min-height: 32px; border-radius: 7px; font-size: 0.79rem; cursor: pointer; transition: background 0.12s, border-color 0.12s, color 0.12s; }
        .donations-multi-pill.donations-pill-all { font-weight: 700; }
        .donations-multi-pill.active { background: #dee2e6; border-color: #ced4da; color: var(--text-primary); }
        .donations-multi-pill:hover { border-color: #adb5bd; }
        .pill-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
        .pill-dot.dot-success { background: var(--success); }
        .pill-dot.dot-warning { background: var(--warning); }
        .pill-dot.dot-danger { background: #c94b4b; }
        .pill-dot.dot-info { background: #2a6fdb; }

        /* All Donations table: simplified columns + a clickable row opening the full
           detail modal (everything the row itself doesn't show inline). */
        .donations-row-clickable { cursor: pointer; }
        .donations-row-clickable:hover { background: #fbfaf8; }
        .btn-view-donation { background: var(--white); border: 1px solid var(--border); color: var(--text-secondary); font-weight: 600; padding: 6px 13px; border-radius: 7px; font-size: 0.8rem; }
        .btn-view-donation:hover { border-color: #adb5bd; color: var(--text-primary); }
        .settlement-badge { display: inline-block; background: #eef2f5; color: var(--text-secondary); border-radius: 7px; padding: 4px 10px; font-size: 0.76rem; font-weight: 600; white-space: nowrap; }
        .settlement-badge.current { background: #fdf0db; color: #8A6A1E; }

        /* Detail modal body */
        .donation-detail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 20px; margin-bottom: 4px; }
        .donation-detail-grid .ddl { display: block; font-size: 0.68rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; color: var(--text-secondary); margin-bottom: 2px; }
        .donation-detail-grid .ddv { display: block; font-size: 0.92rem; color: var(--text-primary); }
        .donation-detail-breakdown { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--border); }
        .donation-detail-breakdown .ddl { font-size: 0.68rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; color: var(--text-secondary); }
        .donation-detail-pledge { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--border); }
        .donation-detail-pledge .ddl { font-size: 0.68rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; color: var(--text-secondary); }
        .pledge-progress-bar { height: 8px; border-radius: 6px; background: var(--cream); overflow: hidden; margin-top: 10px; }
        .pledge-progress-fill { height: 100%; background: linear-gradient(90deg, var(--gold), var(--gold-hover)); border-radius: 6px; }
        .pledge-payment-history { width: 100%; font-size: 0.82rem; border-collapse: collapse; }
        .pledge-payment-history th { text-align: left; font-size: 0.66rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.3px; color: var(--text-secondary); padding: 6px 8px; border-bottom: 1px solid var(--border); }
        .pledge-payment-history td { padding: 6px 8px; border-bottom: 1px solid var(--border); color: var(--text-primary); }
        .pledge-payment-history tbody tr:last-child td { border-bottom: none; }
        .donations-filter-total .amt { font-weight: 800; color: var(--gold-hover); font-size: 1rem; }

        /* ---------- All Donations: clickable/sortable column headers ---------- */
        .console-table th.sortable { cursor: pointer; user-select: none; white-space: nowrap; }
        .console-table th.sortable .sort-icon { font-size: 0.68rem; margin-left: 5px; opacity: 0.35; }
        .console-table th.sortable.sort-asc .sort-icon, .console-table th.sortable.sort-desc .sort-icon { opacity: 1; color: var(--gold-hover); }

        .recent-mini-card h4 { font-size: 0.98rem; font-weight: 800; margin: 0 0 14px; display: flex; align-items: center; gap: 8px; color: var(--text-primary); }
        .recent-mini-list { display: flex; flex-direction: column; gap: 12px; max-height: 360px; overflow-y: auto; }
        .recent-mini-item { padding-bottom: 12px; border-bottom: 1px solid var(--border); }
        .recent-mini-item:last-child { border-bottom: none; padding-bottom: 0; }
        .recent-mini-top { display: flex; justify-content: space-between; gap: 8px; }
        .recent-mini-name { font-weight: 700; font-size: 0.87rem; color: var(--text-primary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .recent-mini-amount { font-weight: 800; font-size: 0.87rem; color: var(--text-primary); flex-shrink: 0; }
        .recent-mini-bottom { display: flex; justify-content: space-between; align-items: center; margin-top: 5px; font-size: 0.75rem; color: var(--text-secondary); }

        .table-scroll-wrap { overflow: auto; border-radius: 10px; }
        table.console-table { width: 100%; border-collapse: collapse; table-layout: auto; }
        table.console-table th, table.console-table td { padding: 8px 8px; text-align: left; font-size: 0.8rem; border-bottom: 1px solid var(--border); white-space: nowrap; }
        /* Headers wrap onto 2-3 lines instead of forcing wide columns for long donation
           option labels ("Sponsorship for a Conch") — the data underneath is just numbers. */
        table.console-table th { background: var(--cream); font-weight: 700; color: var(--text-secondary); text-transform: uppercase; font-size: 0.62rem; letter-spacing: 0.02em; line-height: 1.25; position: sticky; top: 0; z-index: 5; white-space: normal; vertical-align: bottom; }
        table.console-table td.col-name { white-space: normal; min-width: 110px; max-width: 160px; font-weight: 600; }
        table.console-table td.col-amount, table.console-table th.col-amount { text-align: right; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; }
        table.console-table th.col-amount { max-width: 80px; font-family: 'Inter', sans-serif; }
        table.console-table td.col-amount.total { font-weight: 700; color: var(--text-primary); }
        table.console-table td.col-contact { white-space: normal; max-width: 130px; }
        table.console-table td.col-contact .contact-email { display: block; font-size: 0.72rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 130px; }
        table.console-table td.col-txn { max-width: 100px; overflow: hidden; text-overflow: ellipsis; font-family: 'IBM Plex Mono', 'SFMono-Regular', Consolas, monospace; font-size: 0.74rem; color: var(--text-secondary); }
        table.console-table tbody tr:hover { background: var(--cream); }
        .status-pill { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 0.72rem; font-weight: 700; }
        .status-pill.status-paid, .status-pill.status-completed { background: var(--success-bg); color: var(--success); }
        .status-pill.status-pending, .status-pill.status-pledge { background: var(--pending-bg); color: var(--warning); }
        .status-pill.status-cancelled, .status-pill.status-failed, .status-pill.status-refunded { background: var(--error-bg); color: var(--error); }
        {{-- Pledge-level status (donation_status) — "Partially Paid" gets its own blue tone
             (per the original spec's badge colours: Pending amber, Partially Paid blue,
             Completed green, Cancelled red) distinct from a payment-level status pill. --}}
        .status-pill.status-partially-paid { background: #e3eefc; color: #2a6fdb; }

        .btn-refresh { background: var(--white); border: 1.5px solid var(--border); padding: 9px 20px; border-radius: 10px; font-weight: 700; font-size: 0.85rem; color: var(--text-primary); }
        .btn-refresh:hover { background: var(--cream); }
        .btn-export { background: linear-gradient(135deg, #1f9d6a, #34b380); border: none; padding: 9px 20px; border-radius: 10px; font-weight: 700; font-size: 0.85rem; color: white; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .btn-export:hover { color: white; opacity: 0.92; }

        {{-- Icon + visible label (unlike manage-donations.blade.php's own icon-only-circle
             definition of these same class names) — these now live in the spacious detail
             modal's footer, not a cramped table cell, so there's room to say what each one
             does instead of relying purely on a tooltip. --}}
        .btn-action-edit, .btn-action-delete, .btn-action-resend, .btn-action-approve, .btn-action-checkstatus {
            border: none; padding: 8px 16px; border-radius: 8px; font-size: 0.82rem; font-weight: 700; transition: 0.15s;
            display: inline-flex; align-items: center; gap: 6px; margin: 2px;
        }
        .btn-action-edit i, .btn-action-delete i, .btn-action-resend i, .btn-action-approve i, .btn-action-checkstatus i { font-size: 0.92rem; }
        .btn-action-edit { background: rgba(200,155,60,0.14); color: var(--gold-hover); }
        .btn-action-edit:hover { background: var(--gold); color: white; }
        .btn-action-delete { background: var(--error-bg); color: var(--error); }
        .btn-action-delete:hover { background: var(--error); color: white; }
        .btn-action-resend { background: rgba(42,111,219,0.1); color: #2a6fdb; }
        .btn-action-resend:hover { background: #2a6fdb; color: white; }
        .btn-action-approve { background: var(--success-bg); color: var(--success); }
        .btn-action-approve:hover { background: var(--success); color: white; }
        .btn-action-checkstatus { background: var(--pending-bg); color: var(--warning); }
        .btn-action-checkstatus:hover { background: var(--warning); color: white; }

        {{-- The one action a Pending transaction actually needs taken on it — solid-filled
             and bigger than its siblings so it reads as the primary action for that row,
             not just another item in a row of equal-weight icon buttons. --}}
        .btn-action-approve-prominent { border: none; background: var(--success); color: white; padding: 11px 22px; border-radius: 10px; font-size: 0.9rem; font-weight: 800; display: inline-flex; align-items: center; gap: 8px; margin: 2px; box-shadow: 0 2px 10px rgba(31,157,106,0.3); }
        .btn-action-approve-prominent i { font-size: 1.05rem; }
        .btn-action-approve-prominent:hover { background: #178a5c; color: white; }

        /* ---------- Dashboard pane ---------- */
        .stat-tile { background: var(--white); border-radius: 14px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(31,42,55,0.04); border: 1px solid var(--border); display: flex; align-items: center; gap: 14px; min-width: 0; }
        .stat-tile .stat-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; color: white; flex-shrink: 0; }
        .stat-tile .stat-text { min-width: 0; }
        .stat-tile .label { color: var(--text-secondary); font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.06em; font-weight: 700; }
        .stat-tile .value { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; font-size: 1.3rem; font-weight: 700; color: var(--text-primary); margin-top: 2px; overflow-wrap: break-word; }

        .breakdown-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0; border-bottom: 1px solid var(--border); }
        .breakdown-row:last-child { border-bottom: none; }
        .breakdown-row .breakdown-bar-wrap { flex: 1; min-width: 0; }
        .breakdown-row .breakdown-label { display: flex; justify-content: space-between; font-size: 0.85rem; font-weight: 600; color: var(--text-primary); margin-bottom: 6px; }
        .breakdown-row .breakdown-bar-bg { height: 8px; border-radius: 6px; background: var(--cream); overflow: hidden; }
        .breakdown-row .breakdown-bar-fill { height: 100%; background: linear-gradient(90deg, var(--gold), var(--gold-hover)); border-radius: 6px; }

        .fullscreen-hint { position: fixed; top: 90px; left: 50%; transform: translateX(-50%); background: rgba(31,42,55,0.92); color: white; padding: 10px 22px; border-radius: 40px; font-size: 0.85rem; font-weight: 600; z-index: 200; box-shadow: 0 10px 24px rgba(0,0,0,0.2); }
        .qe-toast { position: fixed; bottom: 24px; right: 24px; background: var(--success); color: white; padding: 16px 24px; border-radius: 12px; font-weight: 700; box-shadow: 0 14px 34px rgba(0,0,0,0.18); z-index: 999; display: none; font-size: 1rem; }
        .qe-toast.error { background: var(--error); }

        /* ---------- Responsive / iPad ---------- */
        @media (max-width: 1023px) {
            .sidebar-toggle { display: inline-flex; align-items: center; justify-content: center; }
            .app-sidebar { position: fixed; left: 0; top: 70px; height: calc(100vh - 70px); transform: translateX(-100%); box-shadow: 0 0 40px rgba(0,0,0,0.2); z-index: 50; }
            .app-sidebar.open { transform: translateX(0); }
            .sidebar-backdrop { display: none; position: fixed; left: 0; right: 0; top: 70px; bottom: 0; background: rgba(31,42,55,0.4); z-index: 45; }
            .sidebar-backdrop.show { display: block; }
        }
        @media (max-width: 600px) {
            .topbar-temple-sub { display: none; }
            .console-topbar { padding: 12px 16px; }
        }

        /* ---------- mx51 (CBA SCI) refund modal — same Action Framework UI as the Donation
           POS purchase modal, copied verbatim from event-pos-donation.blade.php so a refund
           shows the identical buttons/Pairing ID/TID/Transaction ID/Version/signature
           experience mx51's own certification material expects. Duplicated here rather than
           extracted into a shared file to keep the already-certified POS pages untouched. ---------- */
        .eft-modal-overlay {
            position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 1000;
            display: none; align-items: center; justify-content: center; padding: 20px;
        }
        .eft-modal-overlay.active { display: flex; }

        /* EFT Terminal Settings pane — covers the wait for the live mx51 pairing-info check
           (see openEftSettingsPane() below) so the pane never flashes stale "Paired" data
           before self-healing it; a plain spinner, not the full modal chrome, since there's
           nothing to interact with here. */
        .eft-settings-loading-overlay {
            position: fixed; inset: 0; background: rgba(249,243,231,0.92); z-index: 1500;
            display: none; align-items: center; justify-content: center; flex-direction: column; gap: 14px;
        }
        .eft-settings-loading-overlay.active { display: flex; }
        .eft-settings-loading-spinner {
            width: 40px; height: 40px; border-radius: 50%; border: 4px solid rgba(107,15,26,0.2);
            border-top-color: var(--maroon); animation: eft-settings-spin 0.8s linear infinite;
        }
        @keyframes eft-settings-spin { to { transform: rotate(360deg); } }
        .eft-settings-loading-text { font-weight: 700; color: var(--maroon); font-size: 0.95rem; }
        .eft-modal {
            background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 460px;
            max-height: calc(100vh - 40px); box-shadow: 0 24px 60px rgba(0,0,0,0.35);
            overflow: hidden; text-align: center; display: flex; flex-direction: column;
        }
        {{-- Header colour reacts to the refund flow's own status-box state class (already
             toggled by the existing, untouched polling JS) via :has() — the app's own maroon
             brand while in progress, green once approved, red once declined/failed. Zero JS
             changes needed. --}}
        .eft-modal-header {
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #a70918 0%, #d95f6b 100%);
            color: white; padding: 18px 20px; font-weight: 800; letter-spacing: 0.06em;
            font-size: 0.95rem; text-transform: uppercase; flex-shrink: 0;
        }
        .eft-modal:has(.eft-modal-status-box.success) .eft-modal-header {
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #12b76a 0%, #039855 100%);
        }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header {
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.14), transparent 60%), linear-gradient(135deg, #F04438 0%, #D92D20 55%, #B42318 100%);
        }
        {{-- min-height:0 is the flexbox gotcha fix — without it a flex child never actually
             shrinks to scroll, it just overflows its parent instead. --}}
        .eft-modal-body { padding: 22px 22px 20px; overflow-y: auto; min-height: 0; }
        .eft-modal-amount { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; font-size: 2.4rem; font-weight: 700; color: var(--text-primary); margin-bottom: 14px; }
        .eft-modal-status-box {
            background: var(--cream); border: 2px solid var(--border); border-radius: var(--radius-md);
            padding: 16px; min-height: 72px; display: flex; flex-direction: column;
            align-items: center; justify-content: center; gap: 6px; margin-bottom: 16px;
            transition: background-color .15s, border-color .15s;
        }
        {{-- Tinted per state (not just the icon/text) so approve/decline reads at a glance
             instead of blending into the same neutral box the whole flow sits in. --}}
        .eft-modal-status-box.success { background: rgba(16,185,129,0.08); border-color: rgba(16,185,129,0.4); }
        .eft-modal-status-box.error { background: rgba(239,68,68,0.08); border-color: rgba(239,68,68,0.4); }
        .eft-modal-spinner {
            width: 26px; height: 26px; border-radius: 50%;
            border: 3px solid rgba(200,155,60,0.25); border-top-color: var(--gold);
            animation: eftSpin 0.8s linear infinite; margin-bottom: 4px; display: none;
        }
        .eft-modal-status-box.pending .eft-modal-spinner { display: block; }
        .eft-modal-status-icon { font-size: 2rem; margin-bottom: 2px; display: none; }
        .eft-modal-status-box.success .eft-modal-status-icon.icon-success { display: block; color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-icon.icon-error { display: block; color: var(--error); }
        .eft-modal-status-line { font-weight: 700; font-size: 1.05rem; color: var(--text-primary); letter-spacing: 0.02em; }
        .eft-modal-status-box.success .eft-modal-status-line { color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-line { color: var(--error); }
        @keyframes eftSpin { to { transform: rotate(360deg); } }
        .eft-modal-cancel-btn {
            width: 100%; padding: 14px; border-radius: var(--radius-sm); border: 2px solid var(--border);
            background: var(--white); color: var(--text-secondary); font-weight: 700; font-size: 0.95rem;
        }
        .eft-modal-cancel-btn:active { background: var(--cream); }

        /* CBA Smart Terminal (mx51 SCI) — dynamic Action Framework elements, rendered from
           whatever pos_instructions the terminal sends for this step (text/button/input/
           image). */
        .sci-af-row { display: flex; gap: 8px 12px; flex-wrap: wrap; align-items: center; margin-bottom: 8px; }
        .sci-af-row:last-child { margin-bottom: 0; }
        .sci-af-text { font-size: 0.88rem; color: var(--text-secondary); text-align: left; }
        {{-- Outlined, same blue accent as the Donation Recorded popup's OK button and this
             modal's own header highlight — one shared payment-flow palette, not a block of
             solid colour identical to the header above it. --}}
        .sci-af-btn { flex: 1 1 auto; min-width: 90px; padding: 10px 10px; border-radius: var(--radius-sm); border: 2px solid #1570EF; font-weight: 700; font-size: 0.88rem; color: #1570EF; background: var(--white); }
        .sci-af-btn:active { background: #EFF6FF; }
        {{-- flex-wrap lets a long label (mx51's own test fields can be verbose, e.g.
             "Input 1 (input_name_1_...)") drop to its own line above the input instead of
             forcing the row wider than the modal. --}}
        .sci-af-input-wrap { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; flex: 1 1 100%; }
        .sci-af-input-label { font-size: 0.8rem; color: var(--text-secondary); }
        .sci-af-input { flex: 1 1 160px; min-width: 120px; padding: 9px 12px; border-radius: var(--radius-sm); border: 2px solid var(--border); font-size: 0.88rem; }
        {{-- Capped height — mx51's own supplied branding image is a real `type: 'image'`
             element rendered like any other, not a locally bundled logo; without a height cap
             it could render at an arbitrarily large natural size. --}}
        .sci-af-image { max-width: 100%; max-height: 64px; display: block; margin: 6px auto; border-radius: var(--radius-sm); }
        .sci-af-details { text-align: left; font-size: 0.78rem; color: var(--text-secondary); line-height: 1.45; }
        #eftModalActionFramework { margin-bottom: 10px; }

        /* Manual recovery override — CBA SCI has no cancel API, so once a transaction has
           actually started, "Cancel" is replaced by an honest "confirm the real outcome"
           prompt instead of pretending the payment can be stopped mid-flight. */
        .eft-modal-override p { font-size: 0.9rem; color: var(--text-secondary); margin-bottom: 14px; }
        .eft-modal-override-actions { display: flex; gap: 10px; margin-bottom: 10px; }
        .eft-override-btn { flex: 1 1 auto; padding: 13px 10px; border-radius: var(--radius-sm); border: 2px solid transparent; font-weight: 700; font-size: 0.9rem; color: #fff; }
        .eft-override-btn.eft-override-yes { background: var(--success); }
        .eft-override-btn.eft-override-no { background: var(--error); }

        /* Soft-copy receipt viewer — mx51 returns the exact printed receipt text once a
           transaction is finalised (merchant_receipt/customer_receipt on sci_transactions);
           this just displays it verbatim rather than reformatting it, since it's the same
           text a compliance-reviewed physical receipt would show. */
        .receipt-tabs { display: flex; gap: 8px; margin-bottom: 14px; }
        .receipt-tab { flex: 1; padding: 9px; border-radius: var(--radius-sm); border: 1.5px solid var(--border); background: var(--cream); font-weight: 700; font-size: 0.85rem; color: var(--text-secondary); }
        .receipt-tab.active { border-color: var(--maroon); background: var(--maroon); color: #fff; }
        .receipt-paper { background: #fff; border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 14px; text-align: left; max-height: 360px; overflow-y: auto; margin-bottom: 14px; }
        .receipt-paper pre { font-family: 'Courier New', ui-monospace, monospace; font-size: 0.78rem; line-height: 1.45; white-space: pre-wrap; word-break: break-word; margin: 0; color: #1a1a1a; }
        .receipt-meta { font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 12px; }
    </style>
    <link href="{{ asset('vendor/fonts/plus-jakarta-sans/plus-jakarta-sans.css') }}" rel="stylesheet">
    <link href="{{ asset('css/admin-theme.css') }}?v={{ @filemtime(public_path('css/admin-theme.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/admin-ui.css') }}?v={{ @filemtime(public_path('css/admin-ui.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/event-console-admin.css') }}?v={{ @filemtime(public_path('css/event-console-admin.css')) }}" rel="stylesheet">
</head>
<body class="adm-body ec-body">
    @php
        $backRoute = session('active_role', auth()->user()->role ?? null) === 'Event Coordinator' ? 'event-coordinator.my-events' : 'admin.events.index';
        $backLabel = $backRoute === 'event-coordinator.my-events' ? 'My Events' : 'Events';
    @endphp
    <div class="app-shell-wrap">
        @include('partials.test-banner')
        <div class="app-shell">
            <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
            <aside class="app-sidebar" id="appSidebar">
                <div class="ec-sb-brand">
                    @if($temple['logo'] ?? null)<img src="{{ $temple['logo'] }}" class="topbar-logo" alt="">@endif
                    <div class="ec-sb-brand__text">
                        <div class="topbar-temple-name">{{ $temple['name'] ?? 'Temple' }}</div>
                        @if($temple['subtitle'] ?? null)<div class="topbar-temple-sub">{{ $temple['subtitle'] }}</div>@endif
                    </div>
                </div>
                <div class="sidebar-nav">
                    <div class="ec-sb-label">Event portal</div>
                    <button type="button" class="sidebar-link active" data-pane="pane-dashboard"><i class="bi bi-speedometer2"></i><span>Dashboard</span></button>
                    @if($canAddDonation)
                    <a href="{{ route('admin.events.pos', $event->event_id) }}" class="sidebar-link"><i class="bi bi-lightning-charge-fill"></i><span>Donation</span></a>
                    @endif
                    {{-- One way into tickets: the ticket POS (selling, check-in, dashboard, ticket types, design, settings). --}}
                    @php
                        $tkUser = auth()->user();
                        $tkOn = \App\Services\EventTicketAccess::enabledFor($event);
                        $tkKey = $event->slug ?? $event->event_id;
                        $tkUrl = null;
                        if (\App\Services\EventTicketAccess::canSell($event, $tkUser) && ($tkOn || \App\Services\EventTicketAccess::canCoordinate($event, $tkUser))) {
                            $tkUrl = route('admin.events.tickets.counter', $tkKey);
                        } elseif (\App\Services\EventTicketAccess::canView($event, $tkUser) && ($tkOn || \App\Services\EventTicketAccess::canManage($event, $tkUser))) {
                            $tkUrl = route('admin.events.tickets', $tkKey);
                        }
                    @endphp
                    @if($tkUrl)
                    <a href="{{ $tkUrl }}" class="sidebar-link"><i class="bi bi-ticket-perforated"></i><span>Event Tickets</span></a>
                    @endif
                    <button type="button" class="sidebar-link" data-pane="pane-table"><i class="bi bi-card-list"></i><span>All Transactions</span></button>
                    @if($canEditEvent)
                    <button type="button" class="sidebar-link" data-pane="pane-settings"><i class="bi bi-gear-fill"></i><span>Settings</span></button>
                    @endif
                    @if($canManageEventCoordinators)
                    <button type="button" class="sidebar-link" data-pane="pane-coordinators"><i class="bi bi-people-fill"></i><span>Event Coordinators</span></button>
                    @endif
                    @if($canEditEvent)
                    <button type="button" class="sidebar-link" data-pane="pane-eft-settings"><i class="bi bi-sliders"></i><span>EFT Terminal Settings</span></button>
                    @endif
                    @if($canSettleCash)
                    <button type="button" class="sidebar-link" data-pane="pane-cash-banking"><i class="bi bi-cash-stack"></i><span>Settlements</span></button>
                    @endif
                    @if($canViewEventLogs)
                    <button type="button" class="sidebar-link" data-pane="pane-logs"><i class="bi bi-journal-text"></i><span>Logs</span></button>
                    @endif
                </div>
                <div class="sidebar-decoration">
                    <p class="copyright">&copy; {{ date('Y') }} {{ $temple['legal_name'] ?? $temple['name'] ?? '' }}</p>
                    <p class="powered-by-label">Powered by</p>
                    <div class="sidebar-brand-row">
                        <img src="{{ asset('images/SievesPos_simple_logo.png') }}" alt="SievesPOS">
                        <span class="version">v{{ config('sievespos.version') }}</span>
                    </div>
                    <a href="https://sievesvision.com" target="_blank" rel="noopener" class="sidebar-site-link">sievesvision.com</a>
                </div>
            </aside>

            <div class="app-main">
                <header class="console-topbar">
                    <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Show or hide the menu"><i class="bi bi-list"></i></button>
                    <div class="topbar-event-title">
                        <nav class="ec-crumb" aria-label="Breadcrumb"><a href="{{ route($backRoute) }}">{{ $backLabel }}</a><i class="bi bi-chevron-right"></i><span>Event portal</span></nav>
                        <h1>{{ $event->event_name }}</h1>
                    </div>
            <div class="topbar-right">
                <div class="topbar-clock" id="topbarClock">
                    <div class="clock-date"><i class="bi bi-calendar3 me-1"></i><span id="clockDate"></span></div>
                    <div class="clock-time" id="clockTime"></div>
                </div>
                <button type="button" class="btn-fullscreen-icon" id="fullscreenBtn" title="Toggle fullscreen"><i class="bi bi-arrows-fullscreen"></i></button>
                <div class="dropdown">
                    <button class="admin-pill dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle"></i><span>{{ \Illuminate\Support\Str::limit(auth()->user()->name ?? 'Admin', 14) }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @if($switchableEvents->count())
                        <li><h6 class="dropdown-header">Switch Event</h6></li>
                        @foreach($switchableEvents as $switchEvent)
                        <li><a class="dropdown-item" href="{{ route('admin.events.portal', $switchEvent->slug ?? $switchEvent->event_id) }}"><i class="bi bi-arrow-left-right me-2"></i>{{ $switchEvent->event_name }}</a></li>
                        @endforeach
                        <li><hr class="dropdown-divider"></li>
                        @endif
                        <li><a class="dropdown-item" href="{{ route($backRoute) }}"><i class="bi bi-collection me-2"></i>All Events</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="{{ route('logout') }}"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </div>
            </div>
                </header>
                <div class="console-body">
                @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
                @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
                @unless($event->acceptsDonationsSwitch())<div class="alert alert-warning"><i class="bi bi-slash-circle me-1"></i> Donations are switched off for this event, so new donations can't be recorded here or on the donation counter. Turn them on in Settings &gt; Public Page.</div>@endunless
                {{-- Testing Mode only (real emails aren't actually sent there) — the same
                     "here's the link directly, since there's no inbox to check" fallback used
                     elsewhere for password setup links. --}}
                @if(session('pos_pin_setup_link'))
                <div class="alert alert-info">
                    PIN setup link for <strong>{{ session('pos_pin_setup_link.name') }}</strong>:
                    <a href="{{ session('pos_pin_setup_link.url') }}" target="_blank">{{ session('pos_pin_setup_link.url') }}</a>
                </div>
                @endif
                <!-- DASHBOARD -->
                @php
                    // Presentation only: every figure below is derived from data this page
                    // already loads ($rows, $summary, the trends, $cashPreview).
                    $ecCur = $temple['currency'] ?? '';
                    $ecSym = in_array($ecCur, ['AUD', ''], true) ? '$' : $ecCur . ' ';
                    $ecMoney = fn ($v, $dp = 2) => $ecSym . number_format((float) $v, $dp);
                    $ecHour = (int) now()->format('G');
                    $ecGreet = $ecHour < 12 ? 'Good morning' : ($ecHour < 17 ? 'Good afternoon' : 'Good evening');
                    $ecNameParts = preg_split('/\s+/', trim((string) (auth()->user()->name ?? '')));
                    $ecGreetName = count($ecNameParts) > 1 ? $ecNameParts[0] . ' ' . mb_strtoupper(mb_substr(end($ecNameParts), 0, 1)) . '.' : ($ecNameParts[0] ?? '');
                    $ecReceivedOf = fn ($r) => \App\Services\DonationTotals::received($r);
                    $ecPaidRows = $rows->filter(fn ($r) => \App\Services\DonationTotals::hasReceived($r));
                    $ecLiveRows = $rows->filter(fn ($r) => !in_array($r->payment_status, ['Cancelled', 'Failed', 'Refunded'], true));
                    $ecPledged = $ecLiveRows->sum(fn ($r) => (float) $r->amount);
                    $ecCollectPct = $ecPledged > 0 ? min(100, (int) floor($summary['paid_total'] / $ecPledged * 100)) : 0;
                    $ecAvgGift = $summary['paid_count'] > 0 ? $summary['paid_total'] / $summary['paid_count'] : 0;
                    $ecLargest = $ecPaidRows->map($ecReceivedOf)->max() ?? 0;
                    $ecTodayCount = $ecPaidRows->where('donation_date', now()->toDateString())->count();
                    $ecThisWeek = (float) ($weeklyTrend->last()['total'] ?? 0);
                    $ecLastWeek = (float) ($weeklyTrend->slice(-2, 1)->first()['total'] ?? 0);
                    $ecWeekDelta = $ecLastWeek > 0 ? (int) round(100 * ($ecThisWeek - $ecLastWeek) / $ecLastWeek) : null;
                    $ecFullyPaid = $ecLiveRows->where('donation_status', 'Completed')->count();
                    $ecPartPaid = $ecLiveRows->where('donation_status', 'Partially Paid')->count();
                    $ecNotPaid = $ecLiveRows->filter(fn ($r) => $r->donation_status === 'Pending' && (float) $r->total_paid <= 0)->count();
                    $ecToConfirm = $rows->flatMap(fn ($r) => $r->payments->where('payment_status', 'Pending'));
                    $ecOpenPledges = $ecLiveRows->filter(fn ($r) => (float) $r->outstanding_balance > 0 && in_array($r->donation_status, ['Pending', 'Partially Paid'], true));
                    $ecFailedAttempts = $canEditEvent ? ($eftOrphanRows ?? collect())->filter(function ($o) {
                        $t = $o->txn;
                        if (($t->txn_type ?? null) === 'refund') { return false; }
                        return $o->provider === 'linkly'
                            ? !in_array($t->status, ['approved', 'initiated', 'in_progress'], true)
                            : !($t->result_financial_status === 'APPROVED' || in_array($t->status, ['PENDING', 'AWAITING_POS'], true));
                    })->count() : 0;
                    // One entry per actual person: a guest is their name plus email (or mobile), so
                    // different people who share an address — family members, or a staff email typed
                    // at the counter — aren't merged under whichever name came first. The "doesn't
                    // want to share any details" placeholder (The well wisher / admin@hasq.org) is
                    // many unrelated anonymous gifts, not one donor, so it's left out.
                    $ecTopDonors = $ecPaidRows
                        ->reject(fn ($r) => $r->donation_type === 'guest' && strtolower(trim((string) $r->email)) === 'admin@hasq.org' && strtolower(trim((string) $r->display_name)) === 'the well wisher')
                        ->groupBy(fn ($r) => $r->donation_type === 'devotee'
                            ? 'd' . $r->devotee_id
                            : 'g' . mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $r->display_name))) . '|' . strtolower(trim((string) ($r->email ?: $r->mobile ?: ''))))
                        ->map(fn ($g) => (object) ['name' => $g->first()->display_name, 'total' => $g->sum($ecReceivedOf), 'count' => $g->count()])
                        ->sortByDesc('total')->take(5)->values();
                    $ecTopDonorMax = $ecTopDonors->max('total') ?: 1;
                    $ecTopMethod = collect($summary['method_totals'])->sortDesc()->keys()->first();
                    $ecTopMethodShare = $ecTopMethod && $summary['paid_total'] > 0 ? (int) round($summary['method_totals'][$ecTopMethod] / $summary['paid_total'] * 100) : 0;
                    $ecMethodColour = ['Cash' => 'c5', 'EFT Terminal' => 'c0', 'Bank Transfer' => 'c1', 'Stripe' => 'c3', 'Cheque' => 'c2', 'EFT Manual' => 'c4'];
                    $ecInitials = function ($name) {
                        $p = preg_split('/\s+/', trim((string) $name));
                        return mb_strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
                    };
                    $ecEventDate = $event->event_date && empty($event->date_tbc) ? \Carbon\Carbon::parse($event->event_date) : null;
                    $ecStatusTone = match ($event->status ?? '') { 'Ongoing' => 'green', 'Upcoming' => 'blue', 'Completed' => 'slate', 'Cancelled' => 'red', default => 'slate' };
                @endphp
                <div class="console-pane active" id="pane-dashboard">
                <div class="dash">
                    <section class="dash-hero">
                        <div>
                            <p class="dash-hero__eyebrow"><i class="bi bi-calendar3"></i> {{ now()->format('l j F Y') }}</p>
                            <h1 class="dash-hero__title">{{ $ecGreet }}{{ $ecGreetName ? ', ' . $ecGreetName : '' }}</h1>
                            <p class="dash-hero__sub">
                                Here's how <strong>{{ $event->event_name }}</strong> is going
                                @if($ecEventDate) · {{ $ecEventDate->format('j M Y') }}@endif
                                @if($event->status) <span class="dash-badge dash-badge--{{ $ecStatusTone }} ms-1">{{ $event->status }}</span>@endif
                            </p>
                        </div>
                        <div class="ec-hero-actions">
                            <button type="button" class="dash-refresh" title="Figures are live. Click to refresh." onclick="try { localStorage.setItem('consoleActivePane', 'pane-dashboard'); } catch (e) {} location.reload();">
                                <i class="bi bi-arrow-clockwise"></i><span>Updated {{ now()->format('g:i a') }}</span>
                            </button>
                            @if($canAddDonation)
                            <a href="{{ route('admin.events.pos', $event->event_id) }}" class="dash-btn"><i class="bi bi-lightning-charge"></i>Open POS</a>
                            <button type="button" class="dash-btn dash-btn--primary" data-bs-toggle="modal" data-bs-target="#addTransactionModal"><i class="bi bi-plus-lg"></i>Add transaction</button>
                            @endif
                        </div>
                    </section>

                    <section class="dash-kpis" aria-label="Key figures">
                        <button type="button" class="dash-kpi" data-pane="pane-table">
                            <span class="dash-kpi__icon tone-green"><i class="bi bi-cash-coin"></i></span>
                            <span class="dash-kpi__label">Received</span>
                            <span class="dash-kpi__value {{ $summary['paid_total'] > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $ecMoney($summary['paid_total']) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($summary['paid_count']) }} {{ $summary['paid_count'] === 1 ? 'donation' : 'donations' }}@if($summary['paid_count']) · average {{ $ecMoney($ecAvgGift) }}@endif</span>
                        </button>
                        <button type="button" class="dash-kpi" data-pane="pane-table">
                            <span class="dash-kpi__icon tone-violet"><i class="bi bi-hourglass-split"></i></span>
                            <span class="dash-kpi__label">Still owed</span>
                            @if($summary['pending_total'] > 0)
                                <span class="dash-kpi__value">{{ $ecMoney($summary['pending_total']) }}</span>
                                <span class="dash-kpi__sub">{{ number_format($summary['pending_count']) }} {{ $summary['pending_count'] === 1 ? 'pledge or pending payment' : 'pledges & pending payments' }}</span>
                            @else
                                <span class="dash-kpi__value dash-kpi__value--empty">{{ $ecMoney(0) }}</span>
                                <span class="dash-kpi__sub">Nothing outstanding</span>
                            @endif
                        </button>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-rose"><i class="bi bi-people"></i></span>
                            <span class="dash-kpi__label">Donors</span>
                            <span class="dash-kpi__value {{ $summary['total_donors'] ? '' : 'dash-kpi__value--empty' }}">{{ number_format($summary['total_donors']) }}</span>
                            <span class="dash-kpi__sub">@if($ecLargest > 0)Largest gift {{ $ecMoney($ecLargest) }}@else No gifts received yet @endif</span>
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-blue"><i class="bi bi-calendar-check"></i></span>
                            <span class="dash-kpi__label">Today</span>
                            <span class="dash-kpi__value {{ $summary['today_total'] > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $ecMoney($summary['today_total']) }}</span>
                            <span class="dash-kpi__sub">{{ $ecTodayCount }} {{ $ecTodayCount === 1 ? 'gift' : 'gifts' }} today · this week {{ $ecMoney($ecThisWeek, 0) }}</span>
                        </div>
                    </section>

                    @if($ticketSummary)
                    <section class="dash-kpis ec-ticket-kpis" aria-label="Ticket sales">
                        <button type="button" class="dash-kpi" data-pane="pane-table" data-open-tickets="1">
                            <span class="dash-kpi__icon tone-amber"><i class="bi bi-ticket-perforated"></i></span>
                            <span class="dash-kpi__label">Ticket sales</span>
                            <span class="dash-kpi__value {{ $ticketSummary['income'] > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $ecMoney($ticketSummary['income']) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($ticketSummary['booking_count']) }} {{ $ticketSummary['booking_count'] === 1 ? 'booking' : 'bookings' }} · today {{ $ecMoney($ticketSummary['today'], 0) }} · this week {{ $ecMoney($ticketSummary['this_week'], 0) }}</span>
                        </button>
                        <button type="button" class="dash-kpi" data-pane="pane-table" data-open-tickets="1">
                            <span class="dash-kpi__icon tone-teal"><i class="bi bi-people-fill"></i></span>
                            <span class="dash-kpi__label">Tickets sold</span>
                            <span class="dash-kpi__value {{ $ticketSummary['seats_sold'] ? '' : 'dash-kpi__value--empty' }}">{{ number_format($ticketSummary['seats_sold']) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($ticketSummary['seats_in_books']) }} more in paper books</span>
                        </button>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-blue"><i class="bi bi-door-open"></i></span>
                            <span class="dash-kpi__label">Seats left</span>
                            @if($ticketSummary['seats_left'] !== null)
                                <span class="dash-kpi__value">{{ number_format($ticketSummary['seats_left']) }}</span>
                                <span class="dash-kpi__sub">of {{ number_format($ticketSummary['capacity']) }} · tickets {{ $ticketSummary['enabled'] ? 'on sale' : 'switched off' }}</span>
                            @else
                                <span class="dash-kpi__value dash-kpi__value--empty">No limit</span>
                                <span class="dash-kpi__sub">Tickets {{ $ticketSummary['enabled'] ? 'on sale' : 'switched off' }}</span>
                            @endif
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-green"><i class="bi bi-safe"></i></span>
                            <span class="dash-kpi__label">Event total</span>
                            <span class="dash-kpi__value">{{ $ecMoney($summary['paid_total'] + $ticketSummary['income']) }}</span>
                            <span class="dash-kpi__sub">Donations {{ $ecMoney($summary['paid_total'], 0) }} + tickets {{ $ecMoney($ticketSummary['income'], 0) }}</span>
                        </div>
                    </section>
                    @endif

                    <section class="dash-grid">
                        <article class="dash-card dash-span-3">
                            <header class="dash-card__head">
                                <div>
                                    <h2><i class="bi bi-bar-chart-line"></i> Money received</h2>
                                    <span class="dash-card__hint">Paid donations, including the received part of pledges</span>
                                </div>
                                <nav class="dash-seg trend-toggle" aria-label="Group by">
                                    <button type="button" class="active" id="trendToggleWeekly">Weekly</button>
                                    <button type="button" id="trendToggleMonthly">Monthly</button>
                                </nav>
                            </header>
                            <div class="trend-chart" id="trendChartWeekly"><div class="dash-chart" style="height:250px"><canvas id="ecTrendWeekly" aria-label="Money received by week"></canvas></div></div>
                            <div class="trend-chart" id="trendChartMonthly" style="display:none;"><div class="dash-chart" style="height:250px"><canvas id="ecTrendMonthly" aria-label="Money received by month"></canvas></div></div>
                        </article>

                        <article class="dash-card">
                            <header class="dash-card__head"><h2><i class="bi bi-bullseye"></i> Pledge collection</h2></header>
                            @if($ecPledged > 0)
                                <div class="ec-ring" style="--p: {{ $ecCollectPct }};">
                                    <div class="ec-ring__inner"><strong>{{ $ecCollectPct }}<small>%</small></strong><span>collected</span></div>
                                </div>
                                <p class="ec-ring__caption">{{ $ecMoney($summary['paid_total'], 0) }} of {{ $ecMoney($ecPledged, 0) }} pledged</p>
                                <ul class="dash-legend ec-legend-1">
                                    <li><span class="dash-legend__dot" style="background:#16a34a"></span><span class="dash-legend__name">Fully paid</span><span class="dash-legend__val">{{ $ecFullyPaid }}</span></li>
                                    <li><span class="dash-legend__dot" style="background:#f59e0b"></span><span class="dash-legend__name">Part paid</span><span class="dash-legend__val">{{ $ecPartPaid }}</span></li>
                                    <li><span class="dash-legend__dot" style="background:#8b5cf6"></span><span class="dash-legend__name">Nothing paid yet</span><span class="dash-legend__val">{{ $ecNotPaid }}</span></li>
                                </ul>
                            @else
                                <p class="dash-empty"><i class="bi bi-inbox"></i> No donations recorded yet.</p>
                            @endif
                        </article>
                    </section>

                    <section class="dash-grid">
                        <article class="dash-card dash-span-2">
                            <header class="dash-card__head">
                                <h2><i class="bi bi-flag"></i> Needs attention</h2>
                                @php $ecAttnCount = ($ecToConfirm->count() ? 1 : 0) + ($ecOpenPledges->count() ? 1 : 0) + ($ecFailedAttempts ? 1 : 0); @endphp
                                <span class="dash-card__hint">{{ $ecAttnCount ? $ecAttnCount . ' to look at' : 'Nothing waiting' }}</span>
                            </header>
                            @if($ecAttnCount)
                            <ul class="dash-attn">
                                @if($ecToConfirm->count())
                                <li><button type="button" data-pane="pane-table" class="ec-attn-link">
                                    <span class="dash-attn__icon tone-amber"><i class="bi bi-bank"></i></span>
                                    <span class="dash-attn__body"><strong>{{ $ecToConfirm->count() }} {{ $ecToConfirm->count() === 1 ? 'payment' : 'payments' }} to confirm</strong><small>{{ $ecMoney($ecToConfirm->sum('amount')) }} in bank transfers or other payments waiting to be checked</small></span>
                                    <i class="bi bi-chevron-right dash-attn__go"></i>
                                </button></li>
                                @endif
                                @if($ecOpenPledges->count())
                                <li><button type="button" data-pane="pane-table" class="ec-attn-link">
                                    <span class="dash-attn__icon tone-violet"><i class="bi bi-journal-bookmark"></i></span>
                                    <span class="dash-attn__body"><strong>{{ $ecOpenPledges->count() }} {{ $ecOpenPledges->count() === 1 ? 'pledge has' : 'pledges have' }} a balance</strong><small>{{ $ecMoney($ecOpenPledges->sum('outstanding_balance')) }} still to collect</small></span>
                                    <i class="bi bi-chevron-right dash-attn__go"></i>
                                </button></li>
                                @endif
                                @if($ecFailedAttempts)
                                <li><button type="button" data-pane="pane-table" class="ec-attn-link">
                                    <span class="dash-attn__icon tone-red"><i class="bi bi-credit-card-2-front"></i></span>
                                    <span class="dash-attn__body"><strong>{{ $ecFailedAttempts }} card {{ $ecFailedAttempts === 1 ? 'payment' : 'payments' }} declined or cancelled</strong><small>Check whether the donor paid another way</small></span>
                                    <i class="bi bi-chevron-right dash-attn__go"></i>
                                </button></li>
                                @endif
                            </ul>
                            @else
                            <div class="dash-allclear"><i class="bi bi-check-circle-fill"></i> All clear: no payments to confirm and no pledges with a balance.</div>
                            @endif
                        </article>

                        <article class="dash-card dash-span-2 recent-mini-card">
                            @if($canSettleCash)
                            {{-- The till for this event: what's expected and when it was last counted. --}}
                            <header class="dash-card__head">
                                <h2><i class="bi bi-cash-stack"></i> Current Settlement</h2>
                                <span class="dash-card__hint">Last settled {{ $lastSettlementDate ? $lastSettlementDate->format('j M Y') : 'never' }}</span>
                            </header>
                            <div class="ec-figures">
                                <div><span>Opening Balance</span><strong>{{ $ecMoney($cashPreview['opening_balance']) }}</strong></div>
                                <div><span>Cash Received</span><strong>{{ $ecMoney($cashPreview['cash_received']) }}</strong></div>
                                <div class="is-key"><span>Expected in Till</span><strong>{{ $ecMoney(\App\Services\CashSettlementService::expectedInTill($cashPreview)) }}</strong></div>
                                <div><span>Last Settled</span><strong>{{ $lastSettlementDate ? $lastSettlementDate->format('d M Y') : 'Never yet' }}</strong></div>
                            </div>
                            <button type="button" class="dash-btn ec-card-foot-btn" data-pane="pane-cash-banking">Go to Settlements <i class="bi bi-arrow-right"></i></button>
                            @else
                            <header class="dash-card__head"><h2><i class="bi bi-clock-history"></i> Recent Donations</h2></header>
                            <ul class="dash-activity ec-activity-1">
                                @forelse($rows->take(6) as $row)
                                <li>
                                    <span class="dash-avatar">{{ $ecInitials($row->display_name) }}</span>
                                    <span class="dash-activity__text"><strong>{{ $row->display_name }}</strong><small>{{ $ecMoney($row->amount) }}</small></span>
                                    <span class="status-pill status-{{ strtolower($row->payment_status) }}">{{ $row->payment_status === 'Paid' ? 'Completed' : $row->payment_status }}</span>
                                    <time>{{ date('j M', strtotime($row->donation_date)) }}</time>
                                </li>
                                @empty
                                <li class="dash-empty">No donations recorded for this event yet.</li>
                                @endforelse
                            </ul>
                            <button type="button" class="dash-btn ec-card-foot-btn" data-pane="pane-table">View all donations <i class="bi bi-arrow-right"></i></button>
                            @endif
                        </article>
                    </section>

                    <section class="dash-grid">
                        <article class="dash-card">
                            <header class="dash-card__head"><h2><i class="bi bi-tags"></i> By donation type</h2></header>
                            @php $ecTypeRows = $options->map(fn ($o) => (object) ['label' => $o->label, 'total' => (float) ($summary['option_totals'][$o->id] ?? 0)])->sortByDesc('total')->values(); @endphp
                            @if($ecTypeRows->sum('total') > 0)
                            <ul class="dash-bars">
                                @foreach($ecTypeRows->take(7) as $i => $t)
                                <li>
                                    <span class="dash-bars__label" title="{{ $t->label }}">{{ $t->label }}</span>
                                    <span class="dash-bars__track"><span class="dash-bars__fill c{{ $i % 7 }}" style="width:{{ $summary['paid_total'] > 0 ? min(100, round(100 * $t->total / $summary['paid_total'])) : 0 }}%"></span></span>
                                    <span class="dash-bars__val">{{ $ecMoney($t->total, 0) }}<small>{{ $summary['paid_total'] > 0 ? round(100 * $t->total / $summary['paid_total']) : 0 }}%</small></span>
                                </li>
                                @endforeach
                            </ul>
                            @elseif($options->isEmpty())
                                <p class="dash-empty">No donation types are set up for this event.</p>
                            @else
                                <p class="dash-empty">Nothing received yet.</p>
                            @endif
                        </article>

                        <article class="dash-card">
                            <header class="dash-card__head"><h2><i class="bi bi-wallet2"></i> How people paid</h2></header>
                            @if(collect($summary['method_totals'])->sum() > 0)
                            <ul class="dash-bars">
                                @foreach(collect($summary['method_totals'])->sortDesc() as $method => $amt)
                                <li>
                                    <span class="dash-bars__label">{{ $method }}</span>
                                    <span class="dash-bars__track"><span class="dash-bars__fill {{ $ecMethodColour[$method] ?? 'c6' }}" style="width:{{ $summary['paid_total'] > 0 ? min(100, round(100 * $amt / $summary['paid_total'])) : 0 }}%"></span></span>
                                    <span class="dash-bars__val">{{ $ecMoney($amt, 0) }}<small>{{ $summary['paid_total'] > 0 ? round(100 * $amt / $summary['paid_total']) : 0 }}%</small></span>
                                </li>
                                @endforeach
                            </ul>
                            @else
                                <p class="dash-empty">No paid donations recorded yet.</p>
                            @endif
                        </article>

                        <article class="dash-card">
                            <header class="dash-card__head"><h2><i class="bi bi-trophy"></i> Top donors</h2></header>
                            @if($ecTopDonors->isNotEmpty())
                            <ul class="dash-bars">
                                @foreach($ecTopDonors as $i => $d)
                                <li>
                                    <span class="dash-bars__label" title="{{ $d->name }}">{{ $d->name }}</span>
                                    <span class="dash-bars__track"><span class="dash-bars__fill c{{ $i % 7 }}" style="width:{{ round(100 * $d->total / $ecTopDonorMax) }}%"></span></span>
                                    <span class="dash-bars__val">{{ $ecMoney($d->total, 0) }}@if($d->count > 1)<small>{{ $d->count }} gifts</small>@endif</span>
                                </li>
                                @endforeach
                            </ul>
                            @else
                                <p class="dash-empty">No gifts received yet.</p>
                            @endif
                        </article>

                        <article class="dash-card">
                            <header class="dash-card__head"><h2><i class="bi bi-lightbulb"></i> Insights</h2></header>
                            <div class="d-flex flex-column gap-2">
                                @if($ecTopMethod && $ecTopMethodShare >= 40)
                                <div class="dash-insight"><span class="dash-insight__icon tone-blue"><i class="bi bi-pie-chart"></i></span><span><strong>{{ $ecTopMethod }} leads at {{ $ecTopMethodShare }}%</strong><small>of the money received so far.</small></span></div>
                                @endif
                                @if($ecWeekDelta !== null)
                                <div class="dash-insight"><span class="dash-insight__icon tone-{{ $ecWeekDelta >= 0 ? 'green' : 'amber' }}"><i class="bi bi-graph-{{ $ecWeekDelta >= 0 ? 'up' : 'down' }}-arrow"></i></span><span><strong>{{ $ecWeekDelta >= 0 ? 'Up' : 'Down' }} {{ abs($ecWeekDelta) }}% on last week</strong><small>{{ $ecMoney($ecThisWeek, 0) }} this week, {{ $ecMoney($ecLastWeek, 0) }} last week.</small></span></div>
                                @endif
                                @if($summary['paid_count'] > 0)
                                <div class="dash-insight"><span class="dash-insight__icon tone-teal"><i class="bi bi-gift"></i></span><span><strong>Average gift {{ $ecMoney($ecAvgGift) }}</strong><small>Across {{ number_format($summary['paid_count']) }} paid {{ $summary['paid_count'] === 1 ? 'donation' : 'donations' }}.</small></span></div>
                                @endif
                                @if($summary['pending_count'] > 0)
                                <div class="dash-insight"><span class="dash-insight__icon tone-violet"><i class="bi bi-hourglass-split"></i></span><span><strong>{{ $ecMoney($summary['pending_total'], 0) }} still to come in</strong><small>From {{ $summary['pending_count'] }} {{ $summary['pending_count'] === 1 ? 'pledge or pending payment' : 'pledges and pending payments' }}.</small></span></div>
                                @endif
                                @if($summary['donation_count'] === 0)
                                <p class="dash-empty">Insights appear once donations come in.</p>
                                @endif
                            </div>
                        </article>
                    </section>
                </div>
                </div>

                <!-- ALL TRANSACTIONS (every donation, plus any EFT purchase/refund history that
                     isn't already represented by one — see EventConsoleController::show()'s
                     $eftOrphanRows docblock. Folds in what used to be a second, overlapping
                     table on the EFTPOS pane. -->
                <div class="console-pane" id="pane-table">
                    <div class="page-header">
                        <div class="page-header-icon"><i class="bi bi-card-list"></i></div>
                        <div>
                            <h2>All Transactions</h2>
                            <p>Every donation{{ $ticketSummary ? ', ticket sale' : '' }} and EFT terminal transaction recorded for {{ $event->event_name }}</p>
                        </div>
                        <div class="page-header-actions d-flex gap-2">
                            <button type="button" class="dash-btn ec-icon-only" title="Refresh" aria-label="Refresh" onclick="try { localStorage.setItem('consoleActivePane', 'pane-table'); } catch (e) {} location.reload();"><i class="bi bi-arrow-clockwise"></i></button>
                            <a href="{{ route('admin.donations.export', ['event_id' => $event->event_id]) }}" class="dash-btn"><i class="bi bi-file-earmark-excel"></i>Export to Excel</a>
                        </div>
                    </div>

                    @php
                        $topMethod = collect($summary['method_totals'])->sortDesc()->keys()->first();
                        $topMethodAmt = $topMethod ? $summary['method_totals'][$topMethod] : 0;
                        $topMethodShare = $summary['paid_total'] > 0 ? round($topMethodAmt / $summary['paid_total'] * 100) : 0;
                        $txSym = in_array($temple['currency'] ?? '', ['AUD', ''], true) ? '$' : ($temple['currency'] . ' ');
                    @endphp
                    <div class="dash">
                    <section class="dash-kpis" aria-label="Key figures">
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-green"><i class="bi bi-cash-coin"></i></span>
                            <span class="dash-kpi__label">Paid Total</span>
                            <span class="dash-kpi__value">{{ $txSym }}{{ number_format($summary['paid_total'], 2) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($summary['paid_count']) }} paid {{ $summary['paid_count'] === 1 ? 'donation' : 'donations' }}</span>
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-violet"><i class="bi bi-hourglass-split"></i></span>
                            <span class="dash-kpi__label">Pending Total</span>
                            <span class="dash-kpi__value {{ $summary['pending_total'] > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $txSym }}{{ number_format($summary['pending_total'], 2) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($summary['pending_count']) }} still owed</span>
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-rose"><i class="bi bi-people"></i></span>
                            <span class="dash-kpi__label">Total Donors</span>
                            <span class="dash-kpi__value">{{ number_format($summary['total_donors']) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($summary['donation_count']) }} {{ $summary['donation_count'] === 1 ? 'donation' : 'donations' }} recorded</span>
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-blue"><i class="bi bi-calendar-check"></i></span>
                            <span class="dash-kpi__label">Today's Collection</span>
                            <span class="dash-kpi__value {{ $summary['today_total'] > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $txSym }}{{ number_format($summary['today_total'], 2) }}</span>
                            <span class="dash-kpi__sub">{{ now()->format('l j M') }}</span>
                        </div>
                    </section>

                    @if($summary['donation_count'] > 0 && (($topMethod && $topMethodShare >= 40) || $summary['pending_count'] > 0))
                    <section class="dash-insights" aria-label="Highlights">
                        @if($topMethod && $topMethodShare >= 40)
                        <div class="dash-insight">
                            <span class="dash-insight__icon tone-blue"><i class="bi bi-pie-chart"></i></span>
                            <span><strong>{{ $topMethod }} leads at {{ $topMethodShare }}%</strong><small>of collected funds.</small></span>
                        </div>
                        @endif
                        @if($summary['pending_count'] > 0)
                        <div class="dash-insight">
                            <span class="dash-insight__icon tone-amber"><i class="bi bi-hourglass-split"></i></span>
                            <span><strong>{{ $summary['pending_count'] }} transaction{{ $summary['pending_count'] === 1 ? '' : 's' }} still awaiting confirmation</strong><small>{{ $txSym }}{{ number_format($summary['pending_total'], 2) }} outstanding.</small></span>
                        </div>
                        @endif
                    </section>
                    @endif
                    </div>
                    @php
                        // Pills are built from whatever statuses actually appear on screen —
                        // real donation rows AND the EFT "orphan" rows below (declined/
                        // cancelled terminal attempts that never became a donation). Without
                        // the orphan half, an event whose only Cancelled-looking rows are
                        // failed EFT attempts (no donation ever had Cancelled status) never
                        // gets a "Cancelled" pill at all — so those rows had no way to ever
                        // become visible, "All" included, since "All" only re-activates pills
                        // that exist. $oPillClass below mirrors the one computed per-row
                        // further down (paid/pending/cancelled) — kept in sync by hand since
                        // there's no shared place to compute it once for both.
                        $orphanStatusLabels = ($eftOrphanRows ?? collect())->map(function ($orow) {
                            $ot = $orow->txn;
                            $pillClass = $orow->provider === 'linkly'
                                ? match($ot->status) { 'approved' => 'paid', 'initiated', 'in_progress' => 'pending', default => 'cancelled' }
                                : match(true) { $ot->result_financial_status === 'APPROVED' => 'paid', in_array($ot->status, ['PENDING', 'AWAITING_POS']) => 'pending', default => 'cancelled' };
                            return ucfirst($pillClass);
                        });
                        $distinctStatuses = $rows->pluck('payment_status')->filter()
                            ->concat($orphanStatusLabels)
                            ->unique()->sort()->values();
                        $distinctPaymentMethods = $rows->pluck('payment_method')->filter()->unique()->sort()->values();
                        // Completed + Pending + Pledge are on by default — Cancelled/Failed
                        // are available to opt into but don't clutter the view by default.
                        $defaultActiveStatuses = ['paid', 'partially paid', 'pending', 'pledge'];
                        // For the table's own Settlement column/badge — same settlement list
                        // the filter dropdown's own options are built from.
                        $settlementById = $cashSettlements->keyBy('id');
                        $distinctPledgeStatuses = $rows->pluck('donation_status')->filter()->unique()->sort()->values();

                        // Partial Pledge Payments, Phase D — flatten every row's own already-
                        // loaded $row->payments (see EventDonationBreakdown::forEvent(), Phase B)
                        // into one list for the Payments view below, carrying the donor/pledge
                        // context each payment needs to display without a second query.
                        $allPayments = $rows->flatMap(function ($row) {
                            return $row->payments->map(function ($p) use ($row) {
                                $p->donor_name = $row->display_name;
                                $p->display_id = $row->display_id;
                                $p->donation_type = $row->donation_type;
                                $p->mobile = $row->mobile;
                                $p->email = $row->email;
                                $p->_row = $row;
                                return $p;
                            });
                        })->sortByDesc(fn ($p) => $p->received_at ?? $p->created_at)->values();
                        $paymentDistinctMethods = $allPayments->pluck('payment_method')->filter()->unique()->sort()->values();
                        $paymentDistinctStatuses = $allPayments->pluck('payment_status')->filter()->unique()->sort()->values();
                    @endphp
                    <nav class="adm-tabs ec-view-tabs donations-view-toggle" role="tablist" aria-label="Transaction views">
                        <button type="button" class="active" id="viewTogglePledges" role="tab"><i class="bi bi-journal-text"></i>Pledges <span class="adm-tabs__count">{{ number_format($rows->count() + ($canEditEvent ? ($eftOrphanRows ?? collect())->count() : 0)) }}</span></button>
                        <button type="button" id="viewTogglePayments" role="tab"><i class="bi bi-cash-stack"></i>Payments <span class="adm-tabs__count">{{ number_format($allPayments->count()) }}</span></button>
                        @if($ticketSummary)
                        <button type="button" id="viewToggleTickets" role="tab"><i class="bi bi-ticket-perforated"></i>Tickets <span class="adm-tabs__count">{{ number_format($ticketSummary['orders']->count()) }}</span></button>
                        @endif
                    </nav>
                    <div id="pledgesView">
                    <div class="card-panel donations-filter-card ec-filters">
                        <div class="ec-filters__head">
                            <span class="ec-filters__title"><i class="bi bi-funnel"></i> Filters</span>
                            <button type="button" class="donations-filter-clear-x" id="donationsFilterClear" title="Clear all filters"><i class="bi bi-x-circle"></i><span>Clear filters</span></button>
                        </div>
                        <div class="donations-pill-groups">
                            <div class="donations-pill-group">
                                <span class="donations-pill-group-label">Status</span>
                                <div class="donations-filter-pills" id="donationsStatusPills">
                                    <button type="button" class="donations-multi-pill donations-pill-all" data-all="1">All</button>
                                    @foreach($distinctStatuses as $status)
                                    @php
                                        $sv = strtolower($status);
                                        $dotClass = match($sv) { 'paid' => 'dot-success', 'pending', 'pledge', 'partially paid' => 'dot-warning', default => 'dot-danger' };
                                    @endphp
                                    <button type="button" class="donations-multi-pill{{ in_array($sv, $defaultActiveStatuses, true) ? ' active' : '' }}" data-value="{{ $sv }}"><span class="pill-dot {{ $dotClass }}"></span>{{ $status === 'Paid' ? 'Completed' : $status }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="donations-pill-group">
                                <span class="donations-pill-group-label">Payment Method</span>
                                <div class="donations-filter-pills" id="donationsPaymentPills">
                                    {{-- "All" alone starts active — an empty active set already means
                                         "no restriction" to applyFilters() below, so this needs no
                                         special-casing there; every individual pill starts unselected
                                         rather than all pre-lit, so clicking one reads as "narrow to
                                         just this" instead of "deselect everything else". --}}
                                    <button type="button" class="donations-multi-pill donations-pill-all active" data-all="1">All</button>
                                    @foreach($distinctPaymentMethods as $method)
                                    <button type="button" class="donations-multi-pill" data-value="{{ strtolower($method) }}">{{ $method }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="donations-pill-group">
                                <span class="donations-pill-group-label">Pledge Status</span>
                                <div class="donations-filter-pills" id="donationsPledgeStatusPills">
                                    <button type="button" class="donations-multi-pill donations-pill-all active" data-all="1">All</button>
                                    @foreach($distinctPledgeStatuses as $pstatus)
                                    @php $plsv = strtolower(str_replace(' ', '-', $pstatus)); @endphp
                                    <button type="button" class="donations-multi-pill" data-value="{{ $plsv }}"><span class="pill-dot {{ match($plsv) { 'completed' => 'dot-success', 'partially-paid' => 'dot-info', 'pending' => 'dot-warning', default => 'dot-danger' } }}"></span>{{ $pstatus }}</button>
                                    @endforeach
                                </div>
                            </div>
                            @if($cashSettlements->isNotEmpty())
                            <div class="donations-pill-group">
                                <span class="donations-pill-group-label">Settlement</span>
                                <select class="donations-date-input" id="donationsSettlementSelect">
                                    <option value="">All</option>
                                    <option value="current">Current (Unsettled)</option>
                                    @foreach($cashSettlements as $s)
                                    <option value="{{ $s->id }}">{{ $s->period_start->format('d M') }}–{{ $s->period_end->format('d M Y') }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @endif
                        </div>
                        <div class="donations-filter-row donations-filter-row-combined">
                            <span class="donations-pill-group-label">Date</span>
                            <div class="donations-filter-pills" id="donationsQuickFilters">
                                <button type="button" class="active" data-range="all">All Time</button>
                                <button type="button" data-range="today">Today</button>
                                <button type="button" data-range="week">This Week</button>
                                <button type="button" data-range="month">This Month</button>
                                <button type="button" data-range="last_month">Last Month</button>
                            </div>
                            <div class="ec-daterange">
                            <input type="date" class="donations-date-input" id="donationsDateFrom">
                            <span class="text-muted small">to</span>
                            <input type="date" class="donations-date-input" id="donationsDateTo">
                            </div>
                        </div>
                    </div>
                    <div class="card-panel ec-table-card" style="padding:0;">
                        <div class="ec-dt-top">
                            <div class="ec-dt-meta">
                                <label class="ec-dt-length">Show
                                    <select data-ec-page-size="donationsTable" aria-label="Rows per page"><option value="25">25</option><option value="50" selected>50</option><option value="100">100</option><option value="0">All</option></select>
                                </label>
                                <span class="ec-dt-info" id="donationsFilterCount"></span>
                                <span class="donations-filter-total" id="donationsFilterTotal"></span>
                            </div>
                            <div class="donations-search-wrap donations-search-wrap-compact">
                                <i class="bi bi-search"></i>
                                <input type="text" id="donationsSearchInput" placeholder="Search name, email or mobile…" aria-label="Search">
                            </div>
                            @if($canAddDonation)
                            <button type="button" class="dash-btn dash-btn--primary ec-dt-add" data-bs-toggle="modal" data-bs-target="#addTransactionModal"><i class="bi bi-plus-lg"></i>Add transaction</button>
                            @endif
                        </div>
                        <div class="table-scroll-wrap">
                        <table class="console-table" id="donationsTable">
                            <thead>
                                <tr>
                                    <th class="sortable" data-sort="donationId">Donation ID<i class="bi bi-arrow-down-up sort-icon"></i></th>
                                    <th class="sortable" data-sort="timestamp">Date &amp; Time<i class="bi bi-arrow-down-up sort-icon"></i></th>
                                    <th class="sortable" data-sort="name">Donor Name<i class="bi bi-arrow-down-up sort-icon"></i></th>
                                    <th class="col-amount sortable" data-sort="amount">Pledged<i class="bi bi-arrow-down-up sort-icon"></i></th>
                                    <th class="col-amount">Paid</th>
                                    <th class="col-amount">Outstanding</th>
                                    <th class="sortable" data-sort="payment">Payment Method<i class="bi bi-arrow-down-up sort-icon"></i></th>
                                    <th class="sortable" data-sort="status">Status<i class="bi bi-arrow-down-up sort-icon"></i></th>
                                    <th>Settlement</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rows as $row)
                                @php
                                    // An EFT Terminal donation IS a purchase transaction — looked up here
                                    // (never duplicated as a second row) purely to show which provider/
                                    // terminal took it and to offer Refund inline. See
                                    // EventConsoleController::show()'s $linklyPurchaseByDonation docblock.
                                    // Stashed onto the row itself (not just local variables) so the detail
                                    // modal loop further down can reuse them without recomputing.
                                    $row->_linklyTxn = $row->payment_method === 'EFT Terminal' ? ($linklyPurchaseByDonation[$row->donation_type . ':' . $row->id] ?? null) : null;
                                    $row->_sciTxn = $row->payment_method === 'EFT Terminal' ? ($sciPurchaseByDonation[$row->donation_type . ':' . $row->id] ?? null) : null;
                                    $row->_eftProvider = $row->_linklyTxn ? 'Linkly' : ($row->_sciTxn ? 'SCI' : null);
                                    $row->_eftTerminalLabel = $row->_linklyTxn->eftTerminal->label ?? ($row->_sciTxn->eftTerminal->label ?? null);
                                    $row->_canRefund = $canEditEvent && (
                                        ($row->_linklyTxn && $row->_linklyTxn->status === 'approved' && !$linklyTransactions->contains(fn ($t) => $t->original_transaction_id === $row->_linklyTxn->id && in_array($t->status, ['initiated', 'in_progress', 'approved'])))
                                        || ($row->_sciTxn && $row->_sciTxn->status === 'FINALISED' && $row->_sciTxn->result_financial_status === 'APPROVED' && !$sciTransactions->contains(fn ($t) => $t->original_transaction_id === $row->_sciTxn->id && ($t->status !== 'FINALISED' || $t->result_financial_status === 'APPROVED')))
                                    );
                                    $row->_settlementLabel = $row->settlement_id ? (($settlementById[$row->settlement_id] ?? null)?->period_start?->format('d M') . '–' . ($settlementById[$row->settlement_id] ?? null)?->period_end?->format('d M Y')) : null;
                                    $rowModalId = 'donationDetail' . $row->donation_type . $row->id;
                                @endphp
                                <tr data-donation-date="{{ date('Y-m-d', strtotime($row->donation_date)) }}"
                                    data-timestamp="{{ date('Y-m-d H:i:s', strtotime($row->created_at)) }}"
                                    data-search="{{ strtolower($row->display_name.' '.($row->email ?? '').' '.($row->mobile ?? '')) }}"
                                    data-type="{{ $row->donation_type }}"
                                    data-donation-id="{{ $row->display_id }}"
                                    data-name="{{ strtolower($row->display_name) }}"
                                    data-amount="{{ $row->amount }}"
                                    data-payment="{{ strtolower($row->payment_method ?? '') }}"
                                    data-status="{{ strtolower($row->payment_status) }}"
                                    data-settlement="{{ $row->settlement_id ?? 'current' }}"
                                    data-pledge-status="{{ strtolower(str_replace(' ', '-', $row->donation_status)) }}"
                                    class="donations-row-clickable" data-row-modal="{{ $rowModalId }}" tabindex="0">
                                    <td class="text-muted">{{ $row->display_id }}</td>
                                    {{-- donation_date is a business/accounting date an entry can be deliberately
                                         backdated to (the Add Transaction modal's own date picker) — shown as the
                                         main line since it's what the donation is dated as. created_at is the real,
                                         uneditable moment the record was actually saved — shown underneath so both
                                         stay visible rather than one silently standing in for the other. --}}
                                    <td>{{ date('d M Y', strtotime($row->donation_date)) }}<div class="text-muted small">Recorded {{ date('d M Y, g:i A', strtotime($row->created_at)) }}</div></td>
                                    {{-- Donor with their contact details underneath, and the payment
                                         method with its transaction reference underneath: two cells
                                         instead of four, so the whole row fits without scrolling. --}}
                                    <td class="col-name col-contact">
                                        <span class="ec-cell-main">{{ $row->display_name }}</span>
                                        @if($row->mobile)<span class="ec-cell-sub">{{ $row->mobile }}</span>@endif
                                        @if($row->email)<span class="ec-cell-sub contact-email" title="{{ $row->email }}">{{ $row->email }}</span>@endif
                                    </td>
                                    <td class="col-amount total">{{ number_format($row->amount, 2) }}</td>
                                    <td class="col-amount text-success">{{ number_format($row->total_paid, 2) }}</td>
                                    <td class="col-amount{{ $row->outstanding_balance > 0 ? ' text-warning' : '' }}">{{ number_format($row->outstanding_balance, 2) }}</td>
                                    <td class="col-txn-wrap">
                                        <span class="ec-cell-main">{{ $row->payment_method ?? '—' }}</span>
                                        @if($row->transaction_id)<span class="ec-cell-sub col-txn" title="Transaction ID: {{ $row->transaction_id }}">{{ $row->transaction_id }}</span>@endif
                                    </td>
                                    <td><span class="status-pill status-{{ strtolower($row->payment_status) }}">{{ $row->payment_status === 'Paid' ? 'Completed' : $row->payment_status }}</span></td>
                                    <td><span class="settlement-badge{{ $row->settlement_id ? '' : ' current' }}" title="{{ $row->_settlementLabel ? 'Settled in ' . $row->_settlementLabel : 'Current (Unsettled)' }}">{{ $row->_settlementLabel ?? 'Unsettled' }}</span></td>
                                    <td class="text-end" onclick="event.stopPropagation();">
                                        <div class="ec-row-actions">
                                        @if($row->_canRefund && $row->payments->where('payment_method', 'EFT Terminal')->count() <= 1)
                                        @if($row->_linklyTxn)
                                        <button type="button" class="ec-refund-btn" title="Refund this card payment" onclick="openEftRefundModal({{ $row->_linklyTxn->id }}, {{ $row->amount }})"><i class="bi bi-arrow-counterclockwise"></i>Refund</button>
                                        @elseif($row->_sciTxn)
                                        <button type="button" class="ec-refund-btn" title="Refund this card payment" onclick="openSciRefundModal('{{ $row->_sciTxn->sci_transaction_id }}', {{ $row->amount }}, {{ $row->_sciTxn->eft_terminal_id }})"><i class="bi bi-arrow-counterclockwise"></i>Refund</button>
                                        @endif
                                        @endif
                                        <button type="button" class="btn-view-donation" data-bs-toggle="modal" data-bs-target="#{{ $rowModalId }}"><i class="bi bi-eye"></i><span class="visually-hidden">View</span></button>
                                        </div>
                                    </td>
                                </tr>
                                @empty
                                @if(($eftOrphanRows ?? collect())->isEmpty())
                                <tr><td colspan="10" class="text-center text-muted py-5">No transactions recorded for this event yet.</td></tr>
                                @endif
                                @endforelse
                                @if($canEditEvent)
                                @foreach($eftOrphanRows as $orow)
                                @php
                                    $ot = $orow->txn;
                                    $oIsRefund = $ot->txn_type === 'refund';
                                    $oProvider = $orow->provider === 'linkly' ? 'Linkly' : 'SCI';
                                    $oRef = $orow->provider === 'linkly' ? $ot->pos_txn_ref : ($ot->sci_transaction_id ?: $ot->client_ref);
                                    $oTerminalLabel = $ot->eftTerminal->label ?? null;
                                    $oStatusWord = $orow->provider === 'linkly' ? $ot->status : (($ot->result_financial_status ?: $ot->status) ?? '');
                                    $oPillClass = $orow->provider === 'linkly'
                                        ? match($ot->status) { 'approved' => 'paid', 'initiated', 'in_progress' => 'pending', default => 'cancelled' }
                                        : match(true) { $ot->result_financial_status === 'APPROVED' => 'paid', in_array($ot->status, ['PENDING', 'AWAITING_POS']) => 'pending', default => 'cancelled' };
                                    $oDonorName = $ot->meta['donor_name'] ?? null;
                                    $oEmail = $ot->meta['email'] ?? null;
                                    $oMobile = $ot->meta['mobile'] ?? null;
                                    $orphanModalId = 'eftDetail' . $orow->provider . $ot->id;
                                    // A refund points back at the purchase it reversed (original_transaction_id);
                                    // that purchase carries the donation it paid for. Stashed on $orow so the
                                    // detail modal below shows the same thing without recomputing.
                                    $orow->_orig = $oIsRefund ? $ot->originalTransaction : null;
                                    $orow->_origRow = ($orow->_orig && $orow->_orig->donation_id)
                                        ? $rows->first(fn ($r) => $r->donation_type === $orow->_orig->donation_type && (int) $r->id === (int) $orow->_orig->donation_id)
                                        : null;
                                    if ($orow->_origRow && !$oDonorName) { $oDonorName = $orow->_origRow->display_name; $oEmail = $oEmail ?: $orow->_origRow->email; $oMobile = $oMobile ?: $orow->_origRow->mobile; }
                                @endphp
                                <tr data-donation-date="{{ $ot->created_at->format('Y-m-d') }}"
                                    data-timestamp="{{ $ot->created_at->format('Y-m-d H:i:s') }}"
                                    data-search="{{ strtolower(($oDonorName ?? '') . ' ' . ($oEmail ?? '') . ' ' . ($oMobile ?? '') . ' ' . ($orow->_origRow->display_id ?? '') . ' ' . ($oRef ?? '')) }}"
                                    data-type="eft"
                                    data-donation-id=""
                                    data-name="{{ strtolower($oDonorName ?? '') }}"
                                    {{-- data-amount stays 0 (unlike the visible Total cell below) — a refund's
                                         amount is already counted once by its original purchase's own donation
                                         row, and a failed/abandoned attempt was never real money, so neither
                                         should add into the "Filtered Total" the search/filter JS sums up. --}}
                                    data-amount="0"
                                    data-payment="eft terminal"
                                    {{-- Normalized to the same paid/pending/cancelled vocabulary the
                                         Status pills use (see $oPillClass just above) — the raw provider
                                         status word (e.g. "declined", "AWAITING_POS") never matched any
                                         pill's own value, so those rows silently never showed under any
                                         status filter, "All" included. --}}
                                    data-status="{{ $oPillClass }}"
                                    data-settlement="current"
                                    data-donation-id=""
                                    data-pledge-status=""
                                    class="donations-row-clickable" data-row-modal="{{ $orphanModalId }}" tabindex="0">
                                    <td class="text-muted">—</td>
                                    <td>{{ $ot->created_at->format('d M Y') }}<div class="text-muted small">{{ $ot->created_at->format('g:i A') }}</div></td>
                                    <td class="col-name col-contact">
                                        <span class="ec-cell-main">{{ $oDonorName ?: '—' }} <span class="text-muted small text-capitalize">({{ $oIsRefund ? 'Refund' : 'Attempt' }})</span></span>
                                        @if($oIsRefund)<span class="ec-cell-sub ec-refund-of">{{ $orow->_origRow ? 'Refund of ' . $orow->_origRow->display_id : ($orow->_orig ? 'Refund of a card payment on ' . $orow->_orig->created_at->format('d M Y') : 'Original payment not linked') }}</span>@endif
                                        @if($oMobile)<span class="ec-cell-sub">{{ $oMobile }}</span>@endif
                                        @if($oEmail)<span class="ec-cell-sub contact-email" title="{{ $oEmail }}">{{ $oEmail }}</span>@endif
                                    </td>
                                    <td class="col-amount total">{{ $ot->amount !== null ? number_format($ot->amount, 2) : '—' }}</td>
                                    <td class="col-amount text-muted">—</td>
                                    <td class="col-amount text-muted">—</td>
                                    <td class="col-txn-wrap">
                                        <span class="ec-cell-main">EFT Terminal</span>
                                        <span class="ec-cell-sub">{{ $oProvider }}@if($oTerminalLabel) · {{ $oTerminalLabel }}@endif</span>
                                        @if($oRef)<span class="ec-cell-sub col-txn" title="Transaction ID: {{ $oRef }}">{{ $oRef }}</span>@endif
                                    </td>
                                    <td><span class="status-pill status-{{ $oPillClass }}">{{ $oIsRefund ? 'Refunded' : ucfirst(strtolower($oStatusWord)) }}</span></td>
                                    <td><span class="settlement-badge current" title="Current (Unsettled)">Unsettled</span></td>
                                    <td class="text-end" onclick="event.stopPropagation();">
                                        <button type="button" class="btn-view-donation" data-bs-toggle="modal" data-bs-target="#{{ $orphanModalId }}"><i class="bi bi-eye"></i><span class="visually-hidden">View</span></button>
                                    </td>
                                </tr>
                                @endforeach
                                @endif
                                <tr id="donationsNoMatchRow" style="display:none;"><td colspan="10" class="text-center text-muted py-5">No transactions match your search/filter.</td></tr>
                            </tbody>
                        </table>
                        </div>
                        <div class="ec-dt-bottom" data-ec-pager="donationsTable" hidden></div>
                    </div>
                    </div><!-- /pledgesView -->

                    {{-- Payments view — Partial Pledge Payments, Phase D: one row per actual
                         payment (see $allPayments above), not per donation — the Pledges view's
                         own Amount/Paid/Outstanding columns can never show a single pledge's
                         real per-method breakdown once it's been paid off in more than one
                         installment, so this is the only place that breakdown is visible. --}}
                    <div id="paymentsView" style="display:none;">
                    <div class="card-panel donations-filter-card ec-filters">
                        <div class="ec-filters__head">
                            <span class="ec-filters__title"><i class="bi bi-funnel"></i> Filters</span>
                            <button type="button" class="donations-filter-clear-x" id="paymentsFilterClear" title="Clear all filters"><i class="bi bi-x-circle"></i><span>Clear filters</span></button>
                        </div>
                        <div class="donations-pill-groups">
                            <div class="donations-pill-group">
                                <span class="donations-pill-group-label">Status</span>
                                <div class="donations-filter-pills" id="paymentsStatusPills">
                                    <button type="button" class="donations-multi-pill donations-pill-all active" data-all="1">All</button>
                                    @foreach($paymentDistinctStatuses as $status)
                                    @php $psv = strtolower($status); @endphp
                                    <button type="button" class="donations-multi-pill" data-value="{{ $psv }}"><span class="pill-dot {{ match($psv) { 'completed' => 'dot-success', 'pending' => 'dot-warning', default => 'dot-danger' } }}"></span>{{ $status }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="donations-pill-group">
                                <span class="donations-pill-group-label">Payment Method</span>
                                <div class="donations-filter-pills" id="paymentsMethodPills">
                                    <button type="button" class="donations-multi-pill donations-pill-all active" data-all="1">All</button>
                                    @foreach($paymentDistinctMethods as $method)
                                    <button type="button" class="donations-multi-pill" data-value="{{ strtolower($method) }}">{{ $method }}</button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div class="donations-filter-row donations-filter-row-combined">
                            <span class="donations-pill-group-label">Date</span>
                            <div class="donations-filter-pills" id="paymentsQuickFilters">
                                <button type="button" class="active" data-range="all">All Time</button>
                                <button type="button" data-range="today">Today</button>
                                <button type="button" data-range="week">This Week</button>
                                <button type="button" data-range="month">This Month</button>
                                <button type="button" data-range="last_month">Last Month</button>
                            </div>
                            <div class="ec-daterange">
                            <input type="date" class="donations-date-input" id="paymentsDateFrom">
                            <span class="text-muted small">to</span>
                            <input type="date" class="donations-date-input" id="paymentsDateTo">
                            </div>
                        </div>
                    </div>
                    <div class="card-panel ec-table-card" style="padding:0;">
                        <div class="ec-dt-top">
                            <div class="ec-dt-meta">
                                <label class="ec-dt-length">Show
                                    <select data-ec-page-size="paymentsTable" aria-label="Rows per page"><option value="25">25</option><option value="50" selected>50</option><option value="100">100</option><option value="0">All</option></select>
                                </label>
                                <span class="ec-dt-info" id="paymentsFilterCount"></span>
                                <span class="donations-filter-total" id="paymentsFilterTotal"></span>
                            </div>
                            <div class="donations-search-wrap donations-search-wrap-compact">
                                <i class="bi bi-search"></i>
                                <input type="text" id="paymentsSearchInput" placeholder="Search name or reference…" aria-label="Search">
                            </div>
                            @if($canAddDonation)
                            <button type="button" class="dash-btn dash-btn--primary ec-dt-add" data-bs-toggle="modal" data-bs-target="#addTransactionModal"><i class="bi bi-plus-lg"></i>Add transaction</button>
                            @endif
                        </div>
                        <div class="table-scroll-wrap">
                        <table class="console-table" id="paymentsTable">
                            <thead>
                                <tr>
                                    <th>Date &amp; Time</th>
                                    <th>Pledge</th>
                                    <th>Reference</th>
                                    <th class="col-amount">Amount</th>
                                    <th>Method</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($allPayments as $p)
                                @php
                                    // Refund lives on the exact card-terminal payment it refunds: the payment's
                                    // own terminal transaction must be this donation's approved purchase that
                                    // _canRefund already vetted (not refunded yet). Older card donations whose
                                    // single payment row predates the terminal link fall back to the donation's.
                                    $pr = $p->_row ?? null;
                                    $pEftPayments = $pr ? $pr->payments->where('payment_method', 'EFT Terminal')->count() : 0;
                                    $pRefund = null;
                                    if ($pr && $pr->_canRefund && $p->payment_method === 'EFT Terminal' && $p->payment_status === 'Completed') {
                                        if ($pr->_linklyTxn && ((int) $p->linkly_transaction_id === (int) $pr->_linklyTxn->id || (!$p->linkly_transaction_id && $pEftPayments === 1))) {
                                            $pRefund = "openEftRefundModal({$pr->_linklyTxn->id}, " . (float) $p->amount . ")";
                                        } elseif ($pr->_sciTxn && ((int) $p->sci_transaction_id === (int) $pr->_sciTxn->id || (!$p->sci_transaction_id && $pEftPayments === 1))) {
                                            $pRefund = "openSciRefundModal('" . e($pr->_sciTxn->sci_transaction_id) . "', " . (float) $p->amount . ", " . (int) $pr->_sciTxn->eft_terminal_id . ")";
                                        }
                                    }
                                @endphp
                                <tr data-payment-date="{{ $p->received_at ? date('Y-m-d', strtotime($p->received_at)) : date('Y-m-d', strtotime($p->created_at)) }}"
                                    data-search="{{ strtolower(($p->donor_name ?? '') . ' ' . ($p->transaction_id ?? '')) }}"
                                    data-method="{{ strtolower($p->payment_method ?? '') }}"
                                    data-pstatus="{{ strtolower($p->payment_status) }}"
                                    data-amount="{{ $p->amount }}">
                                    <td>{{ $p->received_at ? date('d M Y, g:i A', strtotime($p->received_at)) : date('d M Y, g:i A', strtotime($p->created_at)) }}</td>
                                    <td class="text-muted">{{ $p->display_id }} <span class="col-name">{{ $p->donor_name }}</span></td>
                                    <td class="col-txn" title="{{ $p->transaction_id }}">{{ $p->transaction_id ?: '—' }}</td>
                                    <td class="col-amount total">{{ number_format($p->amount, 2) }}</td>
                                    <td>{{ $p->payment_method ?? '—' }}</td>
                                    <td><span class="status-pill status-{{ strtolower($p->payment_status) }}">{{ $p->payment_status }}</span></td>
                                    <td class="text-end">
                                        @if($pRefund)
                                        <button type="button" class="ec-refund-btn" title="Refund this card payment" onclick="{{ $pRefund }}"><i class="bi bi-arrow-counterclockwise"></i>Refund</button>
                                        @endif
                                        @if($canEditDonation && $p->payment_status === 'Pending')
                                        <form action="{{ route('admin.donations.cancelPendingPayment', $p->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Cancel this pending payment? Use this when the money will not arrive this way, for example the donor paid by another method.')">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" style="padding:3px 10px; font-size:0.72rem;" title="This payment will not arrive: cancel it">Cancel</button>
                                        </form>
                                        <form action="{{ route('admin.donations.confirmPayment', $p->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Confirm this payment was received?')">
                                            @csrf
                                            <button type="submit" class="btn-action-approve" style="padding:4px 10px; font-size:0.72rem;" title="Confirm this payment was received">
                                                <i class="bi bi-check-circle-fill"></i> Confirm
                                            </button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="7" class="text-center text-muted py-5">No payments recorded for this event yet.</td></tr>
                                @endforelse
                                <tr id="paymentsNoMatchRow" style="display:none;"><td colspan="7" class="text-center text-muted py-5">No payments match your search/filter.</td></tr>
                            </tbody>
                        </table>
                        </div>
                        <div class="ec-dt-bottom" data-ec-pager="paymentsTable" hidden></div>
                    </div>
                    </div><!-- /paymentsView -->

                    @if($ticketSummary)
                    {{-- Tickets view: every paid/refunded ticket booking (event_ticket_orders). The
                         amount is the ticket money only; a donation added to a booking is already
                         its own row in Pledges/Payments. --}}
                    <div id="ticketsView" style="display:none;">
                    <div class="dash">
                    <section class="dash-kpis" aria-label="Ticket figures">
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-amber"><i class="bi bi-ticket-perforated"></i></span>
                            <span class="dash-kpi__label">Ticket sales</span>
                            <span class="dash-kpi__value">{{ $txSym }}{{ number_format($ticketSummary['income'], 2) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($ticketSummary['booking_count']) }} paid {{ $ticketSummary['booking_count'] === 1 ? 'booking' : 'bookings' }}@if($ticketSummary['refunded'] > 0) · refunded {{ $txSym }}{{ number_format($ticketSummary['refunded'], 2) }}@endif</span>
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-teal"><i class="bi bi-people-fill"></i></span>
                            <span class="dash-kpi__label">Tickets sold</span>
                            <span class="dash-kpi__value">{{ number_format($ticketSummary['seats_sold']) }}</span>
                            <span class="dash-kpi__sub">{{ number_format($ticketSummary['seats_in_books']) }} more in paper books</span>
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-blue"><i class="bi bi-wallet2"></i></span>
                            <span class="dash-kpi__label">How buyers paid</span>
                            @php $tkTop = array_key_first($ticketSummary['by_method']); @endphp
                            <span class="dash-kpi__value {{ $tkTop ? '' : 'dash-kpi__value--empty' }}" style="font-size:1.15rem;">{{ $tkTop ?: '—' }}</span>
                            <span class="dash-kpi__sub">@foreach($ticketSummary['by_method'] as $m => $amt){{ $m }} {{ $txSym }}{{ number_format($amt, 0) }}@if(!$loop->last) · @endif @endforeach</span>
                        </div>
                        <div class="dash-kpi">
                            <span class="dash-kpi__icon tone-green"><i class="bi bi-safe"></i></span>
                            <span class="dash-kpi__label">Event total</span>
                            <span class="dash-kpi__value">{{ $txSym }}{{ number_format($summary['paid_total'] + $ticketSummary['income'], 2) }}</span>
                            <span class="dash-kpi__sub">Donations + tickets</span>
                        </div>
                    </section>
                    </div>
                    <div class="card-panel ec-table-card" style="padding:0;">
                        <div class="ec-dt-top">
                            <div class="ec-dt-meta"><span class="ec-dt-info" id="ticketsFilterCount">{{ number_format($ticketSummary['orders']->count()) }} {{ $ticketSummary['orders']->count() === 1 ? 'booking' : 'bookings' }}</span></div>
                            <div class="donations-search-wrap donations-search-wrap-compact">
                                <i class="bi bi-search"></i>
                                <input type="text" id="ticketsSearchInput" placeholder="Search name, email or reference…" aria-label="Search tickets">
                            </div>
                            @if($canOpenTickets)
                            <a href="{{ route('admin.events.tickets.counter', $event->slug ?? $event->event_id) }}" class="dash-btn dash-btn--primary ec-dt-add"><i class="bi bi-ticket-perforated"></i>Open ticket POS</a>
                            @endif
                        </div>
                        <div class="table-scroll-wrap">
                        <table class="console-table" id="ticketsTable">
                            <thead>
                                <tr>
                                    <th>Date &amp; Time</th>
                                    <th>Booking</th>
                                    <th>Buyer</th>
                                    <th>Sold</th>
                                    <th class="text-end">Tickets</th>
                                    <th class="col-amount">Amount</th>
                                    <th>Method</th>
                                    <th>Status</th>
                                    @if($canOpenTickets)<th class="text-end"></th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ticketSummary['orders'] as $o)
                                <tr data-search="{{ strtolower($o->reference . ' ' . $o->customer_name . ' ' . $o->email . ' ' . $o->mobile) }}">
                                    <td>{{ $o->when_at?->format('d M Y, g:i A') }}</td>
                                    <td class="col-txn">{{ $o->reference }}@if($o->stripe_mode === 'test') <span class="badge bg-warning text-dark">Test</span>@endif</td>
                                    <td><span class="col-name">{{ $o->customer_name ?: '—' }}</span>@if($o->email)<div class="text-muted small">{{ $o->email }}</div>@endif</td>
                                    <td>{{ $o->channelLabel() }}</td>
                                    <td class="text-end">{{ $o->tickets_count }}</td>
                                    <td class="col-amount total">{{ number_format($o->ticket_money, 2) }}@if($o->donation_amount > 0)<div class="text-muted small">+ donation {{ number_format($o->donation_amount, 2) }}</div>@endif</td>
                                    <td>{{ \App\Services\EventTicketPortalSummary::methodLabel($o) }}</td>
                                    <td><span class="status-pill status-{{ $o->status === 'Paid' ? 'paid' : 'cancelled' }}">{{ $o->status === 'Paid' ? ((float) $o->refunded_amount > 0 ? 'Part refunded' : 'Paid') : 'Refunded' }}</span></td>
                                    @if($canOpenTickets)<td class="text-end"><a class="btn btn-sm btn-outline-secondary" style="padding:3px 10px; font-size:0.72rem;" href="{{ route('admin.events.tickets.order', [$event->slug ?? $event->event_id, $o->id]) }}">Open</a></td>@endif
                                </tr>
                                @empty
                                <tr><td colspan="{{ $canOpenTickets ? 9 : 8 }}" class="text-center text-muted py-5">No ticket sales yet.</td></tr>
                                @endforelse
                                <tr id="ticketsNoMatchRow" style="display:none;"><td colspan="{{ $canOpenTickets ? 9 : 8 }}" class="text-center text-muted py-5">No bookings match your search.</td></tr>
                            </tbody>
                        </table>
                        </div>
                    </div>
                    </div><!-- /ticketsView -->
                    @endif
                </div>

                {{-- Per-row detail modals — everything the simplified table above doesn't
                     show inline (contact info, the per-option breakdown, transaction/Linkly
                     references, EFT provider, settlement period) plus every action that used
                     to sit in the table's own Actions column (Edit/Delete/Approve/Resend/
                     Refund/Receipt), now all in one place per donation instead of spread
                     across a dozen columns. Rendered as siblings of #pane-table (same
                     reasoning as the existing Edit Donation modals — a modal can't nest
                     inside a <tr>/<td>), re-using the _linklyTxn/_sciTxn/_canRefund/
                     _settlementLabel the table's own row loop already computed per row. --}}
                @foreach($rows as $row)
                @php $rowModalId = 'donationDetail' . $row->donation_type . $row->id; @endphp
                @php
                    $tdCur = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : (($temple['currency'] ?? '') . ' ');
                    $tdMoney = fn ($v) => $tdCur . number_format((float) $v, 2);
                    $tdMethod = fn ($m) => $m === 'Bank' ? 'Bank Transfer' : $m;
                    $tdParts = preg_split('/\s+/', trim((string) $row->display_name));
                    $tdInitials = mb_strtoupper(mb_substr($tdParts[0] ?? '?', 0, 1) . (count($tdParts) > 1 ? mb_substr(end($tdParts), 0, 1) : ''));
                    $tdStatusLabel = match ($row->payment_status) { 'Paid' => 'Completed', 'Pending' => 'Awaiting payment', default => $row->payment_status };
                    // Same received / still-owed rule as the dashboard and reports (DonationTotals).
                    $tdReceived = \App\Services\DonationTotals::received($row);
                    $tdOwed = \App\Services\DonationTotals::outstanding($row);
                    $tdPaidPct = $row->amount > 0 ? min(100, round($tdReceived / $row->amount * 100)) : 0;
                    $tdNote = $row->donation_type === 'devotee' ? ($row->remarks ?? null) : ($row->purpose_details ?? null);
                @endphp
                <div class="modal fade td-modal" id="{{ $rowModalId }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header td-head">
                                <span class="td-avatar" aria-hidden="true">{{ $tdInitials }}</span>
                                <div class="td-who">
                                    <h5 class="modal-title">{{ $row->display_name }}</h5>
                                    <p>{{ $row->donation_type === 'devotee' ? 'Devotee' : 'Guest' }} · {{ $row->display_id }} · {{ date('d M Y, g:i A', strtotime($row->created_at)) }}</p>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body td-body">
                                <section class="td-hero">
                                    <div class="td-hero-top">
                                        <span class="td-amount">{{ $tdMoney($row->amount) }}</span>
                                        <span class="status-pill status-{{ strtolower(str_replace(' ', '-', $row->payment_status)) }}">{{ $tdStatusLabel }}</span>
                                    </div>
                                    @if($row->payment_status !== 'Cancelled')
                                    <div class="td-progress" aria-hidden="true"><span style="width: {{ $tdPaidPct }}%"></span></div>
                                    <div class="td-progress-meta">
                                        <span>Paid <b class="text-success">{{ $tdMoney($tdReceived) }}</b></span>
                                        @if($tdOwed > 0.004)
                                        <span>Still owed <b class="td-owed">{{ $tdMoney($tdOwed) }}</b></span>
                                        @else
                                        <span class="text-success fw-semibold"><i class="bi bi-check-circle-fill"></i> Paid in full</span>
                                        @endif
                                    </div>
                                    @endif
                                </section>

                                {{-- Donor: name / email / mobile can always be corrected on a guest donation
                                     (they don't touch the money), even once it is paid. --}}
                                <section class="td-section td-donor" id="tdDonor{{ $row->donation_type }}{{ $row->id }}">
                                    <div class="td-section-head">
                                        <h6>Donor</h6>
                                        @if($canEditDonation && $row->donation_type === 'guest')
                                        <button type="button" class="td-link-btn td-donor-edit-btn" onclick="this.closest('.td-donor').classList.add('editing')"><i class="bi bi-pencil"></i>Edit</button>
                                        @endif
                                    </div>
                                    <dl class="td-list td-donor-view">
                                        <dt>Name</dt><dd>{{ $row->display_name }}</dd>
                                        <dt>Email</dt><dd class="td-break">{{ $row->email ?: '—' }}</dd>
                                        <dt>Mobile</dt><dd>{{ $row->mobile ?: '—' }}</dd>
                                    </dl>
                                    @if($row->donation_type === 'devotee')
                                    <p class="td-empty mt-2 mb-0">A devotee's details come from their account; edit them on the devotee's profile.</p>
                                    @endif
                                    @if($canEditDonation && $row->donation_type === 'guest')
                                    <form class="td-donor-form" method="POST" action="{{ route('admin.donations.updateGuestDonor', $row->id) }}">
                                        @csrf
                                        <div class="qe-field"><label for="tdName{{ $row->id }}">Full name <span class="required">*</span></label><input type="text" id="tdName{{ $row->id }}" name="donor_name" value="{{ $row->display_name }}" required maxlength="255"></div>
                                        <div class="qe-field"><label for="tdEmail{{ $row->id }}">Email</label><input type="email" id="tdEmail{{ $row->id }}" name="email" value="{{ $row->email }}" maxlength="255"></div>
                                        <div class="qe-field"><label for="tdMobile{{ $row->id }}">Mobile</label><input type="text" id="tdMobile{{ $row->id }}" name="mobile" value="{{ $row->mobile }}" maxlength="20"></div>
                                        <div class="td-donor-actions">
                                            <button type="button" class="td-btn" onclick="this.closest('.td-donor').classList.remove('editing')">Cancel</button>
                                            <button type="submit" class="td-btn td-btn-primary"><i class="bi bi-check2"></i>Save donor</button>
                                        </div>
                                    </form>
                                    @endif
                                </section>

                                <section class="td-section">
                                    <h6>Details</h6>
                                    <dl class="td-list">
                                        <dt>Payment method</dt>
                                        <dd>{{ $row->payment_method ? $tdMethod($row->payment_method) : 'Pledge — pay later' }}@if($row->_eftProvider)<small>{{ $row->_eftProvider }}@if($row->_eftTerminalLabel) · {{ $row->_eftTerminalLabel }}@endif</small>@endif</dd>
                                        @if($row->purpose && $row->purpose !== 'Event Donation')
                                        <dt>Purpose</dt><dd>{{ $row->purpose }}</dd>
                                        @endif
                                        <dt>Transaction ID</dt>
                                        <dd class="td-break">{{ $row->transaction_id ?: '—' }}@if(!empty($row->linkly_txn_ref))<small>Linkly: {{ $row->linkly_txn_ref }}</small>@endif</dd>
                                        @if($row->payment_status === 'Paid')
                                        {{-- Deterministic from the donation's own type+id (see
                                             DonationReceiptService::receiptNumber()) — the exact number
                                             the receipt email itself was sent with. --}}
                                        <dt>Receipt ID</dt><dd>{{ \App\Services\DonationReceiptService::receiptNumber($row->donation_type === 'devotee' ? 'D' : 'G', $row->id) }}</dd>
                                        @endif
                                        <dt>Settlement</dt><dd>{{ $row->_settlementLabel ?? 'Current (unsettled)' }}</dd>
                                        @if($tdNote)<dt>Note</dt><dd>{{ $tdNote }}</dd>@endif
                                    </dl>
                                </section>

                                {{-- Every payment against this donation (Partial Pledge Payments). A donation
                                     paid in one go still has exactly one payment row. --}}
                                <section class="td-section">
                                    <div class="td-section-head">
                                        <h6>Payments</h6>
                                        @if($canEditDonation && $row->outstanding_balance > 0 && $row->donation_status !== 'Cancelled')
                                        <button type="button" class="td-link-btn" data-bs-toggle="modal" data-bs-target="#addPaymentModal{{ $row->donation_type }}{{ $row->id }}"><i class="bi bi-plus-lg"></i>Add payment</button>
                                        @endif
                                    </div>
                                    @if($row->payments->isEmpty())
                                    <p class="td-empty">No payments yet.</p>
                                    @else
                                    <ul class="td-pays">
                                        @foreach($row->payments as $p)
                                        <li class="td-pay">
                                            <div class="td-pay-main">
                                                <strong>{{ $tdMoney($p->amount) }}</strong>
                                                <span>{{ $p->payment_method ? $tdMethod($p->payment_method) : '—' }}</span>
                                            </div>
                                            <span class="status-pill status-{{ strtolower($p->payment_status) }}">{{ $p->payment_status === 'Pending' ? 'Awaiting' : $p->payment_status }}</span>
                                            <div class="td-pay-sub">{{ $p->received_at ? date('d M Y, g:i A', strtotime($p->received_at)) : '—' }}@if($p->transaction_id) · <span class="td-break">{{ $p->transaction_id }}</span>@endif</div>
                                            {{-- Per-payment confirm — needed whenever more than one payment can be
                                                 Pending at once (the footer's "Confirm & Send Receipt" handles one). --}}
                                            @if($canEditDonation && $p->payment_status === 'Pending')
                                            <div class="td-pay-actions">
                                                <form action="{{ route('admin.donations.cancelPendingPayment', $p->id) }}" method="POST" onsubmit="return confirm('Cancel this pending payment? Use this when the money will not arrive this way, for example the donor paid by another method.')">
                                                    @csrf
                                                    <button type="submit" class="td-btn" title="This payment will not arrive: cancel it">Cancel</button>
                                                </form>
                                                <form action="{{ route('admin.donations.confirmPayment', $p->id) }}" method="POST" onsubmit="return confirm('Confirm this payment was received?')">
                                                    @csrf
                                                    <button type="submit" class="td-btn td-btn-ok" title="Confirm this payment was received"><i class="bi bi-check2"></i>Confirm received</button>
                                                </form>
                                            </div>
                                            @endif
                                        </li>
                                        @endforeach
                                    </ul>
                                    @endif
                                </section>

                                @if($options->isNotEmpty())
                                <section class="td-section">
                                    <h6>Breakdown</h6>
                                    <dl class="td-list">
                                        @foreach($options as $opt)
                                            @if(($row->option_amounts[$opt->id] ?? 0) > 0)
                                            <dt>{{ $opt->label }}</dt><dd>{{ $tdMoney($row->option_amounts[$opt->id]) }}</dd>
                                            @endif
                                        @endforeach
                                        @if($row->other_amount > 0)
                                        <dt>Other</dt><dd>{{ $tdMoney($row->other_amount) }}</dd>
                                        @endif
                                    </dl>
                                </section>
                                @endif
                            </div>
                            <div class="modal-footer flex-wrap justify-content-start">
                                @include('admin.partials.donation-actions', ['row' => $row])
                                @if($row->_sciTxn && ($row->_sciTxn->merchant_receipt || $row->_sciTxn->customer_receipt))
                                <button type="button" class="btn btn-sm btn-outline-secondary" title="View Receipt" onclick="viewSciReceipt({{ $row->_sciTxn->id }})"><i class="bi bi-receipt"></i></button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                @endforeach

                {{-- Detail modals for the EFT "orphan" rows (declined/cancelled/still-pending
                     purchase attempts, and refunds — none of these have a donation of their
                     own, so they're not part of the $rows loop above, but they deserve the
                     exact same "click to see everything" treatment rather than being treated
                     as second-class rows. --}}
                @if($canEditEvent)
                @foreach($eftOrphanRows as $orow)
                @php
                    $ot = $orow->txn;
                    $oIsRefund = $ot->txn_type === 'refund';
                    $oProvider = $orow->provider === 'linkly' ? 'Linkly' : 'SCI';
                    $oRef = $orow->provider === 'linkly' ? $ot->pos_txn_ref : ($ot->sci_transaction_id ?: $ot->client_ref);
                    $oTerminalLabel = $ot->eftTerminal->label ?? null;
                    $oStatusWord = $orow->provider === 'linkly' ? $ot->status : (($ot->result_financial_status ?: $ot->status) ?? '');
                    $oPillClass = $orow->provider === 'linkly'
                        ? match($ot->status) { 'approved' => 'paid', 'initiated', 'in_progress' => 'pending', default => 'cancelled' }
                        : match(true) { $ot->result_financial_status === 'APPROVED' => 'paid', in_array($ot->status, ['PENDING', 'AWAITING_POS']) => 'pending', default => 'cancelled' };
                    $oDonorName = $ot->meta['donor_name'] ?? null;
                    $oEmail = $ot->meta['email'] ?? null;
                    $oMobile = $ot->meta['mobile'] ?? null;
                    $orphanModalId = 'eftDetail' . $orow->provider . $ot->id;
                @endphp
                @php
                    $oCur = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : (($temple['currency'] ?? '') . ' ');
                    $oOrig = $orow->_orig ?? null;
                    $oOrigRow = $orow->_origRow ?? null;
                    if ($oOrigRow && !$oDonorName) { $oDonorName = $oOrigRow->display_name; $oEmail = $oEmail ?: $oOrigRow->email; $oMobile = $oMobile ?: $oOrigRow->mobile; }
                    $oOrigRef = $oOrig ? ($orow->provider === 'linkly' ? $oOrig->pos_txn_ref : ($oOrig->sci_transaction_id ?: $oOrig->client_ref)) : null;
                @endphp
                <div class="modal fade td-modal" id="{{ $orphanModalId }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header td-head">
                                <span class="td-avatar{{ $oIsRefund ? ' td-avatar-refund' : '' }}" aria-hidden="true"><i class="bi {{ $oIsRefund ? 'bi-arrow-counterclockwise' : 'bi-credit-card-2-front' }}"></i></span>
                                <div class="td-who">
                                    <h5 class="modal-title">{{ $oIsRefund ? 'Card refund' : 'Card attempt' }}{{ $oDonorName ? ' · ' . $oDonorName : '' }}</h5>
                                    <p>{{ $ot->created_at->format('d M Y, g:i A') }} · {{ $oProvider }}@if($oTerminalLabel) · {{ $oTerminalLabel }}@endif</p>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body td-body">
                                <section class="td-hero">
                                    <div class="td-hero-top">
                                        <span class="td-amount">{{ $ot->amount !== null ? ($oIsRefund ? '−' : '') . $oCur . number_format($ot->amount, 2) : '—' }}</span>
                                        <span class="status-pill status-{{ $oPillClass }}">{{ $oIsRefund ? ($oPillClass === 'paid' ? 'Refunded' : ucfirst(strtolower($oStatusWord))) : ucfirst(strtolower($oStatusWord)) }}</span>
                                    </div>
                                </section>

                                @if($oIsRefund)
                                <section class="td-section">
                                    <div class="td-section-head">
                                        <h6>Refund of</h6>
                                        @if($oOrigRow)
                                        <button type="button" class="td-link-btn" onclick="ecSwitchModal(this, 'donationDetail{{ $oOrigRow->donation_type }}{{ $oOrigRow->id }}')"><i class="bi bi-box-arrow-up-right"></i>Open donation</button>
                                        @endif
                                    </div>
                                    @if($oOrigRow)
                                    <dl class="td-list">
                                        <dt>Donation</dt><dd>{{ $oOrigRow->display_id }}</dd>
                                        <dt>Donor</dt><dd>{{ $oOrigRow->display_name }}</dd>
                                        <dt>Donation amount</dt><dd>{{ $oCur . number_format($oOrigRow->amount, 2) }}</dd>
                                        <dt>Card payment</dt><dd>{{ $oCur . number_format($oOrig->amount, 2) }}<small>{{ $oOrig->created_at->format('d M Y, g:i A') }}</small></dd>
                                        <dt>Payment reference</dt><dd class="td-break">{{ $oOrigRef ?: '—' }}</dd>
                                    </dl>
                                    @elseif($oOrig)
                                    <dl class="td-list">
                                        <dt>Card payment</dt><dd>{{ $oCur . number_format($oOrig->amount, 2) }}<small>{{ $oOrig->created_at->format('d M Y, g:i A') }}</small></dd>
                                        <dt>Payment reference</dt><dd class="td-break">{{ $oOrigRef ?: '—' }}</dd>
                                    </dl>
                                    <p class="td-empty mt-2 mb-0">That card payment isn't linked to a donation in this event.</p>
                                    @else
                                    <p class="td-empty mb-0">The terminal didn't record which payment this refund reversed.</p>
                                    @endif
                                </section>
                                @endif

                                <section class="td-section">
                                    <h6>Details</h6>
                                    <dl class="td-list">
                                        <dt>Method</dt><dd>EFT Terminal<small>{{ $oProvider }}@if($oTerminalLabel) · {{ $oTerminalLabel }}@endif</small></dd>
                                        <dt>{{ $oIsRefund ? 'Refund reference' : 'Reference' }}</dt><dd class="td-break">{{ $oRef ?: '—' }}</dd>
                                        @if($oMobile)<dt>Mobile</dt><dd>{{ $oMobile }}</dd>@endif
                                        @if($oEmail)<dt>Email</dt><dd class="td-break">{{ $oEmail }}</dd>@endif
                                    </dl>
                                </section>
                            </div>
                            <div class="modal-footer flex-wrap justify-content-start">
                                @if($oRef)
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText('{{ $oRef }}'); showToast('Reference copied to clipboard');"><i class="bi bi-clipboard"></i> Copy reference</button>
                                @endif
                                @if($orow->provider === 'cba_sci' && ($ot->merchant_receipt || $ot->customer_receipt))
                                <button type="button" class="btn btn-sm btn-outline-secondary" title="View Receipt" onclick="viewSciReceipt({{ $ot->id }})"><i class="bi bi-receipt"></i> View receipt</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                @endforeach
                @endif

                @if($canAddDonation)
                <!-- ADD TRANSACTION (the former standalone "New Donation" pane, now a modal
                     reachable from the All Transactions pane's own "Add New Transaction"
                     button — see pane-table's header below). -->
                <div class="modal fade qe-modal" id="addTransactionModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header qe-head">
                                <div>
                                    <h5 class="modal-title">New transaction</h5>
                                    <p>Record a donation received outside the counter.</p>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body qe-body">
                                <div class="qe-seg" role="tablist" aria-label="Donor type">
                                    <button type="button" class="active" id="qeToggleGuest"><i class="bi bi-person"></i>Guest</button>
                                    <button type="button" id="qeToggleDevotee"><i class="bi bi-person-check"></i>Existing devotee</button>
                                </div>

                                <section class="qe-card">
                                    <h6 class="qe-card-title">Donor</h6>
                                    <div id="qeDevoteeFields" style="display:none;">
                                        <div class="qe-grid">
                                            <div class="qe-field devotee-combobox-wrap">
                                                <label for="qeDevoteeSearch">Find devotee <span class="required">*</span></label>
                                                <input type="text" id="qeDevoteeSearch" placeholder="Name, email or mobile">
                                                <input type="hidden" id="qeDevoteeId">
                                                <div class="devotee-combobox-results" id="qeDevoteeResults"></div>
                                            </div>
                                            <div class="qe-field">
                                                <label for="qeDonationDateDevotee">Date <span class="required">*</span></label>
                                                <input type="date" id="qeDonationDateDevotee">
                                            </div>
                                        </div>
                                    </div>
                                    <div id="qeGuestFields">
                                        <div class="qe-grid">
                                            <div class="qe-field">
                                                <label for="qeGuestName">Full name <span class="required">*</span></label>
                                                <input type="text" id="qeGuestName" placeholder="Donor's full name">
                                            </div>
                                            <div class="qe-field">
                                                <label for="qeDonationDate">Date <span class="required">*</span></label>
                                                <input type="date" id="qeDonationDate">
                                            </div>
                                            <div class="qe-field">
                                                <label for="qeGuestEmail">Email{!! $event->require_donor_email ? ' <span class="required">*</span>' : ' <small>(optional)</small>' !!}</label>
                                                <input type="email" id="qeGuestEmail" placeholder="example@email.com">
                                            </div>
                                            <div class="qe-field">
                                                <label for="qeGuestMobile">Mobile{!! $event->require_donor_mobile ? ' <span class="required">*</span>' : ' <small>(optional)</small>' !!}</label>
                                                <input type="text" id="qeGuestMobile" placeholder="04XX XXX XXX">
                                            </div>
                                        </div>
                                    </div>
                                </section>

                                <div class="qe-pay-row">
                                    {{-- How it was paid. A pledge is not a payment method: it means
                                         nothing has been paid yet, so it is offered here as the
                                         "pay later" choice (same as the counter), never as a status. --}}
                                    <section class="qe-card">
                                        <h6 class="qe-card-title">Payment</h6>
                                        <div class="qe-methods" id="qeMethodList" role="radiogroup" aria-label="How was it paid"></div>
                                        <select id="qePaymentMethod" hidden aria-hidden="true" tabindex="-1"></select>
                                        <select id="qePaymentStatus" hidden aria-hidden="true" tabindex="-1">
                                            <option value="Pending" selected>Pending</option>
                                            <option value="Paid">Completed</option>
                                            <option value="Pledge">Pledge</option>
                                        </select>
                                        <div id="qePaymentMethodRow">
                                            <div class="qe-field" id="qeReceivedField">
                                                <label>Money received?</label>
                                                <div class="qe-received" id="qeReceived">
                                                    <button type="button" data-status="Paid"><i class="bi bi-check2-circle"></i>Received</button>
                                                    <button type="button" data-status="Pending"><i class="bi bi-hourglass-split"></i>Awaiting confirmation</button>
                                                </div>
                                            </div>
                                            <div class="qe-field">
                                                <label for="qeTransactionId">Reference <small>(optional)</small></label>
                                                <input type="text" id="qeTransactionId" placeholder="Transaction or cheque number">
                                            </div>
                                        </div>
                                        <p class="qe-hint" id="qePledgeHint" style="display:none;">
                                            <i class="bi bi-journal-bookmark"></i>Recorded as promised. Add payments later from the transaction, as the donor pays.
                                        </p>
                                    </section>

                                    <section class="qe-card">
                                        <h6 class="qe-card-title">Amount</h6>
                                        <!-- Event has configured donation types: pick one or more, total is computed. -->
                                        <div id="qeTiersWrap" style="display:none;">
                                            <div id="qeTiers"></div>
                                            <div class="tier-total-row"><span>Total</span><span id="qeTierTotal">{{ $temple['currency'] ?? '' }} 0.00</span></div>
                                        </div>
                                        <!-- No donation types configured: quick amounts and an amount field. -->
                                        <div id="qeSimpleAmountWrap">
                                            <div class="qe-amount-input">
                                                <span>{{ ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') }}</span>
                                                <input type="text" inputmode="decimal" id="qeAmount" placeholder="0.00" aria-label="Amount">
                                            </div>
                                            <div class="quick-amount-row qe-quick" id="qeQuickAmounts"></div>
                                        </div>
                                    </section>
                                </div>

                                <section class="qe-card">
                                    <div class="qe-field">
                                        <label for="qeDetails">Note <small>(optional)</small></label>
                                        <textarea id="qeDetails" rows="2" placeholder="e.g. In memory of..., family name, special request"></textarea>
                                    </div>
                                </section>
                            </div>
                            <div class="modal-footer qe-foot">
                                <button type="button" class="qe-reset" id="qeResetBtn"><i class="bi bi-arrow-counterclockwise"></i>Clear</button>
                                <button type="button" class="qe-save" id="qeSaveBtn"><span id="qeSaveLabel">Save donation</span><i class="bi bi-arrow-right"></i></button>
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                @if($canEditEvent)
                <!-- SETTINGS -->
                <div class="console-pane" id="pane-settings">
                    <div class="page-header">
                        <div class="page-header-icon"><i class="bi bi-gear-fill"></i></div>
                        <div>
                            <h2>Event Settings</h2>
                            <p>Manage details, donation options, contacts and gallery for {{ $event->event_name }}</p>
                        </div>
                    </div>

                    <div class="card-panel">
                        <form action="{{ route('admin.events.update', $event->event_id) }}" method="POST">
                            @csrf
                            <div class="settings-layout">
                                <div class="settings-sidebar-col">
                                    <div class="settings-nav">
                                        <button type="button" class="settings-nav-link active" data-panel="details"><i class="bi bi-info-circle-fill"></i> Event Details</button>
                                        <button type="button" class="settings-nav-link" data-panel="public-page"><i class="bi bi-window"></i> Public Page</button>
                                        <button type="button" class="settings-nav-link" data-panel="donations"><i class="bi bi-wallet2"></i> Donations &amp; Payments</button>
                                        <button type="button" class="settings-nav-link" data-panel="media"><i class="bi bi-images"></i> Media &amp; Images</button>
                                        <button type="button" class="settings-nav-link" data-panel="options"><i class="bi bi-cash-coin"></i> Donation Options</button>
                                        <button type="button" class="settings-nav-link" data-panel="contacts"><i class="bi bi-telephone-fill"></i> Public Contacts</button>
                                        <button type="button" class="settings-nav-link" data-panel="gallery"><i class="bi bi-image-fill"></i> Gallery Images</button>
                                    </div>
                                </div>

                                <div class="settings-content-col">
                                    <!-- EVENT DETAILS -->
                                    <div class="settings-panel active" data-panel-content="details">
                                        <div class="settings-section">
                                            <h5><i class="bi bi-info-circle-fill"></i>Event Information</h5>
                                            <div class="row g-3">
                                                <div class="col-md-8">
                                                    <label class="form-label">Event Name <span class="text-danger">*</span></label>
                                                    <input type="text" name="event_name" class="form-control rounded-3" value="{{ $event->event_name }}" required>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label">URL Slug</label>
                                                    <input type="text" name="slug" class="form-control rounded-3" value="{{ $event->slug }}" placeholder="Leave blank to auto-generate">
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Description</label>
                                                    <textarea name="description" class="form-control rounded-3" rows="3">{{ $event->description }}</textarea>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Event Date <span class="text-danger">*</span></label>
                                                    <input type="date" name="event_date" class="form-control rounded-3" value="{{ $event->event_date }}" required>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Location / Venue <span class="text-danger">*</span></label>
                                                    <input type="text" name="location" class="form-control rounded-3" value="{{ $event->location }}" required>
                                                </div>
                                                <div class="col-12">
                                                    <div class="form-check">
                                                        <input type="checkbox" name="date_tbc" class="form-check-input" id="settingsDateTbc" value="1" {{ $event->date_tbc ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="settingsDateTbc">Date to be confirmed<span class="d-block text-muted small">Shows "Date to be confirmed" publicly instead of the date above (still used internally for sorting).</span></label>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Start Time <span class="text-danger">*</span></label>
                                                    <input type="time" name="start_time" class="form-control rounded-3" value="{{ date('H:i', strtotime($event->start_time)) }}" required>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">End Time <span class="text-danger">*</span></label>
                                                    <input type="time" name="end_time" class="form-control rounded-3" value="{{ date('H:i', strtotime($event->end_time)) }}" required>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Status</label>
                                                    <select name="status" class="form-select rounded-3">
                                                        @foreach(['Upcoming', 'Ongoing', 'Completed', 'Cancelled'] as $status)
                                                            <option value="{{ $status }}" {{ $event->status === $status ? 'selected' : '' }}>{{ $status }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- PUBLIC PAGE -->
                                    <div class="settings-panel" data-panel-content="public-page">
                                        @php $canSwitchTickets = \App\Services\EventTicketAccess::canManage($event, auth()->user()); @endphp
                                        <div class="settings-section">
                                            <h5><i class="bi bi-toggles"></i>Donations and tickets</h5>
                                            <input type="hidden" name="donations_switch_present" value="1">
                                            <div class="form-check form-switch mb-2">
                                                <input type="checkbox" name="donations_enabled" class="form-check-input" id="settingsDonationsEnabled" value="1" {{ $event->acceptsDonationsSwitch() ? 'checked' : '' }}>
                                                <label class="form-check-label fw-semibold" for="settingsDonationsEnabled">Donations</label>
                                            </div>
                                            @if($canSwitchTickets)
                                            <input type="hidden" name="tickets_switch_present" value="1">
                                            @endif
                                            <div class="form-check form-switch mb-2">
                                                <input type="checkbox" name="tickets_enabled" class="form-check-input" id="settingsTicketsEnabled" value="1" {{ $event->ticketsEnabled() ? 'checked' : '' }} {{ $canSwitchTickets ? '' : 'disabled' }}>
                                                <label class="form-check-label fw-semibold" for="settingsTicketsEnabled">Tickets</label>
                                            </div>
                                            <div class="form-text">
                                                Donations off: no new donations for this event from the public page, this portal, the donation counter or kiosks (donations already recorded stay as they are).
                                                The event's public page then opens the ticket page when tickets are on, or shows the event details only.
                                                Tickets on: the ticket page and ticket counter work; online selling still follows the ticket settings (online sales, sales dates).
                                                @unless($canSwitchTickets) Only ticket managers can switch tickets. @endunless
                                            </div>
                                        </div>
                                        <div class="settings-section">
                                            <h5><i class="bi bi-window"></i>Donor Requirements</h5>
                                            <div class="mb-3">
                                        <label class="form-label fw-semibold" for="settingsPublicPageMode">Public event page shows</label>
                                        <select name="public_page_mode" id="settingsPublicPageMode" class="form-select rounded-3">
                                            <option value="donate" {{ $event->public_page_mode !== 'details' ? 'selected' : '' }}>Donation page (event details + donation form)</option>
                                            <option value="details" {{ $event->public_page_mode === 'details' ? 'selected' : '' }}>Details only — "more details coming soon" (no donation form)</option>
                                        </select>
                                        <div class="form-text">Use "Details only" to announce an event before donations or tickets open.</div>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input type="checkbox" name="show_donation_summary" class="form-check-input" id="settingsShowSummary" value="1" {{ $event->show_donation_summary ? 'checked' : '' }}>
                                                <label class="form-check-label" for="settingsShowSummary">Show "amount raised so far" on the public event page</label>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input type="checkbox" name="require_donor_email" class="form-check-input" id="settingsRequireEmail" value="1" {{ $event->require_donor_email ? 'checked' : '' }}>
                                                <label class="form-check-label" for="settingsRequireEmail">Require donor email on this event's donation form</label>
                                            </div>
                                            <div class="form-check">
                                                <input type="checkbox" name="require_donor_mobile" class="form-check-input" id="settingsRequireMobile" value="1" {{ $event->require_donor_mobile ? 'checked' : '' }}>
                                                <label class="form-check-label" for="settingsRequireMobile">Require donor mobile on this event's donation form</label>
                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h5><i class="bi bi-palette-fill"></i>Theme Colours</h5>
                                            <p class="text-muted small">An entirely optional, reversible switch — off (the default) uses the temple's usual theme; turning it on applies this event's own colours instead. Turning it back off always restores the temple's default look without losing whatever custom colours are saved here, so switching back and forth never needs re-entering them.</p>
                                            <div class="form-check form-switch mb-3">
                                                <input type="hidden" name="theme_enabled" value="0">
                                                <input type="checkbox" class="form-check-input" role="switch" id="themeEnabledSwitch" name="theme_enabled" value="1" {{ $event->theme_enabled ? 'checked' : '' }}>
                                                <label class="form-check-label" for="themeEnabledSwitch">Use a custom theme for this event</label>
                                            </div>
                                            <div class="theme-preset-row mb-3">
                                                <label class="form-label small d-block mb-2">Quick presets <span class="text-muted">(fills the fields below — still click Save Settings to apply)</span></label>
                                                <div class="d-flex gap-2 flex-wrap">
                                                    <button type="button" class="btn btn-outline-secondary btn-sm theme-preset-btn" data-preset="green"><span class="theme-preset-swatch" style="background:#24382f;"></span>Green Theme</button>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm theme-preset-btn" data-preset="yellow"><span class="theme-preset-swatch" style="background:#4A2E0A;"></span>Yellow Theme</button>
                                                </div>
                                            </div>
                                            <div id="themeColorFields" style="{{ $event->theme_enabled ? '' : 'display:none;' }}">
                                                <div class="row g-3">
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label small d-block">Primary <span class="text-muted">(buttons)</span></label>
                                                        <div class="d-flex gap-2 align-items-center">
                                                            <input type="color" class="form-control form-control-color" style="width:44px;" value="{{ $event->theme_primary_color ?: $temple['primary_color'] }}" data-color-for="theme_primary_color">
                                                            <input type="text" name="theme_primary_color" class="form-control form-control-sm" placeholder="Inherit" value="{{ $event->theme_primary_color }}" maxlength="20" id="theme_primary_color">
                                                        </div>
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label small d-block">Accent <span class="text-muted">(highlights)</span></label>
                                                        <div class="d-flex gap-2 align-items-center">
                                                            <input type="color" class="form-control form-control-color" style="width:44px;" value="{{ $event->theme_accent_color ?: $temple['accent_color'] }}" data-color-for="theme_accent_color">
                                                            <input type="text" name="theme_accent_color" class="form-control form-control-sm" placeholder="Inherit" value="{{ $event->theme_accent_color }}" maxlength="20" id="theme_accent_color">
                                                        </div>
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label small d-block">Dark <span class="text-muted">(hero &amp; headings)</span></label>
                                                        <div class="d-flex gap-2 align-items-center">
                                                            <input type="color" class="form-control form-control-color" style="width:44px;" value="{{ $event->theme_dark_color ?: $temple['dark_color'] }}" data-color-for="theme_dark_color">
                                                            <input type="text" name="theme_dark_color" class="form-control form-control-sm" placeholder="Inherit" value="{{ $event->theme_dark_color }}" maxlength="20" id="theme_dark_color">
                                                        </div>
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label small d-block">Page background</label>
                                                        <div class="d-flex gap-2 align-items-center">
                                                            <input type="color" class="form-control form-control-color" style="width:44px;" value="{{ $event->theme_body_color ?: '#fbf8f1' }}" data-color-for="theme_body_color">
                                                            <input type="text" name="theme_body_color" class="form-control form-control-sm" placeholder="Inherit" value="{{ $event->theme_body_color }}" maxlength="20" id="theme_body_color">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            @if($event->slug)
                                            <a href="{{ route('events.show', $event->slug) }}" target="_blank" class="btn btn-outline-secondary btn-sm mt-3"><i class="bi bi-box-arrow-up-right me-1"></i>Preview Public Page</a>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- DONATIONS & PAYMENTS -->
                                    <div class="settings-panel" data-panel-content="donations">
                                        <div class="settings-section">
                                            <h5><i class="bi bi-bank2"></i>Event Donation Account</h5>
                                            <p class="text-muted small mb-3">Leave any field blank to use the temple's global donation account from System Settings — set one here only to override it just for this event.</p>
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label">Account Name</label>
                                                    <input type="text" name="donation_account_name" class="form-control rounded-3" value="{{ $event->donation_account_name }}" placeholder="{{ $event->effectiveDonationAccountName() }}">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Bank Name</label>
                                                    <input type="text" name="donation_bank_name" class="form-control rounded-3" value="{{ $event->donation_bank_name }}" placeholder="{{ $event->effectiveDonationBankName() }}">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">BSB</label>
                                                    <input type="text" name="donation_bsb" class="form-control rounded-3" value="{{ $event->donation_bsb }}" placeholder="{{ $event->effectiveDonationBsb() }}">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Account Number</label>
                                                    <input type="text" name="donation_account_number" class="form-control rounded-3" value="{{ $event->donation_account_number }}" placeholder="{{ $event->effectiveDonationAccountNumber() }}">
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Public Contact Email(s)</label>
                                                    <input type="text" name="donation_contact_email" class="form-control rounded-3" value="{{ $event->donation_contact_email }}" placeholder="{{ \App\Models\Setting::get('donation_receipt_email', '') }}">
                                                    <div class="form-text">Comma-separated. Shown to donors on this event's public donation page ("send your transfer receipt to...").</div>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Coordinator Email(s)</label>
                                                    <input type="text" name="coordinator_emails" class="form-control rounded-3" value="{{ $event->coordinator_emails }}" placeholder="cc1@example.com, cc2@example.com">
                                                    <div class="form-text">Comma-separated. CC'd internally on this event's donation receipts — never shown to donors.</div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h5><i class="bi bi-credit-card-fill"></i>Payment Methods</h5>
                                            @php $eventMethodsOverride = $event->paymentMethodsOverride(); @endphp
                                            <div class="form-check mb-2">
                                                <input type="hidden" name="use_global_payment_methods" value="0">
                                                <input type="checkbox" name="use_global_payment_methods" class="form-check-input" id="settingsUseGlobalMethods" value="1" {{ $eventMethodsOverride === null ? 'checked' : '' }}>
                                                <label class="form-check-label" for="settingsUseGlobalMethods">Use the global donation settings<span class="d-block text-muted small">Uncheck to choose which payment methods are available for this event specifically (e.g. disable Stripe just for this event).</span></label>
                                            </div>
                                            <div id="settingsPaymentMethodsList" style="{{ $eventMethodsOverride === null ? 'display:none;' : '' }}">
                                                <div class="d-flex flex-wrap gap-3">
                                                    @foreach(\App\Services\PaymentMethods::enabled() as $method)
                                                    <div class="form-check">
                                                        <input type="checkbox" name="enabled_payment_methods[]" value="{{ $method }}" class="form-check-input" id="settingsMethod{{ strtolower(str_replace(' ', '', $method)) }}"
                                                            {{ in_array($method, $eventMethodsOverride ?? $globalPaymentMethods, true) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="settingsMethod{{ strtolower(str_replace(' ', '', $method)) }}">{{ $method }}</label>
                                                    </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>
                                        <div class="settings-section">
                                            <h5><i class="bi bi-display"></i>Donation Counter</h5>
                                            <p class="text-muted small mb-3">The colour scheme of this event's counter screen (Open POS).</p>
                                            @php $posThemeNow = $event->pos_theme ?: 'maroon'; @endphp
                                            <div class="ec-theme-choices" role="radiogroup" aria-label="Counter colour scheme">
                                                <label class="ec-theme-choice">
                                                    <input type="radio" name="pos_theme" value="maroon" {{ $posThemeNow === 'maroon' ? 'checked' : '' }}>
                                                    <span class="ec-theme-choice__swatch" style="background:linear-gradient(135deg,#6B0F1A 0 60%,#C9952E 60%);"></span>
                                                    <span><strong>Temple maroon</strong><small>Maroon and gold (default)</small></span>
                                                </label>
                                                <label class="ec-theme-choice">
                                                    <input type="radio" name="pos_theme" value="navy" {{ $posThemeNow === 'navy' ? 'checked' : '' }}>
                                                    <span class="ec-theme-choice__swatch" style="background:linear-gradient(135deg,#0F1F3D 0 60%,#2563EB 60%);"></span>
                                                    <span><strong>Navy and blue</strong><small>Same as the tickets counter</small></span>
                                                </label>
                                            </div>
                                            <div class="mt-4" style="max-width: 420px;">
                                                <label class="form-label" for="settingsPosHistoryDays">Counter staff see transactions from the last</label>
                                                <div class="input-group">
                                                    <input type="number" name="pos_history_days" id="settingsPosHistoryDays" class="form-control" min="1" max="365" step="1" required value="{{ $event->posHistoryDays() }}">
                                                    <span class="input-group-text">days</span>
                                                </div>
                                                <p class="text-muted small mt-1 mb-0">Applies to counter-level users (e.g. the shared counter login): pledges recorded at the counter or in the portal show in their Pending list for this period only. Pledges donors made on the public page always show. Coordinators and admins always see everything. Only coordinators and admins can settle the till.</p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- MEDIA & IMAGES -->
                                    <div class="settings-panel" data-panel-content="media">
                                        <div class="settings-section">
                                            <h5><i class="bi bi-images"></i>Media &amp; Images</h5>
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label">Header Image Path</label>
                                                    <input type="text" name="header_image" class="form-control rounded-3" value="{{ $event->header_image }}" placeholder="images/events/header.jpg">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Flyer Image Path</label>
                                                    <input type="text" name="flyer_image" class="form-control rounded-3" value="{{ $event->flyer_image }}" placeholder="images/events/flyer.png">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">QR Code Image Path</label>
                                                    <input type="text" name="qr_code_image" class="form-control rounded-3" value="{{ $event->qr_code_image }}" placeholder="images/events/qr.png">
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- DONATION OPTIONS -->
                                    <div class="settings-panel" data-panel-content="options">
                                        <div class="settings-section">
                                            <h5><i class="bi bi-cash-coin"></i>Donation Options</h5>
                                            @include('admin.partials.event-donation-options-fields', ['options' => $options, 'formSuffix' => 'settings'])
                                        </div>
                                    </div>

                                    <!-- PUBLIC CONTACTS -->
                                    <div class="settings-panel" data-panel-content="contacts">
                                        <div class="settings-section">
                                            <h5><i class="bi bi-telephone-fill"></i>Public Contacts</h5>
                                            @include('admin.partials.event-contacts-fields', ['contacts' => $event->contactList(), 'formSuffix' => 'settings'])
                                        </div>
                                    </div>

                                    <!-- GALLERY IMAGES -->
                                    <div class="settings-panel" data-panel-content="gallery">
                                        <div class="settings-section">
                                            <h5><i class="bi bi-image-fill"></i>Gallery Images</h5>
                                            @include('admin.partials.event-gallery-fields', ['galleryImages' => $event->galleryImages(), 'formSuffix' => 'settings'])
                                        </div>
                                    </div>

                                    <div class="form-actions">
                                        <button type="submit" class="btn-save"><i class="bi bi-save2-fill me-2"></i>Save Settings</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                @endif

                @if($canManageEventCoordinators)
                <!-- EVENT COORDINATORS -->
                <div class="console-pane" id="pane-coordinators">
                    <div class="page-header">
                        <div class="page-header-icon"><i class="bi bi-people-fill"></i></div>
                        <div>
                            <h2>Event Coordinators</h2>
                            <p>People with portal access to {{ $event->event_name }}</p>
                        </div>
                    </div>

                    <div class="card-panel mb-3">
                        <div class="section-title" style="margin-top:0;"><span class="icon-badge-sm"><i class="bi bi-person-plus-fill"></i></span>Add a Coordinator</div>
                        <ul class="nav nav-pills mb-3 small" role="tablist">
                            <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#coordExistingPane" type="button">Existing User</button></li>
                            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#coordNewPane" type="button">New Person</button></li>
                        </ul>
                        <div class="tab-content">
                            <div class="tab-pane fade show active" id="coordExistingPane">
                                <form action="{{ route('admin.events.coordinators.store', $event->event_id) }}" method="POST" class="d-flex gap-2 flex-wrap">
                                    @csrf
                                    <input type="hidden" name="return_context" value="console">
                                    <select name="user_id" class="form-select" style="max-width:280px;" required>
                                        <option value="">-- Choose a user --</option>
                                        @foreach($allUsersForCoordinators as $u)
                                            <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                                        @endforeach
                                    </select>
                                    <select name="level" class="form-select" style="max-width:160px;">
                                        <option value="entry" selected>Entry</option>
                                        <option value="pos">POS</option>
                                        <option value="view">View</option>
                                        @if($activeRole === 'Admin')
                                        <option value="admin">Admin</option>
                                        @endif
                                    </select>
                                    <button type="submit" class="btn-save" style="flex:0 0 auto; padding:10px 24px;">Add</button>
                                </form>
                            </div>
                            <div class="tab-pane fade" id="coordNewPane">
                                <form action="{{ route('admin.events.coordinators.store', $event->event_id) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="return_context" value="console">
                                    <div class="field-row two-col">
                                        <div class="field-group"><label class="field-label">Full Name</label><input type="text" name="name" required></div>
                                        <div class="field-group"><label class="field-label">Email</label><input type="email" name="email" required></div>
                                    </div>
                                    <div class="field-row two-col">
                                        <div class="field-group"><label class="field-label">Mobile</label><input type="text" name="mobile" required></div>
                                        <div class="field-group">
                                            <label class="field-label">Access Level</label>
                                            <select name="level">
                                                <option value="entry" selected>Entry</option>
                                                <option value="pos">POS</option>
                                                <option value="view">View</option>
                                                @if($activeRole === 'Admin')
                                                <option value="admin">Admin</option>
                                                @endif
                                            </select>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn-save">Create &amp; Add</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="card-panel" style="padding:0;">
                        <div class="table-scroll-wrap">
                        <table class="console-table">
                            <thead>
                                <tr><th>Name</th><th>Email</th><th>Level</th><th>Status</th><th>Last Login</th><th>Last Reset Email Sent</th><th class="text-end">Actions</th></tr>
                            </thead>
                            <tbody>
                                @forelse($eventCoordinators as $coord)
                                @php $canTouchThisCoord = $activeRole === 'Admin' || $coord->level !== 'admin'; @endphp
                                <tr>
                                    <td class="col-name">{{ $coord->name }}</td>
                                    <td>{{ $coord->email }}</td>
                                    <td>
                                        @if($canTouchThisCoord)
                                        <form action="{{ route('admin.events.coordinators.updateLevel', [$event->event_id, $coord->id]) }}" method="POST" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="return_context" value="console">
                                            {{-- requestSubmit(), not submit() — the legacy .submit() method doesn't
                                                 fire the form's 'submit' event at all, which is what the pane-restore
                                                 listener below needs to remember "stay on Event Coordinators" before
                                                 the page reloads. --}}
                                            <select name="level" class="form-select form-select-sm d-inline-block" style="width:auto;" onchange="this.form.requestSubmit()">
                                                <option value="view" {{ $coord->level === 'view' ? 'selected' : '' }}>View</option>
                                                <option value="entry" {{ $coord->level === 'entry' ? 'selected' : '' }}>Entry</option>
                                                <option value="pos" {{ $coord->level === 'pos' ? 'selected' : '' }}>POS</option>
                                                @if($activeRole === 'Admin')
                                                <option value="admin" {{ $coord->level === 'admin' ? 'selected' : '' }}>Admin</option>
                                                @endif
                                            </select>
                                        </form>
                                        @else
                                        <span class="status-pill status-paid">Admin</span>
                                        @endif
                                    </td>
                                    <td><span class="status-pill status-{{ $coord->status === 'Active' ? 'paid' : 'cancelled' }}">{{ $coord->status === 'Active' ? 'Active' : 'Locked' }}</span></td>
                                    <td>{{ $coord->last_login_at ? date('d M Y H:i', strtotime($coord->last_login_at)) : 'Never' }}</td>
                                    <td>{{ $coord->last_reset_email_sent_at ? date('d M Y H:i', strtotime($coord->last_reset_email_sent_at)) : 'Never' }}</td>
                                    <td class="text-end">
                                        <form action="{{ route('admin.events.coordinators.sendResetLink', [$event->event_id, $coord->id]) }}" method="POST" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="return_context" value="console">
                                            <button type="submit" class="btn-action-resend" title="Send password reset link"><i class="bi bi-key-fill"></i></button>
                                        </form>
                                        @if($canTouchThisCoord)
                                        @if($coord->level !== 'view')
                                        <button type="button" class="btn-action-resend" title="Override POS username/PIN" onclick="openPosCredModal({{ $coord->id }}, {{ json_encode($coord->name) }}, {{ json_encode($coord->username) }})">
                                            <i class="bi bi-shield-lock-fill"></i>
                                        </button>
                                        @endif
                                        <form action="{{ route('admin.events.coordinators.toggleLock', [$event->event_id, $coord->id]) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ $coord->status === 'Active' ? 'Lock' : 'Unlock' }} this account?')">
                                            @csrf
                                            <input type="hidden" name="return_context" value="console">
                                            <button type="submit" class="btn-action-checkstatus" title="{{ $coord->status === 'Active' ? 'Lock account' : 'Unlock account' }}">
                                                <i class="bi {{ $coord->status === 'Active' ? 'bi-lock-fill' : 'bi-unlock-fill' }}"></i>
                                            </button>
                                        </form>
                                        <form action="{{ route('admin.events.coordinators.destroy', [$event->event_id, $coord->id]) }}" method="POST" class="d-inline" onsubmit="return confirm('Remove this coordinator\'s access to this event?')">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="return_context" value="console">
                                            <button type="submit" class="btn-action-delete" title="Remove access"><i class="bi bi-x-lg"></i></button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No coordinators assigned yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        </div>
                    </div>

                    {{-- Shared across every row — populated by openPosCredModal() rather than
                         one modal per coordinator, since only one can ever be open at once.
                         Always requires the ACTING admin's own password (see
                         EventCoordinatorController::overridePosCredentials()'s own docblock
                         for why), never the target coordinator's. --}}
                    <div class="modal fade" id="posCredModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content border-0 shadow-lg rounded-4">
                                <form id="posCredForm" method="POST">
                                    @csrf
                                    <input type="hidden" name="return_context" value="console">
                                    <div class="modal-header border-0 pb-0">
                                        <h5 class="modal-title fw-bold text-dark"><i class="bi bi-shield-lock-fill text-warning me-2"></i>POS Access — <span id="posCredCoordName"></span></h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body py-3">
                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">POS Username</label>
                                            <input type="text" name="username" id="posCredUsername" class="form-control rounded-3" minlength="6" maxlength="10" placeholder="6-10 characters">
                                        </div>
                                        {{-- No PIN field, ever — only the account holder can set their own PIN, by
                                             opening the one-time link this checkbox sends them (see
                                             EventCoordinatorController::overridePosCredentials()'s own docblock). --}}
                                        <div class="form-check mb-3">
                                            <input type="checkbox" name="send_pin_link" value="1" id="posCredSendPinLink" class="form-check-input">
                                            <label class="form-check-label" for="posCredSendPinLink">Send this person a PIN setup/reset link</label>
                                        </div>
                                        <hr>
                                        <div class="mb-1">
                                            <label class="form-label fw-semibold">Your password <span class="text-muted fw-normal">(to confirm this change)</span></label>
                                            <input type="password" name="current_password" class="form-control rounded-3" required autocomplete="current-password">
                                        </div>
                                    </div>
                                    <div class="modal-footer border-0 pt-0">
                                        <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal" style="background:#f0ece6; border:none; color:#1e1e2a;">Cancel</button>
                                        <button type="submit" class="btn btn-warning text-white fw-bold rounded-pill px-4" style="background: linear-gradient(135deg, #C89B3C, #A67C2B); border:none;">Save</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <script>
                        const POS_CRED_URL_BASE = @json(route('admin.events.coordinators.overridePosCredentials', [$event->event_id, '__USER__']));
                        function openPosCredModal(userId, name, username) {
                            document.getElementById('posCredForm').action = POS_CRED_URL_BASE.replace('__USER__', userId);
                            document.getElementById('posCredCoordName').textContent = name;
                            document.getElementById('posCredUsername').value = username || '';
                            document.getElementById('posCredForm').querySelector('input[name="current_password"]').value = '';
                            document.getElementById('posCredForm').querySelector('input[name="send_pin_link"]').checked = false;
                            new bootstrap.Modal(document.getElementById('posCredModal')).show();
                        }
                    </script>
                </div>
                @endif

                @if($canEditEvent)
                {{-- EFT TERMINAL SETTINGS — the exact same registry partial the standalone
                     settings page and Admin Settings both include (see admin.partials.
                     eft-terminal-registry), rather than an iframe pointed at that other page:
                     a real include shares one template with no cross-origin/URL quirks and
                     no second HTTP round-trip. Pairing status used to also get its own
                     separate "EFTPOS" pane — dropped as pure duplication, since every terminal
                     card below already shows Paired/Online status, and every transaction
                     (including refunds) now lives on the All Transactions tab. --}}
                <div class="console-pane" id="pane-eft-settings">
                    <div class="page-header">
                        <div class="page-header-icon"><i class="bi bi-sliders"></i></div>
                        <div>
                            <h2>EFT Terminal Settings</h2>
                            <p>Pair, unpair, and register terminals — shared across every event and Ticket Sales.</p>
                        </div>
                        <div class="page-header-actions">
                            <a href="{{ route('admin.events.pos', $event->event_id) }}" target="_blank" class="btn btn-outline-success btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Open POS Terminal Screen (Purchase)</a>
                        </div>
                    </div>
                    @include('admin.partials.eft-terminal-registry', [
                        'activeTerminals' => $activeTerminals, 'inactiveTerminals' => $inactiveTerminals,
                        'linklyMode' => $linklyMode, 'cbaSciMode' => $cbaSciMode,
                        'canManageRegistryLevel' => $canManageRegistryLevel, 'isSystemAdmin' => $isSystemAdmin,
                        'allOperational' => $allOperational,
                    ])
                </div>
                @endif

                @if($canSettleCash)
                <!-- SETTLEMENTS -->
                <div class="console-pane" id="pane-cash-banking">
                    <div class="page-header">
                        <div class="page-header-icon"><i class="bi bi-cash-stack"></i></div>
                        <div>
                            <h2>Settlements</h2>
                            <p>Count the till, reconcile what's still on hand, and review past settlements for {{ $event->event_name }}.</p>
                        </div>
                    </div>
                    @include('admin.partials.cash-settlement-pane', ['context' => 'console', 'scope' => 'event', 'eventId' => $event->event_id, 'cashPreview' => $cashPreview, 'cashBankings' => $cashBankings, 'cashSettlements' => $cashSettlements, 'canViewCashHistory' => $canViewCashHistory, 'temple' => $temple])
                </div>
                @endif

                @if($canViewEventLogs)
                <!-- EVENT LOGS -->
                <div class="console-pane" id="pane-logs">
                    <div class="page-header">
                        <div class="page-header-icon"><i class="bi bi-journal-text"></i></div>
                        <div>
                            <h2>Logs</h2>
                            <p>Recent recorded actions for {{ $event->event_name }} (most recent 200)</p>
                        </div>
                    </div>
                    <div class="card-panel" style="padding:0;">
                        <div class="table-scroll-wrap" style="max-height: calc(100vh - 220px);">
                        <table class="console-table">
                            <thead>
                                <tr>
                                    <th>Date/Time</th><th>Action</th><th>Performed By</th><th>IP Address</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($eventLogs as $log)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($log->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>{{ $log->action }}</td>
                                    <td>{{ $log->performed_by_name ?? 'System' }}</td>
                                    <td>{{ $log->ip_address ?? '—' }}</td>
                                </tr>
                                @empty
                                <tr><td colspan="4" class="text-center text-muted py-5">No log entries recorded for this event yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        </div>
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>
    </div>

    <div class="qe-toast" id="qeToast"></div>

    @if($canEditEvent)
    <!-- EFTPOS REFUND MODAL — a real terminal transaction (the customer may need to
         re-present their card), so it runs the same async start+poll+cancel flow as a
         Purchase, just against the refund-start endpoint instead. -->
    <div class="modal fade" id="eftRefundModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-dark"><i class="bi bi-arrow-counterclockwise text-danger me-2"></i>Refund Transaction</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" id="eftRefundCloseBtn"></button>
                </div>
                <div class="modal-body py-3">
                    <div id="eftRefundFormArea">
                        <label class="form-label">Refund amount</label>
                        <input type="number" step="0.01" min="0.01" class="form-control rounded-3" id="eftRefundAmount">
                        <p class="text-muted small mt-2 mb-0">The customer may be asked to present their card again on the terminal to complete the refund.</p>
                    </div>
                    <div id="eftRefundStatusArea" style="display:none;" class="text-center py-3">
                        <div class="spinner-border text-danger mb-2" role="status"></div>
                        <div class="fw-bold" id="eftRefundStatusLine1">Starting…</div>
                        <div class="text-muted small" id="eftRefundStatusLine2"></div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-danger" id="eftRefundConfirmBtn"><i class="bi bi-arrow-counterclockwise me-1"></i>Confirm Refund</button>
                </div>
            </div>
        </div>
    </div>

    <!-- mx51 (CBA SCI) REFUND MODAL — same custom .eft-modal-overlay structure and
         SciActionFramework-driven Action Framework UI as the Donation POS purchase modal
         (event-pos-donation.blade.php), against CbaSciController::refund()/poll()/
         submitAction()/cancel()/override() — all already transaction-id-generic, so they work
         unmodified against a refund's transaction id exactly as they do for a purchase. The
         only thing a refund needs that a purchase doesn't is an initial "enter/confirm amount"
         step, since a refund doesn't already know its amount the way an in-progress sale does. -->
    <!-- Shown while opening EFT Terminal Settings, covering the live pairing-status check —
         see openEftSettingsPane() further down. -->
    <div class="eft-settings-loading-overlay" id="eftSettingsLoadingOverlay">
        <div class="eft-settings-loading-spinner"></div>
        <div class="eft-settings-loading-text">Checking terminal status…</div>
    </div>

    <div class="eft-modal-overlay" id="sciRefundModalOverlay">
        <div class="eft-modal">
            <div class="eft-modal-header"><i class="bi bi-arrow-counterclockwise me-2"></i>Refund Transaction</div>
            <div class="eft-modal-body">
                <div id="sciRefundAmountStep">
                    {{-- The operator picks which paired mx51 terminal the refund runs through
                         (mx51's own reference POS allows this) — it defaults to whichever
                         terminal took the original payment, but isn't forced to it. --}}
                    <label class="form-label small text-start d-block">Terminal</label>
                    <select class="form-select rounded-3 mb-2" id="sciRefundTerminalSelect">
                        @foreach($eftTerminals as $t)
                            @if($t->provider === 'cba_sci' && $t->isSciPaired())
                                <option value="{{ $t->id }}">{{ $t->label }}{{ $t->is_default ? ' (default)' : '' }}</option>
                            @endif
                        @endforeach
                    </select>
                    <label class="form-label small text-start d-block">Refund amount</label>
                    <input type="number" step="0.01" min="0.01" class="form-control rounded-3 mb-2" id="sciRefundAmount">
                    <p class="text-muted small mb-3">The customer may be asked to present their card again on the terminal to complete the refund.</p>
                    <button type="button" class="eft-modal-cancel-btn mb-2" style="background: var(--maroon); color: #fff; border-color: var(--maroon);" id="sciRefundConfirmBtn"><i class="bi bi-arrow-counterclockwise me-1"></i>Confirm Refund</button>
                    <button type="button" class="eft-modal-cancel-btn" id="sciRefundCloseBtn">Close</button>
                </div>
                <div id="sciRefundFlowArea" hidden>
                    <div class="eft-modal-amount" id="sciRefundModalAmount">{{ $temple['currency'] ?? '' }} 0.00</div>
                    <div class="eft-modal-status-box pending" id="sciRefundModalStatusBox">
                        <div class="eft-modal-spinner"></div>
                        <i class="bi bi-check-circle-fill eft-modal-status-icon icon-success"></i>
                        <i class="bi bi-x-circle-fill eft-modal-status-icon icon-error"></i>
                        <span class="eft-modal-status-line" id="sciRefundModalStatusLine1">Starting…</span>
                        <span class="eft-modal-status-line" id="sciRefundModalStatusLine2"></span>
                    </div>
                    <div id="sciRefundModalActionFramework" hidden></div>
                    <div class="eft-modal-override" id="sciRefundModalOverride" hidden>
                        <p>We couldn't get a final answer from the terminal. Did the refund go through?</p>
                        <div class="eft-modal-override-actions">
                            <button type="button" class="eft-override-btn eft-override-yes" id="sciRefundModalOverrideYes">Yes, it went through</button>
                            <button type="button" class="eft-override-btn eft-override-no" id="sciRefundModalOverrideNo">No / not sure</button>
                        </div>
                        <button type="button" class="eft-modal-cancel-btn" id="sciRefundModalOverrideKeepWaiting">Keep Waiting</button>
                    </div>
                    <button type="button" class="eft-modal-cancel-btn" id="sciRefundModalCancelBtn">Cancel Refund</button>
                </div>
            </div>
        </div>
    </div>

    {{-- SOFT-COPY RECEIPT VIEWER — mx51 stores the exact printed receipt text on
         sci_transactions.merchant_receipt/customer_receipt once a transaction finalises (see
         CbaSciController::poll()); this just displays whichever copies exist for a given
         transaction, verbatim, rather than reformatting mx51's own text. --}}
    @php
        $sciReceiptMap = $sciTransactions->mapWithKeys(function ($t) {
            $label = ucfirst($t->txn_type) . ' · ' . ($t->result_financial_status ?: $t->status) . ' · ' . ($temple['currency'] ?? '') . ' ' . number_format($t->amount ?? 0, 2) . ' · ' . $t->created_at->format('d M Y, g:i A');
            return [$t->id => ['merchant' => $t->merchant_receipt, 'customer' => $t->customer_receipt, 'label' => $label]];
        })->filter(fn ($r) => $r['merchant'] || $r['customer']);
    @endphp
    <div class="eft-modal-overlay" id="sciReceiptModalOverlay">
        <div class="eft-modal" style="max-width: 400px;">
            <div class="eft-modal-header"><i class="bi bi-receipt me-2"></i>Transaction Receipt</div>
            <div class="eft-modal-body">
                <div class="receipt-meta" id="sciReceiptMeta"></div>
                <div class="receipt-tabs">
                    <button type="button" class="receipt-tab active" data-copy="merchant" id="sciReceiptTabMerchant" onclick="showSciReceiptCopy('merchant')">Merchant Copy</button>
                    <button type="button" class="receipt-tab" data-copy="customer" id="sciReceiptTabCustomer" onclick="showSciReceiptCopy('customer')">Customer Copy</button>
                </div>
                <div class="receipt-paper"><pre id="sciReceiptText"></pre></div>
                <button type="button" class="eft-modal-cancel-btn mb-2" style="background: var(--maroon); color: #fff; border-color: var(--maroon);" onclick="printSciReceipt()"><i class="bi bi-printer me-1"></i>Print</button>
                <button type="button" class="eft-modal-cancel-btn" id="sciReceiptCloseBtn">Close</button>
            </div>
        </div>
    </div>
    @endif

    <!-- EDIT MODALS (devotee + guest) — same fields as the main Manage Donations page -->
    @if($canEditDonation)
        @foreach($rows->where('donation_type', 'devotee') as $row)
        {{-- An EFT Terminal donation can't be edited (see donation-actions.blade.php's own
             docblock), and neither can a completed (Paid) one of any method — no point
             rendering a form the Actions button no longer even links to. --}}
        @continue($row->payment_method === 'EFT Terminal' || $row->payment_status === 'Paid')
        <div class="modal fade" id="editDevoteeDonationModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-4">
                    <form action="{{ route('admin.donations.updateDevotee', $row->id) }}" method="POST">
                        @csrf
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square text-warning me-2"></i>Edit Devotee Donation</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body py-3">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Devotee</label>
                                <input type="text" class="form-control rounded-3" value="{{ $row->display_name }}" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Donation Amount</label>
                                {{-- Partial Pledge Payments: once this pledge has a confirmed payment
                                     (donation_status left Pending), its total is fixed — adjusting it
                                     in place would corrupt the outstanding-balance math downstream.
                                     Still editable for a pure Pledge with no confirmed payment yet. --}}
                                <input type="number" step="0.01" name="amount" class="form-control rounded-3" value="{{ $row->amount }}" required {{ $row->donation_status !== 'Pending' ? 'readonly' : '' }}>
                                @if($row->donation_status !== 'Pending')
                                <p class="text-muted small mt-1 mb-0">Locked — this pledge already has a confirmed payment. Record further payments instead of changing the total.</p>
                                @endif
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Mode</label>
                                    <select name="payment_mode" class="form-select rounded-3">
                                        {{-- Blank only ever pre-selected for a Pledge still awaiting a method —
                                             picking any real option here is required unless Payment Status stays Pledge. --}}
                                        <option value="" {{ $row->payment_method === null ? 'selected' : '' }}>Not selected (Pledge)</option>
                                        @foreach(\App\Services\PaymentMethods::options($row->payment_method, true) as $mode)
                                            <option value="{{ $mode }}" {{ $row->payment_method === $mode ? 'selected' : '' }}>{{ $mode }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Status</label>
                                    <select name="payment_status" class="form-select rounded-3" required>
                                        @foreach(['Paid', 'Pending', 'Partially Paid', 'Pledge', 'Cancelled', 'Failed', 'Refunded'] as $status)
                                            <option value="{{ $status }}" {{ $row->payment_status === $status ? 'selected' : '' }}>{{ $status }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <input type="hidden" name="event_id" value="{{ $event->event_id }}">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Transaction ID</label>
                                <input type="text" name="transaction_id" class="form-control rounded-3" value="{{ $row->transaction_id }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Donation Date</label>
                                <input type="date" name="donation_date" class="form-control rounded-3" value="{{ $row->donation_date }}" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Donation Option / Purpose</label>
                                <input type="text" name="purpose" class="form-control rounded-3" value="{{ $row->purpose }}">
                                @if($options->count())
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    @foreach($options as $opt)
                                    <span class="option-chip" style="background:#faf5eb;border:1px solid #f0ece6;color:#7b6b5a;font-size:.75rem;padding:4px 12px;border-radius:40px;cursor:pointer;" onclick="appendOptionChipEc(this, 'input[name=purpose]')">{{ $opt->label }}</span>
                                    @endforeach
                                </div>
                                @endif
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Details / Remarks</label>
                                <textarea name="remarks" rows="2" class="form-control rounded-3">{{ $row->remarks }}</textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal" style="background:#f0ece6; border:none; color:#1e1e2a;">Cancel</button>
                            <button type="submit" class="btn btn-warning text-white fw-bold rounded-pill px-4" style="background: linear-gradient(135deg, #C89B3C, #A67C2B); border:none;">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endforeach

        @foreach($rows->where('donation_type', 'guest') as $row)
        {{-- Same guard as the devotee edit modals above — see that loop's own comment. --}}
        @continue($row->payment_method === 'EFT Terminal' || $row->payment_status === 'Paid')
        <div class="modal fade" id="editGuestDonationModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-4">
                    <form action="{{ route('admin.donations.updateGuest', $row->id) }}" method="POST">
                        @csrf
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Guest Donation</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body py-3">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Donor Full Name</label>
                                <input type="text" name="donor_name" class="form-control rounded-3" value="{{ $row->donor_name }}" required>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Email</label>
                                    <input type="email" name="email" class="form-control rounded-3" value="{{ $row->email }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Mobile</label>
                                    <input type="text" name="mobile" class="form-control rounded-3" value="{{ $row->mobile }}">
                                </div>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Donation Amount</label>
                                    {{-- See the devotee edit modal's identical note above. --}}
                                    <input type="number" step="0.01" name="amount" class="form-control rounded-3" value="{{ $row->amount }}" required {{ $row->donation_status !== 'Pending' ? 'readonly' : '' }}>
                                    @if($row->donation_status !== 'Pending')
                                    <p class="text-muted small mt-1 mb-0">Locked — already has a confirmed payment.</p>
                                    @endif
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Donation Date</label>
                                    <input type="date" name="donation_date" class="form-control rounded-3" value="{{ $row->donation_date }}" required>
                                </div>
                            </div>
                            <input type="hidden" name="event_id" value="{{ $event->event_id }}">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Purpose</label>
                                <input type="text" name="purpose" class="form-control rounded-3" value="{{ $row->purpose }}" required>
                                @if($options->count())
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    @foreach($options as $opt)
                                    <span class="option-chip" style="background:#faf5eb;border:1px solid #f0ece6;color:#7b6b5a;font-size:.75rem;padding:4px 12px;border-radius:40px;cursor:pointer;" onclick="appendOptionChipEc(this, 'input[name=purpose]')">{{ $opt->label }}</span>
                                    @endforeach
                                </div>
                                @endif
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Details / Dedication</label>
                                <textarea name="purpose_details" rows="2" class="form-control rounded-3">{{ $row->purpose_details }}</textarea>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Method</label>
                                    <select name="payment_method" class="form-select rounded-3">
                                        {{-- Blank only ever pre-selected for a Pledge still awaiting a method —
                                             picking any real option here is required unless Payment Status stays Pledge. --}}
                                        <option value="" {{ $row->payment_method === null ? 'selected' : '' }}>Not selected (Pledge)</option>
                                        @foreach(\App\Services\PaymentMethods::guestOptions($row->payment_method, true) as $method)
                                            <option value="{{ $method }}" {{ $row->payment_method === $method ? 'selected' : '' }}>{{ $method }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Status</label>
                                    <select name="payment_status" class="form-select rounded-3" required>
                                        @foreach(['Paid', 'Pending', 'Partially Paid', 'Pledge', 'Cancelled', 'Failed', 'Refunded'] as $status)
                                            <option value="{{ $status }}" {{ $row->payment_status === $status ? 'selected' : '' }}>{{ $status }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Transaction ID</label>
                                <input type="text" name="transaction_id" class="form-control rounded-3" value="{{ $row->transaction_id }}">
                            </div>
                        </div>
                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal" style="background:#f0ece6; border:none; color:#1e1e2a;">Cancel</button>
                            <button type="submit" class="btn btn-primary text-white fw-bold rounded-pill px-4" style="background: linear-gradient(135deg, #2a6fdb, #548ee8); border:none;">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endforeach
    @endif

    <!-- ADD PAYMENT MODALS (devotee + guest) — Partial Pledge Payments, Phase B. Only
         rendered where the "Add Payment" button in the detail modal actually links to one:
         outstanding balance remaining and the pledge isn't Cancelled. -->
    @if($canEditDonation)
        @foreach($rows->where('donation_type', 'devotee') as $row)
        @continue($row->outstanding_balance <= 0 || $row->donation_status === 'Cancelled')
        <div class="modal fade" id="addPaymentModaldevotee{{ $row->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-4">
                    <form action="{{ route('admin.donations.addPaymentDevotee', $row->id) }}" method="POST">
                        @csrf
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title fw-bold text-dark"><i class="bi bi-plus-circle text-success me-2"></i>Add Payment</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body py-3">
                            <p class="text-muted small">{{ $row->display_name }} — Outstanding: {{ number_format($row->outstanding_balance, 2) }} of {{ number_format($row->amount, 2) }} pledged.</p>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Amount</label>
                                <input type="number" step="0.01" min="0.01" max="{{ $row->outstanding_balance }}" name="amount" class="form-control rounded-3" value="{{ $row->outstanding_balance }}" required>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Method</label>
                                    {{-- EFT Terminal excluded — see addGuestPayment()'s own docblock. --}}
                                    <select name="payment_method" class="form-select rounded-3" required>
                                        @foreach(\App\Services\PaymentMethods::options(null, true, ['EFT Terminal']) as $mode)
                                            <option value="{{ $mode }}">{{ $mode }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Status</label>
                                    <select name="payment_status" class="form-select rounded-3" required>
                                        <option value="Completed" selected>Completed</option>
                                        <option value="Pending">Pending</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Reference (Optional)</label>
                                <input type="text" name="transaction_id" class="form-control rounded-3" placeholder="Transaction / cheque no.">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Notes (Optional)</label>
                                <textarea name="notes" rows="2" class="form-control rounded-3"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal" style="background:#f0ece6; border:none; color:#1e1e2a;">Cancel</button>
                            <button type="submit" class="btn btn-success text-white fw-bold rounded-pill px-4">Record Payment</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endforeach

        @foreach($rows->where('donation_type', 'guest') as $row)
        @continue($row->outstanding_balance <= 0 || $row->donation_status === 'Cancelled')
        <div class="modal fade" id="addPaymentModalguest{{ $row->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-4">
                    <form action="{{ route('admin.donations.addPaymentGuest', $row->id) }}" method="POST">
                        @csrf
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title fw-bold text-dark"><i class="bi bi-plus-circle text-success me-2"></i>Add Payment</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body py-3">
                            <p class="text-muted small">{{ $row->display_name }} — Outstanding: {{ number_format($row->outstanding_balance, 2) }} of {{ number_format($row->amount, 2) }} pledged.</p>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Amount</label>
                                <input type="number" step="0.01" min="0.01" max="{{ $row->outstanding_balance }}" name="amount" class="form-control rounded-3" value="{{ $row->outstanding_balance }}" required>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Method</label>
                                    <select name="payment_method" class="form-select rounded-3" required>
                                        @foreach(\App\Services\PaymentMethods::guestOptions(null, true, ['EFT Terminal']) as $method)
                                            <option value="{{ $method }}">{{ $method }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Status</label>
                                    <select name="payment_status" class="form-select rounded-3" required>
                                        <option value="Completed" selected>Completed</option>
                                        <option value="Pending">Pending</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Reference (Optional)</label>
                                <input type="text" name="transaction_id" class="form-control rounded-3" placeholder="Transaction / cheque no.">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Notes (Optional)</label>
                                <textarea name="notes" rows="2" class="form-control rounded-3"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal" style="background:#f0ece6; border:none; color:#1e1e2a;">Cancel</button>
                            <button type="submit" class="btn btn-success text-white fw-bold rounded-pill px-4">Record Payment</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endforeach
    @endif

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script>
        // Rows open their transaction view on click, but never when the click is on a
        // button, link, form or menu inside the row (Refund, View...), so a row action
        // only ever opens its own popup.
        document.addEventListener('click', function (e) {
            const tr = e.target.closest('tr[data-row-modal]');
            if (!tr || e.target.closest('button, a, input, select, textarea, label, form, .dropdown, .dropdown-menu')) { return; }
            const m = document.getElementById(tr.dataset.rowModal);
            if (m) { bootstrap.Modal.getOrCreateInstance(m).show(); }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || !e.target.matches || !e.target.matches('tr[data-row-modal]')) { return; }
            const m = document.getElementById(e.target.dataset.rowModal);
            if (m) { e.preventDefault(); bootstrap.Modal.getOrCreateInstance(m).show(); }
        });
        // After an action that reloads the page (Confirm received, Cancel, Add payment, Edit,
        // Resend, Add transaction...), come back to the same place: the same Pledges/Payments
        // tab, the same search text and the same scroll position — not the top of Pledges.
        (function () {
            const KEY = 'ecViewState';
            const scrollers = function () {
                return [document.scrollingElement].concat(Array.from(document.querySelectorAll('.app-main, .adm-main, .ec-main, .main-content')));
            };
            window.ecSaveViewState = function () {
                const paymentsBtn = document.getElementById('viewTogglePayments');
                const state = {
                    at: Date.now(),
                    payments: !!(paymentsBtn && paymentsBtn.classList.contains('active')),
                    tickets: !!(document.getElementById('viewToggleTickets') && document.getElementById('viewToggleTickets').classList.contains('active')),
                    search: {},
                    scroll: scrollers().map(function (el) { return el ? el.scrollTop : 0; }),
                };
                ['donationsSearchInput', 'paymentsSearchInput'].forEach(function (id) {
                    const el = document.getElementById(id);
                    if (el && el.value) { state.search[id] = el.value; }
                });
                try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
            };
            document.addEventListener('submit', function (e) {
                const f = e.target;
                if (f && (f.method || '').toLowerCase() === 'post') { window.ecSaveViewState(); }
            }, true);
            window.addEventListener('load', function () {
                let state = null;
                try { state = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (e) {}
                if (!state || Date.now() - state.at > 120000) { return; }
                setTimeout(function () {
                    if (state.payments) { const b = document.getElementById('viewTogglePayments'); if (b) { b.click(); } }
                    if (state.tickets) { const b = document.getElementById('viewToggleTickets'); if (b) { b.click(); } }
                    Object.keys(state.search || {}).forEach(function (id) {
                        const el = document.getElementById(id);
                        if (el) { el.value = state.search[id]; el.dispatchEvent(new Event('input', { bubbles: true })); }
                    });
                    const restoreScroll = function () {
                        const els = scrollers();
                        (state.scroll || []).forEach(function (top, i) { if (els[i] && top) { els[i].scrollTop = top; } });
                    };
                    restoreScroll();
                    setTimeout(restoreScroll, 250); // again once the table has re-filtered/paged
                }, 50);
            });
        })();

        // Move from one popup to another: wait until the first has closed, so two popups
        // (and their dark backdrops) are never on screen together.
        function ecSwitchModal(fromEl, toId) {
            const to = document.getElementById(toId);
            const from = fromEl.closest('.modal');
            const fromInst = from ? bootstrap.Modal.getInstance(from) : null;
            if (!to) { return; }
            if (!fromInst) { bootstrap.Modal.getOrCreateInstance(to).show(); return; }
            from.addEventListener('hidden.bs.modal', function done() {
                from.removeEventListener('hidden.bs.modal', done);
                bootstrap.Modal.getOrCreateInstance(to).show();
            });
            fromInst.hide();
        }
    </script>
    <script>
        function appendOptionChipEc(chipEl, selector) {
            const scope = chipEl.closest('.modal-body') || document;
            const input = scope.querySelector(selector);
            if (!input) { return; }
            const label = chipEl.textContent.trim();
            const existing = input.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
            if (!existing.includes(label)) { existing.push(label); }
            input.value = existing.join(', ');
        }

        // Theme Colours: the <input type="color"> swatch is just a friendlier way to fill in
        // the real text field that actually gets submitted — typing a hex code directly into
        // the text field still works on its own.
        document.querySelectorAll('[data-color-for]').forEach(function (swatch) {
            const textField = document.getElementById(swatch.dataset.colorFor);
            if (!textField) { return; }
            swatch.addEventListener('input', function () { textField.value = swatch.value; });
        });
        const themeEnabledSwitch = document.getElementById('themeEnabledSwitch');
        if (themeEnabledSwitch) {
            themeEnabledSwitch.addEventListener('change', function () {
                document.getElementById('themeColorFields').style.display = this.checked ? '' : 'none';
            });
        }

        // Theme Colours quick presets — named colour sets an admin can switch between later
        // without hunting for hex codes again. Only fills the same four fields the manual
        // colour pickers already write to (still saved by the normal Save Settings submit),
        // so this needs no new backend fields or endpoint of its own.
        const THEME_PRESETS = {
            green: { theme_primary_color: '#c45b2c', theme_accent_color: '#e5ad45', theme_dark_color: '#24382f', theme_body_color: '#fbf8f1' },
            yellow: { theme_primary_color: '#A66A00', theme_accent_color: '#FFC700', theme_dark_color: '#4A2E0A', theme_body_color: '#FFDE59' },
        };
        document.querySelectorAll('.theme-preset-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const preset = THEME_PRESETS[btn.dataset.preset];
                if (!preset) { return; }
                Object.keys(preset).forEach(function (name) {
                    const textField = document.getElementById(name);
                    const swatch = document.querySelector('[data-color-for="' + name + '"]');
                    if (textField) { textField.value = preset[name]; }
                    if (swatch) { swatch.value = preset[name]; }
                });
                if (themeEnabledSwitch && !themeEnabledSwitch.checked) {
                    themeEnabledSwitch.checked = true;
                    document.getElementById('themeColorFields').style.display = '';
                }
                document.querySelectorAll('.theme-preset-btn').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
            });
        });

        // Sidebar / pane switching — sidebar links, the "View All Donations" button, and the
        // "View Pending" button all just switch which console-pane is visible.
        function switchPane(paneId) {
            document.querySelectorAll('[data-pane]').forEach(function (el) {
                el.classList.toggle('active', el.dataset.pane === paneId && el.classList.contains('sidebar-link'));
            });
            document.querySelectorAll('.console-pane').forEach(function (p) { p.classList.toggle('active', p.id === paneId); });
            closeSidebarDrawer();
        }

        // Opening the EFT Terminal Settings pane should always reflect the terminal's REAL
        // pairing state, not whatever was last rendered — a terminal unpaired from the POS's
        // own terminal picker (or any other console) since this page loaded must never still
        // show "Paired" here. Rather than switching to the pane immediately and letting that
        // check run in the background (which briefly showed the stale/wrong state), the pane
        // stays hidden — behind a plain "Checking terminal status…" spinner — until the check
        // has actually finished. window.EftTerminalRegistry is defined by js/eft-terminal-
        // registry.js, which every host of this pane already links.
        function openEftSettingsPane() {
            const overlay = document.getElementById('eftSettingsLoadingOverlay');
            if (overlay) { overlay.classList.add('active'); }
            const reveal = function () {
                if (overlay) { overlay.classList.remove('active'); }
                switchPane('pane-eft-settings');
            };
            if (window.EftTerminalRegistry) {
                window.EftTerminalRegistry.refresh().then(reveal).catch(reveal);
            } else {
                reveal();
            }
        }

        document.querySelectorAll('[data-pane]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                if (this.tagName === 'A') { return; }
                e.preventDefault();
                if (this.dataset.pane === 'pane-eft-settings') { openEftSettingsPane(); return; }
                switchPane(this.dataset.pane);
            });
        });

        // Sidebar drawer for tablet/narrow screens.
        const sidebar = document.getElementById('appSidebar');
        const sidebarBackdrop = document.getElementById('sidebarBackdrop');
        const sidebarToggle = document.getElementById('sidebarToggle');
        function closeSidebarDrawer() { sidebar.classList.remove('open'); sidebarBackdrop.classList.remove('show'); }
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', function () {
                sidebar.classList.toggle('open');
                sidebarBackdrop.classList.toggle('show');
            });
        }
        sidebarBackdrop.addEventListener('click', closeSidebarDrawer);

        // The Settings and Event Coordinators forms are plain full-page POST/redirects (not
        // AJAX), so the client-side "which pane is active" state would otherwise reset back
        // to New Donation after saving. Remember the pane across that one navigation via
        // localStorage.
        document.querySelectorAll('#pane-settings form').forEach(function (form) {
            form.addEventListener('submit', function () {
                try { localStorage.setItem('consoleActivePane', 'pane-settings'); } catch (e) {}
            });
        });
        document.querySelectorAll('#pane-coordinators form').forEach(function (form) {
            form.addEventListener('submit', function () {
                try { localStorage.setItem('consoleActivePane', 'pane-coordinators'); } catch (e) {}
            });
        });
        // Event-delegated (listening on the pane itself, not each individual form) — unlike
        // the other panes below, this one's #eftTerminalsList content gets replaced wholesale
        // via innerHTML after the Add Terminal wizard succeeds (see js/eft-terminal-registry.js
        // refreshTerminalsList()), which would silently drop a listener attached directly to
        // any one form. A 'submit' event bubbles, so this still catches every terminal card's
        // form (rename/set default/remove/pair/unpair) even ones added after that refresh.
        {{-- #pane-eft-settings only renders for $canEditEvent — an entry/pos-level
             coordinator doesn't get it at all, so this must be null-guarded like every
             other getElementById() call here; left unguarded, it threw and silently
             halted the rest of this script block, including the @if($canAddDonation)
             code further down that populates the Add Transaction modal's payment method
             list — the actual cause of that dropdown showing empty for anyone below
             $canEditEvent. --}}
        document.getElementById('pane-eft-settings') && document.getElementById('pane-eft-settings').addEventListener('submit', function (e) {
            if (e.target.tagName === 'FORM') {
                try { localStorage.setItem('consoleActivePane', 'pane-eft-settings'); } catch (err) {}
            }
        });
        document.querySelectorAll('#pane-cash-banking form').forEach(function (form) {
            form.addEventListener('submit', function () {
                try { localStorage.setItem('consoleActivePane', 'pane-cash-banking'); } catch (e) {}
            });
        });
        // All Transactions (Approve/Resend/Check Status/Edit/Delete on a donation row) is the
        // same plain POST/redirect pattern — missing this was exactly what sent an admin back
        // to New Donation after approving a Bank Transfer instead of leaving them on the table
        // they were just working from.
        // The Edit Donation modals live outside #pane-table in the DOM (modals are rendered
        // at the end of the page, not nested in the pane they're opened from), so they need
        // their own selector even though they submit to the exact same table.
        document.querySelectorAll('#pane-table form, [id^="editDevoteeDonationModal"] form, [id^="editGuestDonationModal"] form').forEach(function (form) {
            form.addEventListener('submit', function () {
                try { localStorage.setItem('consoleActivePane', 'pane-table'); } catch (e) {}
            });
        });
        (function restoreActivePane() {
            let savedPane = null;
            try { savedPane = localStorage.getItem('consoleActivePane'); } catch (e) {}
            if (savedPane && document.getElementById(savedPane)) {
                if (savedPane === 'pane-eft-settings') { openEftSettingsPane(); } else { switchPane(savedPane); }
                try { localStorage.removeItem('consoleActivePane'); } catch (e) {}
            }
        })();

        // Dashboard: Donation Trend weekly/monthly toggle — both charts are pre-rendered
        // server-side (see EventConsoleController), this just swaps which one is visible.
        (function () {
            const weeklyBtn = document.getElementById('trendToggleWeekly');
            const monthlyBtn = document.getElementById('trendToggleMonthly');
            const weeklyChart = document.getElementById('trendChartWeekly');
            const monthlyChart = document.getElementById('trendChartMonthly');
            if (!weeklyBtn || !monthlyBtn) { return; }
            weeklyBtn.addEventListener('click', function () {
                weeklyBtn.classList.add('active');
                monthlyBtn.classList.remove('active');
                weeklyChart.style.display = 'flex';
                monthlyChart.style.display = 'none';
            });
            monthlyBtn.addEventListener('click', function () {
                monthlyBtn.classList.add('active');
                weeklyBtn.classList.remove('active');
                monthlyChart.style.display = 'flex';
                weeklyChart.style.display = 'none';
            });
        })();

        // All Transactions: Pledges/Payments view toggle — Partial Pledge Payments, Phase D.
        // Both tables are rendered server-side; this just swaps which one is visible, same
        // pattern as the Donation Trend weekly/monthly toggle just above.
        (function () {
            // Pledges / Payments / Tickets (the last only when the event sells tickets).
            const tabs = [['viewTogglePledges', 'pledgesView'], ['viewTogglePayments', 'paymentsView'], ['viewToggleTickets', 'ticketsView']]
                .map(function (p) { return { btn: document.getElementById(p[0]), view: document.getElementById(p[1]) }; })
                .filter(function (t) { return t.btn && t.view; });
            if (tabs.length < 2) { return; }
            tabs.forEach(function (t) {
                t.btn.addEventListener('click', function () {
                    tabs.forEach(function (o) {
                        o.btn.classList.toggle('active', o === t);
                        o.view.style.display = o === t ? '' : 'none';
                    });
                });
            });
            // Dashboard ticket tiles open All Transactions on the Tickets tab.
            document.querySelectorAll('[data-open-tickets]').forEach(function (el) {
                el.addEventListener('click', function () {
                    setTimeout(function () { const b = document.getElementById('viewToggleTickets'); if (b) { b.click(); } }, 0);
                });
            });
            const tSearch = document.getElementById('ticketsSearchInput');
            if (tSearch) {
                tSearch.addEventListener('input', function () {
                    const q = tSearch.value.trim().toLowerCase();
                    let shown = 0;
                    document.querySelectorAll('#ticketsTable tbody tr[data-search]').forEach(function (tr) {
                        const ok = !q || tr.getAttribute('data-search').indexOf(q) !== -1;
                        tr.style.display = ok ? '' : 'none';
                        if (ok) { shown++; }
                    });
                    const none = document.getElementById('ticketsNoMatchRow');
                    if (none) { none.style.display = shown ? 'none' : ''; }
                    const c = document.getElementById('ticketsFilterCount');
                    if (c) { c.textContent = shown + (shown === 1 ? ' booking' : ' bookings'); }
                });
            }
        })();

        // Payments view: client-side search + multi-select method/status + date filter,
        // same mechanism as the Pledges view's own filter IIFE above (one row per payment
        // instead of per donation — see $allPayments in the Blade above).
        (function () {
            const searchInput = document.getElementById('paymentsSearchInput');
            const dateFrom = document.getElementById('paymentsDateFrom');
            const dateTo = document.getElementById('paymentsDateTo');
            const clearBtn = document.getElementById('paymentsFilterClear');
            const countEl = document.getElementById('paymentsFilterCount');
            const totalEl = document.getElementById('paymentsFilterTotal');
            const noMatchRow = document.getElementById('paymentsNoMatchRow');
            const pillsWrap = document.getElementById('paymentsQuickFilters');
            if (!searchInput) { return; }
            const rows = Array.from(document.querySelectorAll('#paymentsTable tbody tr[data-payment-date]'));
            const pills = pillsWrap ? Array.from(pillsWrap.querySelectorAll('button')) : [];
            const paymentsCurrency = @json($temple['currency'] ?? '');

            const multiGroups = [
                { wrapId: 'paymentsStatusPills', field: 'pstatus' },
                { wrapId: 'paymentsMethodPills', field: 'method' },
            ].map(function (g) {
                const wrap = document.getElementById(g.wrapId);
                const allButtons = wrap ? Array.from(wrap.querySelectorAll('.donations-multi-pill')) : [];
                const allPill = allButtons.find(function (b) { return b.dataset.all; }) || null;
                const buttons = allButtons.filter(function (b) { return !b.dataset.all; });
                const active = new Set(buttons.filter(function (b) { return b.classList.contains('active'); }).map(function (b) { return b.dataset.value; }));
                return { field: g.field, buttons: buttons, allPill: allPill, active: active, defaultActive: new Set(active) };
            }).filter(function (g) { return g.buttons.length; });

            function syncAllPill(g) {
                if (g.allPill) { g.allPill.classList.toggle('active', g.active.size === 0 || g.active.size === g.buttons.length); }
            }
            multiGroups.forEach(syncAllPill);

            function applyFilters() {
                const term = (searchInput.value || '').trim().toLowerCase();
                const from = dateFrom.value || null;
                const to = dateTo.value || null;
                let visible = 0;
                let totalAmount = 0;
                rows.forEach(function (row) {
                    const matchesSearch = !term || row.dataset.search.indexOf(term) !== -1;
                    const matchesGroups = multiGroups.every(function (g) {
                        return g.active.size === 0 || g.active.has(row.dataset[g.field]);
                    });
                    const rowDate = row.dataset.paymentDate;
                    const matchesFrom = !from || rowDate >= from;
                    const matchesTo = !to || rowDate <= to;
                    const show = matchesSearch && matchesGroups && matchesFrom && matchesTo;
                    row.style.display = show ? '' : 'none';
                    if (show) { visible++; totalAmount += parseFloat(row.dataset.amount) || 0; }
                });
                if (noMatchRow) { noMatchRow.style.display = (rows.length && visible === 0) ? '' : 'none'; }
                if (countEl) { countEl.textContent = rows.length ? (visible + ' of ' + rows.length + ' payments shown') : ''; }
                if (totalEl) {
                    totalEl.innerHTML = rows.length
                        ? 'Filtered Total: <span class="amt">' + ((paymentsCurrency === 'AUD' || paymentsCurrency === '') ? '$' : paymentsCurrency + ' ') + totalAmount.toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</span>'
                        : '';
                }
            }

            multiGroups.forEach(function (g) {
                g.buttons.forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const value = btn.dataset.value;
                        if (g.active.has(value)) {
                            g.active.delete(value);
                            btn.classList.remove('active');
                        } else {
                            g.active.add(value);
                            btn.classList.add('active');
                        }
                        syncAllPill(g);
                        applyFilters();
                    });
                });
                if (g.allPill) {
                    g.allPill.addEventListener('click', function () {
                        g.active.clear();
                        g.buttons.forEach(function (b) { b.classList.remove('active'); });
                        syncAllPill(g);
                        applyFilters();
                    });
                }
            });

            function isoDate(d) {
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            }

            function setQuickRange(range) {
                const today = new Date();
                if (range === 'today') {
                    dateFrom.value = isoDate(today);
                    dateTo.value = isoDate(today);
                } else if (range === 'week') {
                    const start = new Date(today);
                    start.setDate(today.getDate() - today.getDay());
                    dateFrom.value = isoDate(start);
                    dateTo.value = isoDate(today);
                } else if (range === 'month') {
                    dateFrom.value = isoDate(new Date(today.getFullYear(), today.getMonth(), 1));
                    dateTo.value = isoDate(today);
                } else if (range === 'last_month') {
                    dateFrom.value = isoDate(new Date(today.getFullYear(), today.getMonth() - 1, 1));
                    dateTo.value = isoDate(new Date(today.getFullYear(), today.getMonth(), 0));
                } else {
                    dateFrom.value = '';
                    dateTo.value = '';
                }
                applyFilters();
            }

            pills.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    pills.forEach(function (b) { b.classList.remove('active'); });
                    btn.classList.add('active');
                    setQuickRange(btn.dataset.range);
                });
            });

            searchInput.addEventListener('input', applyFilters);
            dateFrom.addEventListener('change', applyFilters);
            dateTo.addEventListener('change', applyFilters);
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    searchInput.value = '';
                    dateFrom.value = '';
                    dateTo.value = '';
                    pills.forEach(function (b) { b.classList.remove('active'); });
                    const allTimePill = pills.find(function (b) { return b.dataset.range === 'all'; });
                    if (allTimePill) { allTimePill.classList.add('active'); }
                    multiGroups.forEach(function (g) {
                        g.active = new Set(g.defaultActive);
                        g.buttons.forEach(function (b) { b.classList.toggle('active', g.active.has(b.dataset.value)); });
                        syncAllPill(g);
                    });
                    applyFilters();
                });
            }

            applyFilters();
        })();

        // All Donations: client-side search + multi-select status/payment/settlement +
        // date filter over the already-rendered table (the event's own donation list is a
        // bounded, single-page dataset — no need for a server round-trip). Status and
        // Payment Method are multi-select pill groups (each pill toggles independently,
        // plus an "All" pill that re-selects every value in that group at once); Settlement
        // is a single-value dropdown instead, since viewing one period at a time is the
        // normal case. All three combine via AND with each other and with search/date.
        // Quick date pills just set the two date inputs and re-filter. The visible-rows
        // total is recomputed on every filter change, not just shown once, so it always
        // reflects exactly what's on screen.
        (function () {
            const searchInput = document.getElementById('donationsSearchInput');
            const dateFrom = document.getElementById('donationsDateFrom');
            const dateTo = document.getElementById('donationsDateTo');
            const clearBtn = document.getElementById('donationsFilterClear');
            const countEl = document.getElementById('donationsFilterCount');
            const totalEl = document.getElementById('donationsFilterTotal');
            const noMatchRow = document.getElementById('donationsNoMatchRow');
            const pillsWrap = document.getElementById('donationsQuickFilters');
            const settlementSelect = document.getElementById('donationsSettlementSelect');
            if (!searchInput) { return; }
            const rows = Array.from(document.querySelectorAll('#donationsTable tbody tr[data-donation-date]'));
            const pills = pillsWrap ? Array.from(pillsWrap.querySelectorAll('button')) : [];
            const donationsCurrency = @json($temple['currency'] ?? '');

            // One Set per multi-select group, keyed by the group's own dataset field name.
            // Each group's "All" pill isn't itself a filterable value — clicking it just
            // re-activates every real pill in that group; its own active/inactive look is
            // then kept in sync (on exactly when nothing else in the group is excluded).
            const multiGroups = [
                { wrapId: 'donationsStatusPills', field: 'status' },
                { wrapId: 'donationsPaymentPills', field: 'payment' },
                { wrapId: 'donationsPledgeStatusPills', field: 'pledgeStatus' },
            ].map(function (g) {
                const wrap = document.getElementById(g.wrapId);
                const allButtons = wrap ? Array.from(wrap.querySelectorAll('.donations-multi-pill')) : [];
                const allPill = allButtons.find(function (b) { return b.dataset.all; }) || null;
                const buttons = allButtons.filter(function (b) { return !b.dataset.all; });
                const active = new Set(buttons.filter(function (b) { return b.classList.contains('active'); }).map(function (b) { return b.dataset.value; }));
                // Snapshot of each group's OWN starting state — Status defaults to Paid +
                // Pending active, Payment Method defaults to nothing (All alone) — so Clear
                // can restore each group correctly without hardcoding which default belongs
                // to which group.
                return { field: g.field, buttons: buttons, allPill: allPill, active: active, defaultActive: new Set(active) };
            }).filter(function (g) { return g.buttons.length; });

            function syncAllPill(g) {
                // Either "nothing excluded" (empty — the default, and what clicking All now
                // resets to) or "everything individually picked" reads as All being active —
                // both show every row, via applyFilters()'s own size === 0 shortcut below.
                if (g.allPill) { g.allPill.classList.toggle('active', g.active.size === 0 || g.active.size === g.buttons.length); }
            }
            multiGroups.forEach(syncAllPill);

            function applyFilters() {
                const term = (searchInput.value || '').trim().toLowerCase();
                const from = dateFrom.value || null;
                const to = dateTo.value || null;
                const settlementValue = settlementSelect ? settlementSelect.value : '';
                let visible = 0;
                let totalAmount = 0;
                rows.forEach(function (row) {
                    const matchesSearch = !term || row.dataset.search.indexOf(term) !== -1;
                    const matchesGroups = multiGroups.every(function (g) {
                        return g.active.size === 0 || g.active.has(row.dataset[g.field]);
                    });
                    const matchesSettlement = !settlementValue || row.dataset.settlement === settlementValue;
                    const rowDate = row.dataset.donationDate;
                    const matchesFrom = !from || rowDate >= from;
                    const matchesTo = !to || rowDate <= to;
                    const show = matchesSearch && matchesGroups && matchesSettlement && matchesFrom && matchesTo;
                    row.style.display = show ? '' : 'none';
                    if (show) { visible++; totalAmount += parseFloat(row.dataset.amount) || 0; }
                });
                if (noMatchRow) { noMatchRow.style.display = (rows.length && visible === 0) ? '' : 'none'; }
                if (countEl) { countEl.textContent = rows.length ? (visible + ' of ' + rows.length + ' donations shown') : ''; }
                if (totalEl) {
                    totalEl.innerHTML = rows.length
                        ? 'Filtered Total: <span class="amt">' + ((donationsCurrency === 'AUD' || donationsCurrency === '') ? '$' : donationsCurrency + ' ') + totalAmount.toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</span>'
                        : '';
                }
            }

            multiGroups.forEach(function (g) {
                g.buttons.forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const value = btn.dataset.value;
                        if (g.active.has(value)) {
                            g.active.delete(value);
                            btn.classList.remove('active');
                        } else {
                            g.active.add(value);
                            btn.classList.add('active');
                        }
                        syncAllPill(g);
                        applyFilters();
                    });
                });
                if (g.allPill) {
                    g.allPill.addEventListener('click', function () {
                        // Clears to "nothing excluded" rather than individually re-selecting
                        // every current pill — matches the default state, and (unlike a full
                        // set) stays correct even if a pill the Blade side doesn't yet know
                        // about ever shows up in the data.
                        g.active.clear();
                        g.buttons.forEach(function (b) { b.classList.remove('active'); });
                        syncAllPill(g);
                        applyFilters();
                    });
                }
            });
            if (settlementSelect) { settlementSelect.addEventListener('change', applyFilters); }

            function isoDate(d) {
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            }

            function setQuickRange(range) {
                const today = new Date();
                if (range === 'today') {
                    dateFrom.value = isoDate(today);
                    dateTo.value = isoDate(today);
                } else if (range === 'week') {
                    const start = new Date(today);
                    start.setDate(today.getDate() - today.getDay());
                    dateFrom.value = isoDate(start);
                    dateTo.value = isoDate(today);
                } else if (range === 'month') {
                    dateFrom.value = isoDate(new Date(today.getFullYear(), today.getMonth(), 1));
                    dateTo.value = isoDate(today);
                } else if (range === 'last_month') {
                    dateFrom.value = isoDate(new Date(today.getFullYear(), today.getMonth() - 1, 1));
                    dateTo.value = isoDate(new Date(today.getFullYear(), today.getMonth(), 0));
                } else {
                    dateFrom.value = '';
                    dateTo.value = '';
                }
                applyFilters();
            }

            pills.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    pills.forEach(function (b) { b.classList.remove('active'); });
                    btn.classList.add('active');
                    setQuickRange(btn.dataset.range);
                });
            });
            searchInput.addEventListener('input', applyFilters);
            [dateFrom, dateTo].forEach(function (el) {
                el.addEventListener('change', function () {
                    pills.forEach(function (b) { b.classList.remove('active'); });
                    applyFilters();
                });
            });
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    searchInput.value = '';
                    // Restores each group's OWN starting state (its defaultActive snapshot
                    // from page load) rather than selecting every pill uniformly — that used
                    // to put Payment Method back into "every method individually lit" even
                    // though the group's actual default (and what clicking its own All pill
                    // does) is "nothing selected, All alone active". Status keeps its
                    // different default (Paid + Pending) the same way.
                    multiGroups.forEach(function (g) {
                        g.active = new Set(g.defaultActive);
                        g.buttons.forEach(function (b) { b.classList.toggle('active', g.active.has(b.dataset.value)); });
                        syncAllPill(g);
                    });
                    if (settlementSelect) { settlementSelect.value = ''; }
                    // Only All Time stays lit — the period picked before (This Month etc.)
                    // used to stay highlighted alongside it.
                    pills.forEach(function (b) { b.classList.remove('active'); });
                    const allPill = pillsWrap.querySelector('[data-range="all"]');
                    if (allPill) { allPill.classList.add('active'); }
                    setQuickRange('all');
                });
            }
            applyFilters();
        })();

        // All Donations: click a column header to sort by it (toggles ascending/descending
        // on repeat clicks) — a plain DOM re-append of the row elements in the new order,
        // so it composes cleanly with the filter above (hidden rows just move along with
        // everything else; visibility is untouched by sorting).
        //
        // The table is built server-side as two separate blocks — every normal donation row,
        // THEN every "orphan" EFT row (declined/cancelled purchases, and refunds, which have
        // no donation of their own) — so with no sort ever applied, a newly declined or
        // cancelled transaction physically sits after all 70+ real donations in the DOM,
        // effectively invisible without scrolling all the way down. Defaulting to Date,
        // descending, on load (the exact same sort a header click performs) interleaves both
        // blocks into one real chronological order, so the most recent activity of ANY kind
        // — approved, declined, cancelled, refunded — is always what's on top.
        (function () {
            const table = document.getElementById('donationsTable');
            if (!table) { return; }
            const tbody = table.querySelector('tbody');
            const headers = Array.from(table.querySelectorAll('th.sortable'));
            const noMatchRow = document.getElementById('donationsNoMatchRow');
            let sortDir = 1;
            let sortKey = null;

            function applySort(key, dir) {
                sortDir = dir;
                sortKey = key;
                const th = headers.find(function (h) { return h.dataset.sort === key; });
                headers.forEach(function (h) { h.classList.remove('sort-asc', 'sort-desc'); h.querySelector('.sort-icon').className = 'bi bi-arrow-down-up sort-icon'; });
                if (th) {
                    th.classList.add(sortDir === 1 ? 'sort-asc' : 'sort-desc');
                    th.querySelector('.sort-icon').className = 'bi ' + (sortDir === 1 ? 'bi-caret-up-fill' : 'bi-caret-down-fill') + ' sort-icon';
                }

                const rows = Array.from(tbody.querySelectorAll('tr[data-donation-date]'));
                const isNumeric = key === 'amount';
                rows.sort(function (a, b) {
                    if (isNumeric) {
                        return (parseFloat(a.dataset[key]) - parseFloat(b.dataset[key])) * sortDir;
                    }
                    return (a.dataset[key] || '').localeCompare(b.dataset[key] || '') * sortDir;
                });
                rows.forEach(function (row) { tbody.appendChild(row); });
                if (noMatchRow) { tbody.appendChild(noMatchRow); }
            }

            headers.forEach(function (th) {
                th.addEventListener('click', function () {
                    const key = th.dataset.sort;
                    applySort(key, (sortKey === key) ? -sortDir : 1);
                });
            });

            applySort('timestamp', -1);
        })();

        // Live clock in the topbar.
        function tickClock() {
            const now = new Date();
            const dateEl = document.getElementById('clockDate');
            const timeEl = document.getElementById('clockTime');
            if (dateEl) { dateEl.textContent = now.toLocaleDateString(undefined, { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }); }
            if (timeEl) { timeEl.textContent = now.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }); }
        }
        tickClock();
        setInterval(tickClock, 30000);

        // Fullscreen — only the explicit topbar button triggers it; no tap-anywhere fallback.
        function goFullscreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(function () {});
            }
        }
        document.getElementById('fullscreenBtn').addEventListener('click', function () {
            if (!document.fullscreenElement) { goFullscreen(); } else { document.exitFullscreen(); }
        });

        // Settings: show the per-event payment-method checkboxes only when overriding the
        // global defaults.
        const useGlobalMethodsCheckbox = document.getElementById('settingsUseGlobalMethods');
        const paymentMethodsList = document.getElementById('settingsPaymentMethodsList');
        if (useGlobalMethodsCheckbox && paymentMethodsList) {
            useGlobalMethodsCheckbox.addEventListener('change', function () {
                paymentMethodsList.style.display = this.checked ? 'none' : 'block';
            });
        }

        // Settings category navigation — same sidebar-nav + categorized-panel pattern as
        // admin/settings.
        (function () {
            const navLinks = document.querySelectorAll('.settings-nav-link');
            const panels = document.querySelectorAll('.settings-panel');
            navLinks.forEach(function (link) {
                link.addEventListener('click', function () {
                    navLinks.forEach(function (l) { l.classList.remove('active'); });
                    panels.forEach(function (p) { p.classList.remove('active'); });
                    this.classList.add('active');
                    const target = document.querySelector('[data-panel-content="' + this.dataset.panel + '"]');
                    if (target) { target.classList.add('active'); }
                });
            });
        })();

        @if($canAddDonation)
        const DEVOTEES = @json($devotees);
        const EVENT_OPTIONS = @json($eventOptionsForJs);
        const ENABLED_PAYMENT_METHODS = @json($effectivePaymentMethods);
        const CSRF_TOKEN = @json(csrf_token());
        const STORE_DEVOTEE_URL = @json(route('admin.events.portal.storeDevotee', $event->event_id));
        const STORE_GUEST_URL = @json(route('admin.events.portal.storeGuest', $event->event_id));
        const EVENT_ID = {{ $event->event_id }};
        const QUICK_AMOUNTS = [101, 501, 1001, 2001];
        const REQUIRE_EMAIL = @json((bool) $event->require_donor_email);
        const REQUIRE_MOBILE = @json((bool) $event->require_donor_mobile);
        const CURRENCY_CODE = @json($temple['currency'] ?? '');
        const EFT_CHARGE_STATUS_URL_BASE = @json(url('/admin/eft/charge/status'));
        const EFT_CHARGE_CANCEL_URL_BASE = @json(url('/admin/eft/charge/cancel'));
        const EFT_REFUND_URL_BASE = @json(url('/admin/events/' . $event->event_id . '/eft/refund'));

        let qeMode = 'guest';
        const toggleDevoteeBtn = document.getElementById('qeToggleDevotee');
        const toggleGuestBtn = document.getElementById('qeToggleGuest');
        const devoteeFields = document.getElementById('qeDevoteeFields');
        const guestFields = document.getElementById('qeGuestFields');

        toggleDevoteeBtn.addEventListener('click', function () {
            qeMode = 'devotee';
            toggleDevoteeBtn.classList.add('active');
            toggleGuestBtn.classList.remove('active');
            devoteeFields.style.display = '';
            guestFields.style.display = 'none';
        });
        toggleGuestBtn.addEventListener('click', function () {
            qeMode = 'guest';
            toggleGuestBtn.classList.add('active');
            toggleDevoteeBtn.classList.remove('active');
            guestFields.style.display = '';
            devoteeFields.style.display = 'none';
        });

        // Payment method select, respecting the configured enabled list — minus EFT
        // Terminal even if an admin has it enabled for this event's payment methods
        // elsewhere: a real terminal charge needs the POS page's own pairing/polling flow,
        // not this quick-entry modal, so it's never offered as a choice here.
        const paymentSelect = document.getElementById('qePaymentMethod');
        const quickEntryPaymentMethods = ENABLED_PAYMENT_METHODS.filter(function (m) { return m !== 'EFT Terminal'; });
        (quickEntryPaymentMethods.length ? quickEntryPaymentMethods : ['Cash']).forEach(function (m) {
            const opt = document.createElement('option');
            opt.value = m === 'Bank Transfer' ? 'Bank Transfer' : m;
            opt.textContent = m;
            paymentSelect.appendChild(opt);
        });
        // Always offered here regardless of the event's own configured payment methods —
        // this isn't a donor-facing payment choice, it's a portal-only way to record a card
        // payment that was physically taken on the terminal but never driven through this
        // app's own EFT Terminal charge flow (so there's no gateway ledger row for it), e.g.
        // recovering a transaction the operator completed manually.
        const eftManualOpt = document.createElement('option');
        eftManualOpt.value = 'EFT Manual';
        eftManualOpt.textContent = 'EFT Manual';
        paymentSelect.appendChild(eftManualOpt);

        // Devotee search combobox — client-side filter over a pre-loaded array.
        const devoteeSearch = document.getElementById('qeDevoteeSearch');
        const devoteeResults = document.getElementById('qeDevoteeResults');
        const devoteeIdInput = document.getElementById('qeDevoteeId');

        devoteeSearch.addEventListener('input', function () {
            devoteeIdInput.value = '';
            const q = this.value.trim().toLowerCase();
            if (q.length < 2) { devoteeResults.classList.remove('show'); return; }
            const matches = DEVOTEES.filter(function (d) {
                return (d.name && d.name.toLowerCase().includes(q))
                    || (d.email && d.email.toLowerCase().includes(q))
                    || (d.mobile && d.mobile.toLowerCase().includes(q));
            }).slice(0, 15);
            if (!matches.length) { devoteeResults.classList.remove('show'); return; }
            devoteeResults.innerHTML = matches.map(function (d) {
                return '<div class="devotee-combobox-item" data-id="' + d.devotee_id + '" data-name="' + escapeHtmlQe(d.name) + '">'
                    + '<div class="fw-semibold">' + escapeHtmlQe(d.name) + '</div>'
                    + '<div class="text-muted small">' + escapeHtmlQe(d.email || '') + (d.mobile ? ' · ' + escapeHtmlQe(d.mobile) : '') + '</div></div>';
            }).join('');
            devoteeResults.classList.add('show');
        });
        devoteeResults.addEventListener('click', function (e) {
            const item = e.target.closest('.devotee-combobox-item');
            if (!item) { return; }
            devoteeIdInput.value = item.dataset.id;
            devoteeSearch.value = item.dataset.name;
            devoteeResults.classList.remove('show');
        });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.devotee-combobox-wrap')) { devoteeResults.classList.remove('show'); }
        });

        function escapeHtmlQe(str) {
            const div = document.createElement('div');
            div.textContent = str || '';
            return div.innerHTML;
        }

        // Amount fields use type="text" + inputmode="decimal" rather than type="number" — a
        // plain type="number" input silently reports an empty .value (not the text visible
        // on screen) whenever the browser's own numeric grammar rejects what was typed, which
        // is exactly what could produce "Enter a valid amount" even though a number was
        // clearly entered. Sanitizing on input (digits + at most one decimal point) keeps the
        // same numeric-only behaviour without that failure mode.
        function sanitizeDecimalInputQe(el) {
            let v = el.value.replace(/[^0-9.]/g, '');
            const firstDot = v.indexOf('.');
            if (firstDot !== -1) {
                v = v.slice(0, firstDot + 1) + v.slice(firstDot + 1).replace(/\./g, '');
            }
            el.value = v;
        }
        function bindDecimalSanitizerQe(el) {
            el.addEventListener('input', function () { sanitizeDecimalInputQe(el); });
        }

        const amountInput = document.getElementById('qeAmount');
        const quickAmountsRow = document.getElementById('qeQuickAmounts');
        const tiersWrap = document.getElementById('qeTiersWrap');
        const simpleAmountWrap = document.getElementById('qeSimpleAmountWrap');
        const tiersContainer = document.getElementById('qeTiers');
        const tierTotalDisplay = document.getElementById('qeTierTotal');
        let selections = [];
        let purposeValue = 'Event Donation';

        if (EVENT_OPTIONS.length) {
            // Event has configured donation types — a multi-select checkbox list (same
            // pattern as admin/manage-donations), summing into a computed Total.
            tiersWrap.style.display = 'block';
            simpleAmountWrap.style.display = 'none';

            // A single option has nothing to pick between — auto-select it with no checkbox
            // to click, rather than making the user check the one and only box.
            const singleOption = EVENT_OPTIONS.length === 1;

            let html = '';
            EVENT_OPTIONS.forEach(function (opt, idx) {
                const hasAmount = opt.amount !== null;
                html += '<div class="donation-tier-option' + (singleOption ? ' single-option selected' : '') + '" data-idx="' + idx + '">'
                    + '<label><input type="checkbox" class="tier-cb" data-idx="' + idx + '"' + (singleOption ? ' checked' : '') + '>'
                    + '<span><strong>' + escapeHtmlQe(opt.label) + '</strong><br><span class="text-muted small">'
                    + (hasAmount ? (CURRENCY_CODE + ' ' + opt.amount.toFixed(2) + (opt.allow_quantity ? ' each' : '')) : 'Any amount')
                    + '</span></span></label>'
                    + (opt.allow_quantity ? '<input type="number" min="1" value="1" class="tier-qty" style="' + (singleOption ? '' : 'display:none;') + '">' : '')
                    + (!hasAmount ? '<div class="d-flex flex-column"><input type="text" inputmode="decimal" placeholder="Amount" class="tier-free">'
                        + '<div class="tier-free-quick-amounts"></div></div>' : '')
                    + '</div>';
            });
            tiersContainer.innerHTML = html;
            tiersContainer.querySelectorAll('.tier-free').forEach(bindDecimalSanitizerQe);

            // Quick-amount mini chips for each free-amount tier.
            tiersContainer.querySelectorAll('.donation-tier-option').forEach(function (row) {
                const quickWrap = row.querySelector('.tier-free-quick-amounts');
                if (!quickWrap) { return; }
                const freeInput = row.querySelector('.tier-free');
                const cb = row.querySelector('.tier-cb');
                QUICK_AMOUNTS.forEach(function (amt) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'quick-amount-btn';
                    b.textContent = '$' + amt.toLocaleString();
                    b.addEventListener('click', function () {
                        cb.checked = true;
                        freeInput.value = amt.toFixed(2);
                        freeInput.dispatchEvent(new Event('input', { bubbles: true }));
                    });
                    quickWrap.appendChild(b);
                });
            });

            function recalcTiers() {
                let total = 0;
                const labels = [];
                selections = [];
                tiersContainer.querySelectorAll('.donation-tier-option').forEach(function (row) {
                    const idx = row.dataset.idx;
                    const cb = row.querySelector('.tier-cb');
                    const qtyInput = row.querySelector('.tier-qty');
                    const freeInput = row.querySelector('.tier-free');
                    if (qtyInput) { qtyInput.style.display = cb.checked ? 'inline-block' : 'none'; }
                    row.classList.toggle('selected', cb.checked);
                    if (!cb.checked) { return; }
                    const opt = EVENT_OPTIONS[idx];
                    let label = opt.label;
                    let qty = null;
                    let amount = 0;
                    if (opt.amount !== null) {
                        qty = (qtyInput && opt.allow_quantity) ? (parseInt(qtyInput.value, 10) || 1) : 1;
                        amount = opt.amount * qty;
                        if (opt.allow_quantity && qty > 1) { label += ' (x' + qty + ')'; }
                    } else {
                        amount = freeInput ? (parseFloat(freeInput.value) || 0) : 0;
                    }
                    if (amount > 0) {
                        total += amount;
                        labels.push(label);
                        selections.push({ option_id: opt.id, label: label, quantity: qty, amount: amount });
                    }
                });
                amountInput.value = total > 0 ? total.toFixed(2) : '';
                tierTotalDisplay.textContent = CURRENCY_CODE + ' ' + total.toFixed(2);
                purposeValue = labels.length ? labels.join(', ').substring(0, 250) : 'Event Donation';
            }

            tiersContainer.addEventListener('change', recalcTiers);
            tiersContainer.addEventListener('input', recalcTiers);
            if (singleOption) { recalcTiers(); }
        } else {
            // No donation types configured for this event — a plain, compact amount field
            // with quick-amount presets; typing directly into the field covers any custom
            // value, so there's no separate "Custom Amount" control.
            tiersWrap.style.display = 'none';
            simpleAmountWrap.style.display = 'block';
            bindDecimalSanitizerQe(amountInput);

            QUICK_AMOUNTS.forEach(function (amt) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'quick-amount-btn';
                btn.textContent = '$' + amt.toLocaleString();
                btn.addEventListener('click', function () {
                    amountInput.value = amt.toFixed(2);
                    amountInput.dispatchEvent(new Event('input'));
                    quickAmountsRow.querySelectorAll('.quick-amount-btn').forEach(function (b) { b.classList.remove('active'); });
                    btn.classList.add('active');
                });
                quickAmountsRow.appendChild(btn);
            });
            amountInput.addEventListener('input', function () {
                quickAmountsRow.querySelectorAll('.quick-amount-btn').forEach(function (b) {
                    b.classList.toggle('active', parseFloat(b.textContent.replace(/[^0-9.]/g, '')) === parseFloat(amountInput.value));
                });
            });
            purposeValue = 'Event Donation';
        }

        function showToast(message, isError) {
            const toast = document.getElementById('qeToast');
            toast.textContent = message;
            toast.classList.toggle('error', !!isError);
            toast.style.display = 'block';
            setTimeout(function () { toast.style.display = 'none'; }, 2500);
        }

        const donationDateInput = document.getElementById('qeDonationDate');
        const donationDateDevoteeInput = document.getElementById('qeDonationDateDevotee');
        const paymentStatusSelect = document.getElementById('qePaymentStatus');
        const paymentMethodRow = document.getElementById('qePaymentMethodRow');
        const pledgeHint = document.getElementById('qePledgeHint');

        // Payment: one list of ways to pay plus "Pledge — pay later" (same idea as the
        // counter). Picking a method shows "Money received?"; picking Pledge hides it.
        const methodList = document.getElementById('qeMethodList');
        const receivedWrap = document.getElementById('qeReceived');
        const saveLabel = document.getElementById('qeSaveLabel');
        const QE_METHOD_ICONS = { 'Cash': 'bi-cash-coin', 'Bank Transfer': 'bi-bank', 'Cheque': 'bi-card-text', 'Stripe': 'bi-credit-card', 'EFT Manual': 'bi-credit-card-2-front' };
        let qeMethod = null;
        function qeAddMethodTile(value, label, icon, extraClass) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'qe-method' + (extraClass ? ' ' + extraClass : '');
            b.dataset.value = value;
            b.setAttribute('role', 'radio');
            b.innerHTML = '<i class="bi ' + icon + '"></i><span>' + label + '</span>';
            b.addEventListener('click', function () { selectQeMethod(value); });
            methodList.appendChild(b);
        }
        Array.from(paymentSelect.options).forEach(function (o) {
            qeAddMethodTile(o.value, o.textContent, QE_METHOD_ICONS[o.value] || 'bi-wallet2');
        });
        qeAddMethodTile('__pledge', 'Pledge <small>pay later</small>', 'bi-journal-bookmark', 'qe-method-pledge');

        function setQeStatus(status) {
            paymentStatusSelect.value = status;
            receivedWrap.querySelectorAll('button').forEach(function (b) { b.classList.toggle('active', b.dataset.status === status); });
            syncPledgeVisibility();
        }
        function selectQeMethod(value) {
            qeMethod = value;
            methodList.querySelectorAll('.qe-method').forEach(function (b) {
                const on = b.dataset.value === value;
                b.classList.toggle('active', on);
                b.setAttribute('aria-checked', on ? 'true' : 'false');
            });
            if (value === '__pledge') { setQeStatus('Pledge'); return; }
            paymentSelect.value = value;
            // Only a bank transfer can be waiting on confirmation (defaults to that; staff
            // can mark it received). Every other method is money in hand: saved as received.
            const isBank = value === 'Bank Transfer';
            document.getElementById('qeReceivedField').hidden = !isBank;
            setQeStatus(isBank ? 'Pending' : 'Paid');
        }
        receivedWrap.querySelectorAll('button').forEach(function (b) {
            b.addEventListener('click', function () { setQeStatus(b.dataset.status); });
        });

        function syncPledgeVisibility() {
            const isPledge = paymentStatusSelect.value === 'Pledge';
            paymentMethodRow.style.display = isPledge ? 'none' : '';
            pledgeHint.style.display = isPledge ? '' : 'none';
            if (saveLabel) {
                saveLabel.textContent = isPledge ? 'Record pledge'
                    : (paymentStatusSelect.value === 'Paid' ? 'Save as received' : 'Save as awaiting payment');
            }
        }

        function resetQuickEntry() {
            devoteeSearch.value = '';
            devoteeIdInput.value = '';
            document.getElementById('qeGuestName').value = '';
            document.getElementById('qeGuestEmail').value = '';
            document.getElementById('qeGuestMobile').value = '';
            document.getElementById('qeTransactionId').value = '';
            document.getElementById('qeDetails').value = '';
            amountInput.value = '';
            quickAmountsRow.querySelectorAll('.quick-amount-btn').forEach(function (b) { b.classList.remove('active'); });
            if (tiersContainer) {
                // A single-option row has no checkbox to click — it stays permanently
                // selected across a reset, same as it starts out.
                tiersContainer.querySelectorAll('.tier-cb').forEach(function (cb) {
                    if (!cb.closest('.donation-tier-option').classList.contains('single-option')) { cb.checked = false; }
                });
                tiersContainer.querySelectorAll('.tier-free').forEach(function (i) { i.value = ''; });
                tiersContainer.querySelectorAll('.donation-tier-option').forEach(function (row) {
                    if (!row.classList.contains('single-option')) { row.classList.remove('selected'); }
                });
                if (tierTotalDisplay) { tierTotalDisplay.textContent = CURRENCY_CODE + ' 0.00'; }
            }
            const today = new Date().toISOString().slice(0, 10);
            donationDateInput.value = today;
            donationDateDevoteeInput.value = today;
            selectQeMethod(paymentSelect.options.length ? paymentSelect.options[0].value : '__pledge');
            selections = [];
            purposeValue = 'Event Donation';
        }
        resetQuickEntry();
        document.getElementById('qeResetBtn').addEventListener('click', resetQuickEntry);

        document.getElementById('qeSaveBtn').addEventListener('click', function () {
            const amount = parseFloat((amountInput.value || '').trim());
            if (!amount || amount <= 0) { showToast('Enter a valid amount.', true); return; }

            const btn = this;
            btn.disabled = true;

            const body = new URLSearchParams();
            body.set('event_id', EVENT_ID);
            body.set('amount', amount.toFixed(2));
            body.set('transaction_id', document.getElementById('qeTransactionId').value);
            body.set('selections_json', JSON.stringify(selections));
            body.set('payment_status', paymentStatusSelect.value);
            const isPledge = paymentStatusSelect.value === 'Pledge';

            let url;
            if (qeMode === 'devotee') {
                if (!devoteeIdInput.value) { showToast('Search and select a devotee first.', true); btn.disabled = false; return; }
                url = STORE_DEVOTEE_URL;
                body.set('devotee_id', devoteeIdInput.value);
                body.set('donation_date', donationDateDevoteeInput.value || new Date().toISOString().slice(0, 10));
                // Devotee donations only accept Cash/Bank Transfer/Cheque — not sent at
                // all for a pledge, since no method has been chosen yet.
                if (!isPledge) { body.set('payment_mode', paymentSelect.value); }
                body.set('purpose', purposeValue);
                body.set('remarks', document.getElementById('qeDetails').value);
            } else {
                const name = document.getElementById('qeGuestName').value.trim();
                if (!name) { showToast('Enter the donor name.', true); btn.disabled = false; return; }
                const guestEmail = document.getElementById('qeGuestEmail').value.trim();
                if (REQUIRE_EMAIL && !guestEmail) { showToast('Enter the donor email.', true); btn.disabled = false; return; }
                const guestMobile = document.getElementById('qeGuestMobile').value.trim();
                if (REQUIRE_MOBILE && !guestMobile) { showToast('Enter the donor mobile number.', true); btn.disabled = false; return; }
                url = STORE_GUEST_URL;
                body.set('donor_name', name);
                body.set('donation_date', donationDateInput.value || new Date().toISOString().slice(0, 10));
                body.set('email', guestEmail);
                body.set('mobile', guestMobile);
                // Guest donations only accept Cash/Bank — translate the shared payment
                // method list's "Bank Transfer" label to the value this route actually
                // accepts. Not sent at all for a pledge, since no method has been chosen yet.
                if (!isPledge) {
                    body.set('payment_method', paymentSelect.value === 'Bank Transfer' ? 'Bank' : paymentSelect.value);
                }
                body.set('purpose', purposeValue);
                body.set('purpose_details', document.getElementById('qeDetails').value);
            }

            fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            })
                .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
                .then(function (result) {
                    btn.disabled = false;
                    if (result.status >= 200 && result.status < 300 && result.data.success) {
                        showToast(result.data.message || 'Saved.');
                        resetQuickEntry();
                        // Reload so the new transaction (and the summary/insights tiles
                        // above it) show up immediately in the table this was opened
                        // from — same reasoning as the Refresh button nearby.
                        try { localStorage.setItem('consoleActivePane', 'pane-table'); } catch (e) {}
                        if (window.ecSaveViewState) { window.ecSaveViewState(); }
                        setTimeout(function () { location.reload(); }, 900);
                    } else {
                        showToast(result.data.message || 'Failed to save.', true);
                    }
                })
                .catch(function () {
                    btn.disabled = false;
                    showToast('Network error — please try again.', true);
                });
        });

        @endif

        @if($canEditDonation)
        const tdToast = function (msg, isError) { if (typeof showToast === 'function') { showToast(msg, isError); } else if (isError) { alert(msg); } };
        // Transaction view → Edit donor: saved in the background, then the popup closes and
        // that donation's row is updated in place (no reload, so the table keeps its order).
        document.querySelectorAll('.td-donor-form').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                const btn = form.querySelector('[type=submit]');
                btn.disabled = true;
                fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })
                    .then(function (res) { return res.json().then(function (d) { return { ok: res.ok, d: d }; }); })
                    .then(function (r) {
                        btn.disabled = false;
                        if (!r.ok || !r.d.success) {
                            const err = r.d.errors ? Object.values(r.d.errors)[0][0] : (r.d.message || 'Could not save.');
                            tdToast(err, true);
                            return;
                        }
                        const esc = function (v) { const el = document.createElement('div'); el.textContent = v || ''; return el.innerHTML; };
                        const section = form.closest('.td-donor');
                        const modal = form.closest('.modal');
                        const vals = section.querySelectorAll('.td-donor-view dd');
                        vals[0].textContent = r.d.donor_name;
                        vals[1].textContent = r.d.email || '—';
                        vals[2].textContent = r.d.mobile || '—';
                        const title = modal.querySelector('.td-who .modal-title');
                        if (title) { title.textContent = r.d.donor_name; }
                        const parts = r.d.donor_name.trim().split(/\s+/);
                        const av = modal.querySelector('.td-avatar');
                        if (av) { av.textContent = ((parts[0] || '?').charAt(0) + (parts.length > 1 ? parts[parts.length - 1].charAt(0) : '')).toUpperCase(); }
                        section.classList.remove('editing');
                        // The table row(s) that open this popup.
                        document.querySelectorAll('tr[data-row-modal="' + modal.id + '"]').forEach(function (tr) {
                            const cell = tr.querySelector('.col-contact');
                            if (cell) {
                                cell.innerHTML = '<span class="ec-cell-main">' + esc(r.d.donor_name) + '</span>'
                                    + (r.d.mobile ? '<span class="ec-cell-sub">' + esc(r.d.mobile) + '</span>' : '')
                                    + (r.d.email ? '<span class="ec-cell-sub contact-email" title="' + esc(r.d.email) + '">' + esc(r.d.email) + '</span>' : '');
                            }
                            tr.dataset.name = r.d.donor_name.toLowerCase();
                            tr.dataset.search = (r.d.donor_name + ' ' + (r.d.email || '') + ' ' + (r.d.mobile || '')).toLowerCase();
                        });
                        const inst = bootstrap.Modal.getInstance(modal);
                        if (inst) { inst.hide(); }
                        tdToast(r.d.message || 'Donor details updated.');
                    })
                    .catch(function () { btn.disabled = false; tdToast('Network error — please try again.', true); });
            });
        });

        @endif

        @if($canEditEvent)
        // ---------- All Transactions pane: EFT refund modals ----------
        let eftRefundTransactionId = null;
        let eftRefundPollCancelled = false;
        const eftRefundModalEl = document.getElementById('eftRefundModal');
        const eftRefundBsModal = eftRefundModalEl ? new bootstrap.Modal(eftRefundModalEl) : null;

        // Opening a refund closes any transaction view that's open, so the refund
        // dialog is never left underneath another popup.
        function closeOpenDetailModals(then) {
            const open = Array.from(document.querySelectorAll('.modal.show')).filter(function (m) { return m.id !== 'eftRefundModal'; });
            if (!open.length) { if (then) { then(); } return; }
            let left = open.length;
            open.forEach(function (m) {
                const inst = bootstrap.Modal.getInstance(m);
                if (!inst) { if (--left === 0 && then) { then(); } return; }
                m.addEventListener('hidden.bs.modal', function done() {
                    m.removeEventListener('hidden.bs.modal', done);
                    if (--left === 0 && then) { then(); }
                });
                inst.hide();
            });
        }
        function openEftRefundModal(transactionId, amount) {
            eftRefundTransactionId = transactionId;
            eftRefundPollCancelled = false;
            document.getElementById('eftRefundAmount').value = Number(amount).toFixed(2);
            document.getElementById('eftRefundFormArea').style.display = '';
            document.getElementById('eftRefundStatusArea').style.display = 'none';
            document.getElementById('eftRefundConfirmBtn').style.display = '';
            document.getElementById('eftRefundConfirmBtn').disabled = false;
            closeOpenDetailModals(function () { if (eftRefundBsModal) { eftRefundBsModal.show(); } });
        }

        function setEftRefundStatus(line1, line2) {
            document.getElementById('eftRefundStatusLine1').textContent = line1 || '';
            document.getElementById('eftRefundStatusLine2').textContent = line2 || '';
        }

        document.getElementById('eftRefundConfirmBtn') && document.getElementById('eftRefundConfirmBtn').addEventListener('click', function () {
            const amount = parseFloat(document.getElementById('eftRefundAmount').value);
            if (!amount || amount <= 0) { showToast('Enter a valid refund amount.', true); return; }
            if (!confirm('Refund ' + CURRENCY_CODE + ' ' + amount.toFixed(2) + ' on the terminal now?')) { return; }

            document.getElementById('eftRefundFormArea').style.display = 'none';
            document.getElementById('eftRefundStatusArea').style.display = '';
            document.getElementById('eftRefundConfirmBtn').style.display = 'none';
            setEftRefundStatus('Starting refund…', '');
            eftRefundPollCancelled = false;

            const clientRef = 'refund-' + eftRefundTransactionId + '-' + Date.now();
            const body = new URLSearchParams();
            body.set('amount', amount.toFixed(2));
            body.set('client_ref', clientRef);

            fetch(EFT_REFUND_URL_BASE + '/' + encodeURIComponent(eftRefundTransactionId), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            })
                .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
                .then(function (result) {
                    if (!(result.status >= 200 && result.status < 300 && result.data.success)) {
                        setEftRefundStatus('Could not start refund', result.data.message || '');
                        showToast(result.data.message || 'Could not start the refund.', true);
                        return;
                    }
                    pollEftRefund(result.data.session_id, Date.now());
                })
                .catch(function () {
                    setEftRefundStatus('Network error', 'Please try again.');
                    showToast('Could not reach the EFT terminal — please try again.', true);
                });
        });

        function pollEftRefund(sessionId, startedAt) {
            if (eftRefundPollCancelled) { return; }
            // Matches mx51's own 60-second recommendation (SCIREC03) for how long a POS should
            // wait before surfacing a recovery prompt, applied here too for consistency.
            if (Date.now() - startedAt > 60000) {
                setEftRefundStatus('Timed out', 'Check Transaction Status before retrying.');
                return;
            }

            fetch(EFT_CHARGE_STATUS_URL_BASE + '/' + encodeURIComponent(sessionId) + '?event_id=' + encodeURIComponent(EVENT_ID), { headers: { 'Accept': 'application/json' } })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (eftRefundPollCancelled) { return; }
                    if (data.display && data.display.length) { setEftRefundStatus(data.display[0], data.display[1] || ''); }
                    if (!data.done) {
                        setTimeout(function () { pollEftRefund(sessionId, startedAt); }, 1200);
                        return;
                    }
                    if (data.success) {
                        setEftRefundStatus('REFUND APPROVED', data.auth_code ? 'Auth ' + data.auth_code : '');
                        showToast('Refund approved.');
                        try { localStorage.setItem('consoleActivePane', 'pane-table'); } catch (e) {}
                        setTimeout(function () { location.reload(); }, 1200);
                    } else {
                        setEftRefundStatus('REFUND ' + (data.payment_status || 'NOT COMPLETED').toUpperCase(), data.message || '');
                        showToast(data.message || 'Refund was not completed.', true);
                        document.getElementById('eftRefundConfirmBtn').style.display = '';
                    }
                })
                .catch(function () {
                    setTimeout(function () { pollEftRefund(sessionId, startedAt); }, 1200);
                });
        }

        if (eftRefundModalEl) {
            eftRefundModalEl.addEventListener('hidden.bs.modal', function () {
                eftRefundPollCancelled = true;
            });
        }

        // ---------- mx51 (CBA SCI) refund — now the same SciActionFramework-driven Action
        // Framework UI as the Donation POS purchase modal, against CbaSciController::
        // refund()/poll()/submitAction()/cancel()/override() (all already transaction-id-
        // generic, so they work unmodified against a refund's transaction id). One createFlow()
        // instance is built once here (one set of event listeners); `sciRefundFlowCfg.startUrl`
        // is reassigned on the same object right before each `.start()` call, since a refund's
        // start URL needs the ORIGINAL transaction's id baked into its path and start() reads
        // cfg.startUrl fresh on every call — creating a fresh flow per click would instead pile
        // up duplicate listeners on these same static modal elements.
        const SCI_REFUND_URL_BASE = @json(url('/admin/cba-sci/charge/refund'));
        const CBA_SCI_CHARGE_STATUS_URL_BASE = @json(url('/admin/cba-sci/charge/status'));
        const CBA_SCI_CHARGE_ACTION_URL_BASE = @json(url('/admin/cba-sci/charge/action'));
        const CBA_SCI_CHARGE_CANCEL_URL_BASE = @json(url('/admin/cba-sci/charge/cancel'));
        const CBA_SCI_CHARGE_OVERRIDE_URL_BASE = @json(url('/admin/cba-sci/charge/override'));

        const sciRefundModalOverlay = document.getElementById('sciRefundModalOverlay');
        const sciRefundAmountStep = document.getElementById('sciRefundAmountStep');
        const sciRefundFlowArea = document.getElementById('sciRefundFlowArea');
        let sciRefundOriginalTransactionId = null;
        // Set by onApproved/onDeclined/onUnresolved, read by onModalClosed — see that
        // callback's own comment for why the reload is deferred to there.
        let sciRefundNeedsReload = false;

        const sciRefundFlowCfg = {
            startUrl: null,
            statusUrlBase: CBA_SCI_CHARGE_STATUS_URL_BASE,
            actionUrlBase: CBA_SCI_CHARGE_ACTION_URL_BASE,
            cancelUrlBase: CBA_SCI_CHARGE_CANCEL_URL_BASE,
            overrideUrlBase: CBA_SCI_CHARGE_OVERRIDE_URL_BASE,
            csrfToken: CSRF_TOKEN,
            eventId: EVENT_ID,
            currencyCode: CURRENCY_CODE,
            attemptStorageKey: 'sciRefundAttempt',
            el: {
                overlay: sciRefundModalOverlay,
                amount: document.getElementById('sciRefundModalAmount'),
                statusBox: document.getElementById('sciRefundModalStatusBox'),
                statusLine1: document.getElementById('sciRefundModalStatusLine1'),
                statusLine2: document.getElementById('sciRefundModalStatusLine2'),
                actionContainer: document.getElementById('sciRefundModalActionFramework'),
                cancelBtn: document.getElementById('sciRefundModalCancelBtn'),
                overrideBox: document.getElementById('sciRefundModalOverride'),
                overrideYesBtn: document.getElementById('sciRefundModalOverrideYes'),
                overrideNoBtn: document.getElementById('sciRefundModalOverrideNo'),
                overrideKeepWaitingBtn: document.getElementById('sciRefundModalOverrideKeepWaiting'),
            },
            onToast: function (message) { showToast(message, true); },
            onApproved: function () {
                sciRefundNeedsReload = true;
                showToast('Refund approved.');
            },
            onDeclined: function (message) {
                sciRefundNeedsReload = true;
                showToast(message || 'Refund was not completed.', true);
            },
            onUnresolved: function (message) {
                sciRefundNeedsReload = true;
                showToast(message || 'No final result was received — check before retrying.', true);
            },
            onLocalCancel: function () {
                sciRefundFlowArea.hidden = true;
                sciRefundAmountStep.hidden = false;
            },
            // Reloading here (rather than on a fixed timer from onApproved/onDeclined) means
            // the page only refreshes once the operator is actually done with the modal —
            // mx51's certification-required Print Merchant/Customer Receipt buttons stay
            // usable for as long as the Action Framework response keeps showing them, exactly
            // like the purchase flow already does; a plain Cancel before anything started
            // never reloads, since nothing changed.
            onModalClosed: function () {
                if (sciRefundNeedsReload) {
                    try { localStorage.setItem('consoleActivePane', 'pane-table'); } catch (e) {}
                    location.reload();
                }
            },
        };
        const sciRefundFlow = SciActionFramework.createFlow(sciRefundFlowCfg);

        function openSciRefundModal(transactionId, amount, originalTerminalId) {
            if (typeof closeOpenDetailModals === 'function') { closeOpenDetailModals(); }
            sciRefundOriginalTransactionId = transactionId;
            sciRefundNeedsReload = false;
            document.getElementById('sciRefundAmount').value = Number(amount).toFixed(2);
            const terminalSelect = document.getElementById('sciRefundTerminalSelect');
            if (terminalSelect && originalTerminalId) { terminalSelect.value = String(originalTerminalId); }
            sciRefundAmountStep.hidden = false;
            sciRefundFlowArea.hidden = true;
            sciRefundModalOverlay.classList.add('active');
        }

        document.getElementById('sciRefundCloseBtn').addEventListener('click', function () {
            sciRefundModalOverlay.classList.remove('active');
        });

        document.getElementById('sciRefundConfirmBtn').addEventListener('click', function (e) {
            const amount = parseFloat(document.getElementById('sciRefundAmount').value);
            if (!amount || amount <= 0) { showToast('Enter a valid refund amount.', true); return; }
            const terminalId = document.getElementById('sciRefundTerminalSelect').value;
            if (!terminalId) { showToast('Select a terminal for this refund.', true); return; }
            if (!confirm('Refund ' + CURRENCY_CODE + ' ' + amount.toFixed(2) + ' on the terminal now?')) { return; }

            sciRefundFlowCfg.startUrl = SCI_REFUND_URL_BASE + '/' + encodeURIComponent(sciRefundOriginalTransactionId);
            sciRefundAmountStep.hidden = true;
            sciRefundFlowArea.hidden = false;

            const clientRef = 'sci-refund-' + sciRefundOriginalTransactionId + '-' + Date.now();
            sciRefundFlow.start(e.currentTarget, { amount: amount, clientRef: clientRef, name: '', email: '', mobile: '', terminalId: terminalId });
        });

        // Soft-copy receipt viewer — SCI_RECEIPTS is keyed by sci_transactions.id, built
        // server-side in the @php block above from whichever rows actually have stored
        // receipt text, so a lookup miss here just means that transaction has none.
        const SCI_RECEIPTS = @json($sciReceiptMap);
        let sciReceiptCurrent = null;
        let sciReceiptCurrentCopy = 'merchant';

        function viewSciReceipt(id) {
            const r = SCI_RECEIPTS[id];
            if (!r) { return; }
            sciReceiptCurrent = r;
            document.getElementById('sciReceiptMeta').textContent = r.label;
            document.getElementById('sciReceiptTabMerchant').hidden = !r.merchant;
            document.getElementById('sciReceiptTabCustomer').hidden = !r.customer;
            showSciReceiptCopy(r.merchant ? 'merchant' : 'customer');
            document.getElementById('sciReceiptModalOverlay').classList.add('active');
        }

        function showSciReceiptCopy(copy) {
            if (!sciReceiptCurrent) { return; }
            sciReceiptCurrentCopy = copy;
            document.getElementById('sciReceiptText').textContent = (copy === 'merchant' ? sciReceiptCurrent.merchant : sciReceiptCurrent.customer) || 'No receipt available.';
            document.getElementById('sciReceiptTabMerchant').classList.toggle('active', copy === 'merchant');
            document.getElementById('sciReceiptTabCustomer').classList.toggle('active', copy === 'customer');
        }

        function printSciReceipt() {
            if (!sciReceiptCurrent) { return; }
            const text = (sciReceiptCurrentCopy === 'merchant' ? sciReceiptCurrent.merchant : sciReceiptCurrent.customer) || '';
            const win = window.open('', '_blank', 'width=380,height=600');
            if (!win) { return; }
            const escaped = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            win.document.write('<html><head><title>Receipt</title></head><body style="font-family: monospace; white-space: pre-wrap; padding: 16px; font-size: 13px;">' + escaped + '</body></html>');
            win.document.close();
            win.focus();
            setTimeout(function () { try { win.print(); } catch (e) {} }, 300);
        }

        document.getElementById('sciReceiptCloseBtn').addEventListener('click', function () {
            document.getElementById('sciReceiptModalOverlay').classList.remove('active');
        });
        @endif
    </script>
    <script src="{{ asset('vendor/chartjs/chart.min.js') }}"></script>
    <script type="application/json" id="ecTrendData">{!! json_encode([
        'weekly' => ['labels' => $weeklyTrend->pluck('label')->values(), 'values' => $weeklyTrend->pluck('total')->map(fn ($v) => round((float) $v, 2))->values()],
        'monthly' => ['labels' => $monthlyTrend->pluck('label')->values(), 'values' => $monthlyTrend->pluck('total')->map(fn ($v) => round((float) $v, 2))->values()],
        'currency' => in_array($temple['currency'] ?? '', ['AUD', ''], true) ? '$' : (($temple['currency'] ?? '') . ' '),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
    <script>
        // Dashboard: money received by week / month (the Weekly/Monthly toggle above just
        // shows one wrapper or the other).
        (function () {
            if (typeof Chart === 'undefined') { return; }
            const data = JSON.parse(document.getElementById('ecTrendData').textContent);
            Chart.defaults.font.family = "'Plus Jakarta Sans', 'Inter', system-ui, sans-serif";
            Chart.defaults.color = '#64748b';
            const fmt = function (v) { return data.currency + Number(v).toLocaleString(undefined, { maximumFractionDigits: 0 }); };
            function draw(id, series) {
                const canvas = document.getElementById(id);
                if (!canvas) { return; }
                new Chart(canvas, {
                    type: 'bar',
                    data: { labels: series.labels, datasets: [{ label: 'Received', data: series.values, backgroundColor: '#2563eb', hoverBackgroundColor: '#1d4ed8', borderRadius: 4, borderSkipped: false, maxBarThickness: 38 }] },
                    options: {
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (i) { return ' ' + fmt(i.parsed.y); } } } },
                        scales: {
                            x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
                            y: { beginAtZero: true, grid: { color: '#eef2f6' }, border: { display: false }, ticks: { callback: fmt, maxTicksLimit: 5 } },
                        },
                    },
                });
            }
            draw('ecTrendWeekly', data.weekly);
            draw('ecTrendMonthly', data.monthly);
        })();

        // All Transactions: pages of rows for the Pledges and Payments tables. The existing
        // search / filter / sort code shows or hides rows (style.display) and re-orders them;
        // this only splits whatever is currently shown into pages, so it never changes what
        // the filters match, the counts or the filtered total.
        (function () {
            function setupPager(tableId, rowSelector, noun) {
                const table = document.getElementById(tableId);
                const bar = document.querySelector('[data-ec-pager="' + tableId + '"]');
                const sizeSelect = document.querySelector('[data-ec-page-size="' + tableId + '"]');
                if (!table || !bar) { return; }
                const tbody = table.tBodies[0];
                let page = 1;

                function perPage() {
                    const v = parseInt(sizeSelect ? sizeSelect.value : '50', 10);
                    return v > 0 ? v : Infinity;
                }
                function pageButton(label, target, opts) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.textContent = label;
                    if (opts && opts.active) { b.className = 'is-active'; b.setAttribute('aria-current', 'page'); }
                    if (opts && opts.disabled) { b.disabled = true; }
                    if (opts && opts.aria) { b.setAttribute('aria-label', opts.aria); }
                    b.addEventListener('click', function () { page = target; render(); table.closest('.ec-table-card').scrollIntoView({ block: 'start', behavior: 'smooth' }); });
                    return b;
                }
                function render() {
                    const all = Array.from(tbody.querySelectorAll(rowSelector));
                    const shown = all.filter(function (r) { return r.style.display !== 'none'; });
                    const per = perPage();
                    const pages = per === Infinity ? 1 : Math.max(1, Math.ceil(shown.length / per));
                    if (page > pages) { page = pages; }
                    const start = per === Infinity ? 0 : (page - 1) * per;
                    const end = per === Infinity ? shown.length : start + per;
                    all.forEach(function (r) { r.classList.remove('ec-off-page'); });
                    shown.forEach(function (r, i) { if (i < start || i >= end) { r.classList.add('ec-off-page'); } });

                    bar.innerHTML = '';
                    if (pages <= 1) { bar.hidden = true; return; }
                    bar.hidden = false;
                    const info = document.createElement('span');
                    info.textContent = (start + 1) + '–' + Math.min(end, shown.length) + ' of ' + shown.length + ' ' + noun;
                    const nav = document.createElement('div');
                    nav.className = 'ec-pages';
                    nav.appendChild(pageButton('‹', page - 1, { disabled: page === 1, aria: 'Previous page' }));
                    const want = new Set([1, pages, page - 1, page, page + 1]);
                    let last = 0;
                    for (let p = 1; p <= pages; p++) {
                        if (!want.has(p)) { continue; }
                        if (p - last > 1) { const gap = document.createElement('span'); gap.className = 'ec-gap'; gap.textContent = '…'; nav.appendChild(gap); }
                        nav.appendChild(pageButton(String(p), p, { active: p === page }));
                        last = p;
                    }
                    nav.appendChild(pageButton('›', page + 1, { disabled: page === pages, aria: 'Next page' }));
                    bar.appendChild(info);
                    bar.appendChild(nav);
                }

                // A filter or sort change (rows shown/hidden or re-ordered) starts again at page 1.
                new MutationObserver(function () { page = 1; render(); })
                    .observe(tbody, { childList: true, subtree: true, attributes: true, attributeFilter: ['style'] });
                if (sizeSelect) { sizeSelect.addEventListener('change', function () { page = 1; render(); }); }
                render();
            }
            setupPager('donationsTable', 'tr[data-donation-date]', 'transactions');
            setupPager('paymentsTable', 'tr[data-payment-date]', 'payments');
        })();
    </script>
@include('partials.session-timeout')
</body>
</html>
