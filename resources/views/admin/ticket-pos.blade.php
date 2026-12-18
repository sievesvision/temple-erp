<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>Ticket Sales POS</title>
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link href="{{ asset('vendor/fonts/inter/inter.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/fonts/dm-sans-playfair/dm-sans-playfair.css') }}" rel="stylesheet">
    <link href="{{ asset('css/booking-desk.css') }}?v={{ @filemtime(public_path('css/booking-desk.css')) }}" rel="stylesheet">
    <style>
        :root {
            /* Counter palette (approved Dec 2026 redesign): navy top bar, one blue for every
               primary action. The variable names predate it — --maroon is still "the primary
               action colour" and --gold "the selected/active accent" everywhere below. */
            --maroon: #2563EB; --maroon-dark: #0F1F3D; --gold: #2563EB; --gold-hover: #1D4ED8;
            --cream: #F1F5F9; --white: #FFFFFF;
            --border: #E2E8F0; --shade: #F8FAFC; --text-primary: #0F172A;
            --text-secondary: #64748B; --success: #16A34A; --error: #DC2626;
            --accent-blue: #2563EB; --accent-blue-tint: #EFF6FF;
            --radius-sm: 10px; --radius-md: 12px; --radius-lg: 16px;
            /* The mobile cart sheet used to leave room for a right-hand rail; the nav is a
               top bar now, so nothing is reserved. */
            --nav-w: 0px;
            --topbar-h: 68px;
        }
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        html, body { overflow-x: hidden; height: 100%; }
        body { margin: 0; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; background: var(--cream); color: var(--text-primary); display: flex; flex-direction: column; }
        button, input, select, textarea { font-family: inherit; }
        /* POS hardening: no accidental text selection/callouts from a fast tap-and-hold,
           and no 300ms ghost-click delay on older mobile Safari/Chrome. */
        button, .pos-item-tile, .pos-method-btn { -webkit-user-select: none; user-select: none; touch-action: manipulation; }

        /* Top bar — one switch between the counter's jobs (Archana & tickets / Bookings /
           New booking), with Till, Terminal and Account on the right. Kept as the same
           #posSideNav/.pos-nav-item[data-view] elements the view-switching script drives. */
        .pos-side-nav {
            position: relative; flex-shrink: 0; height: var(--topbar-h); z-index: 50;
            display: flex; align-items: center; gap: 16px; padding: 0 16px;
            background: var(--maroon-dark); color: #fff;
            padding-top: env(safe-area-inset-top, 0px);
        }
        .pos-brand { display: flex; align-items: center; gap: 10px; min-width: 0; flex-shrink: 0; }
        .pos-brand-mark { width: 36px; height: 36px; border-radius: 10px; background: #FBBF24; color: var(--maroon-dark); font-weight: 800; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .pos-brand-mark img { width: 100%; height: 100%; object-fit: cover; }
        .pos-brand-text { display: flex; flex-direction: column; line-height: 1.2; }
        .pos-brand-text strong { font-size: 15px; }
        .pos-brand-text span { font-size: 12px; color: #94A3B8; }
        .pos-side-nav-items { display: flex; gap: 4px; padding: 4px; margin: 0 auto; background: rgba(255,255,255,0.08); border-radius: 12px; min-width: 0; overflow-x: auto; }
        .pos-nav-item {
            position: relative; display: flex; align-items: center; gap: 8px; justify-content: center; flex-shrink: 0;
            height: 44px; padding: 0 18px; border-radius: 9px; background: transparent; border: none;
            color: #E2E8F0; font-weight: 600; font-size: 14px; text-decoration: none; white-space: nowrap;
        }
        .pos-nav-item:hover { color: #fff; background: rgba(255,255,255,0.08); }
        .pos-nav-item i { font-size: 1.05rem; }
        .pos-nav-item.active { background: #fff; color: var(--maroon-dark); font-weight: 700; }
        .pos-nav-badge { font-size: 12px; font-weight: 700; background: #22C55E; color: #052E16; border-radius: 99px; padding: 1px 8px; }
        .pos-nav-badge:empty { display: none; }
        .pos-nav-tools { display: flex; align-items: center; gap: 4px; flex-shrink: 0; }
        .pos-nav-tools .pos-nav-item { padding: 0 12px; color: #CBD5E1; }
        .pos-nav-tools .pos-nav-item.active { background: rgba(255,255,255,0.14); color: #fff; }
        .pos-nav-label { font-size: 13px; }
        /* Flags that EFT setup is incomplete — only ever shown when no terminal is paired yet. */
        .pos-nav-item-setup::after { content: ''; position: absolute; top: 8px; right: 6px; width: 9px; height: 9px; border-radius: 50%; background: #FBBF24; border: 1.5px solid var(--maroon-dark); }
        @media (max-width: 1180px) { .pos-nav-tools .pos-nav-label, .pos-brand-text { display: none; } }
        @media (max-width: 700px) {
            .pos-side-nav { height: auto; flex-wrap: wrap; padding: 10px 12px; gap: 10px; }
            .pos-side-nav-items { order: 3; width: 100%; margin: 0; }
            .pos-side-nav-items .pos-nav-item { flex: 1; padding: 0 10px; }
            .pos-nav-tools { margin-left: auto; }
        }

        .pos-nav-user-wrap { position: relative; flex-shrink: 0; }
        .pos-user-flyout {
            position: absolute; right: 0; top: 100%; margin-top: 8px; z-index: 60;
            background: var(--white); color: var(--text-primary); border-radius: var(--radius-md);
            box-shadow: 0 8px 24px rgba(0,0,0,0.25); min-width: 210px; padding: 6px; display: none;
        }
        .pos-user-flyout.open { display: block; }
        .pos-user-flyout a, .pos-user-flyout button {
            display: flex; align-items: center; gap: 10px; width: 100%; text-align: left;
            padding: 10px 12px; border-radius: 8px; border: none; background: transparent;
            color: var(--text-primary); font-weight: 600; font-size: 0.88rem; text-decoration: none;
        }
        .pos-user-flyout a:hover, .pos-user-flyout button:hover { background: var(--shade); }

        {{-- Fills the height under the top bar — must itself be a flex column (not a plain
             block) so .pos-body's "flex:1" and the panes below have a real height to grow
             into (the cart's payment controls pinned to the bottom, the EFT Settings iframe
             filling its pane). --}}
        .pos-app-shell { display: flex; flex-direction: column; flex: 1; min-height: 0; }

        {{-- Which view is on screen — one shared heading style for every view (Archana/
             Poojas share the one #posViewHeaderTitle element, text swapped by JS; Till and
             EFT Settings each have their own static one). The grid/table toggle (Poojas
             only) sits on the same row, right next to the title. --}}
        .pos-view-header { margin-bottom: 18px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .pos-view-header h2 { margin: 0; font-size: 1.35rem; font-weight: 800; color: var(--text-primary); display: flex; align-items: center; }
        .pos-view-header h2 i { color: var(--gold-hover); }
        .pos-view-header .pos-view-hint { font-size: 13px; color: var(--text-secondary); margin-right: auto; }
        .pos-view-header .pos-items-search { flex: 0 1 300px; }

        {{-- Till — the Settle Till figures as their own full view (no popup), swapped in by
             the side nav exactly like Archana/Poojas. --}}
        .pos-till-pane { display: none; flex: 1; min-height: 0; }
        .pos-till-pane.active { display: flex; flex-direction: column; }
        #posTillPaneBody { flex: 1; min-height: 0; display: flex; flex-direction: column; transition: opacity .15s; }

        {{-- EFT Terminal Settings — the same pairing page as before, now its own full view
             (iframe) instead of a popup over the rest of the page. --}}
        .pos-eft-settings-pane { display: none; flex-direction: column; flex: 1; min-height: 0; padding: 18px; }
        .pos-eft-settings-pane.active { display: flex; }

        {{-- Shared by every iframe-embedded view on this page (Terminal Settings, and the
             order-view receipt's own iframe in cash-settlement-pane.blade.php reuses this
             same pattern) — an iframe shows nothing at all while its own page loads, which
             reads as a broken/frozen panel rather than "still loading" without this. --}}
        {{-- Borderless — the embedded page already has its own background/card styling,
             so framing it in another bordered, rounded box on top of that just doubled up
             the chrome (a box within a box) instead of reading as one clean panel. --}}
        .pos-iframe-wrap { position: relative; flex: 1; min-height: 0; background: #FAFAF8; }
        .pos-iframe-wrap iframe { width: 100%; height: 100%; border: 0; display: block; background: #FAFAF8; }
        .pos-iframe-loading {
            position: absolute; inset: 0; display: none; flex-direction: column; align-items: center; justify-content: center; gap: 12px;
            background: #FAFAF8; border: 1px solid var(--border); border-radius: var(--radius-md); z-index: 1;
            color: var(--text-secondary); font-weight: 600; font-size: 0.86rem;
        }
        .pos-iframe-loading.active { display: flex; }
        .pos-iframe-spinner { width: 34px; height: 34px; border-radius: 50%; border: 3px solid var(--border); border-top-color: var(--gold-hover); animation: pos-iframe-spin 0.8s linear infinite; }
        @keyframes pos-iframe-spin { to { transform: rotate(360deg); } }

        /* Which physical terminal the "EFT Terminal" payment method will actually charge —
           styled like an actual dropdown/select (labeled, chevron on the right) since tapping it
           opens a list of terminals to choose from, sharing one line with Complete Sale roughly
           half-and-half, only while that method is selected, rather than a whole extra row above
           it (an earlier design) or a topbar icon indistinguishable from Settings/Account (the
           design before that). The terminal's name is printed right on the control, not hidden
           behind a tooltip — a clerk needs to see which terminal is live at a glance. */
        {{-- flex-end, not stretch — the label sits above the box on its own, so the box and
             Complete Sale button end up exactly the same height (both min-height: 56px) with
             their bottom edges aligned, rather than the sale button being stretched taller to
             match the label's extra space above the box. --}}
        .pos-actions-main-row { display: flex; gap: 10px; align-items: flex-end; }
        .pos-actions-main-row .pos-save-btn { flex: 1 1 0; width: auto; }

        /* ---------- Full-width POS: items grid on the left, cart panel on the right ---------- */
        .pos-body { flex: 1; min-height: 0; display: flex; flex-direction: column; }
        @media (min-width: 900px) { .pos-body { flex-direction: row; } }

        .pos-items-pane { flex: 1; min-height: 0; overflow-y: auto; padding: 24px 28px; }

        {{-- Grid/table view toggle — Poojas-only (the Archana grid has no table equivalent),
             a compact segmented control using the same light-blue accent the old in-page
             Archana/Poojas toggle used to use, now that that toggle itself has moved to the
             side nav. --}}
        .pos-view-toggle { display: inline-flex; gap: 2px; padding: 3px; border-radius: var(--radius-sm); background: var(--shade); border: 1px solid var(--border); flex-shrink: 0; }
        .pos-view-toggle-btn {
            display: flex; align-items: center; justify-content: center; gap: 6px;
            padding: 7px 14px; border-radius: 6px; border: none;
            background: transparent; color: var(--text-secondary); font-weight: 700; font-size: 0.82rem;
        }
        .pos-view-toggle-btn.active { background: var(--white); color: var(--accent-blue); box-shadow: 0 1px 3px rgba(0,0,0,0.12); }
        .pos-view-toggle-btn i { font-size: 0.95rem; }

        {{-- Table view — same per-category sections/filtering as the grid, just a denser
             row layout for a counter that wants to scan names/fees quickly rather than tap
             through visual tiles. --}}
        {{-- Indented and visually lifted (white card, border, shadow) relative to the plain
             category heading above it — without that, rows read as a continuation of the
             heading's own text block instead of a distinct group of items under it. --}}
        .pos-category-table {
            display: none; width: calc(100% - 14px); margin: 0 0 4px 14px; border-collapse: separate; border-spacing: 0;
            background: var(--white); border: 1px solid var(--border); border-radius: var(--radius-md);
            overflow: hidden; box-shadow: 0 2px 8px rgba(31,42,55,0.06);
        }
        .pos-menu-panel[data-menu="poojas"].table-view .pos-category-tiles { display: none; }
        .pos-menu-panel[data-menu="poojas"].table-view .pos-category-table { display: table; }
        .pos-table-row { cursor: pointer; border-bottom: 1px solid var(--border); }
        .pos-table-row:last-child { border-bottom: none; }
        .pos-table-row:hover { background: var(--shade); }
        .pos-table-row.pos-category-hidden { display: none; }
        .pos-table-row td { padding: 11px 14px; vertical-align: middle; }
        .pos-table-row td:first-child { border-left: 3px solid transparent; }
        .pos-table-row:hover td:first-child { border-left-color: var(--gold-hover); }
        .pos-table-name { font-weight: 700; font-size: 0.88rem; color: var(--text-primary); }
        .pos-table-desc { font-size: 0.78rem; color: var(--text-secondary); }
        .pos-table-price { font-weight: 700; font-family: 'Inter', sans-serif; font-size: 0.86rem; text-align: right; white-space: nowrap; }
        .pos-table-action { text-align: right; white-space: nowrap; }
        .pos-table-book-btn { padding: 6px 14px; border-radius: var(--radius-sm); border: 1.5px solid var(--gold-hover); background: color-mix(in srgb, var(--gold-hover) 10%, white); color: var(--gold-hover); font-weight: 700; font-size: 0.78rem; }

        {{-- Category filter chips — a narrower, lighter-weight affordance than the main
             menu above, so the two never compete for attention. Rounded-rect rather than
             a full pill, matching the rest of the page's own corner-radius scale. --}}
        {{-- Shares a row with the search box (see .pos-filter-row) — flex:1 so it takes
             whatever width the search box doesn't need, scrolling horizontally itself if
             there isn't room for every chip rather than wrapping the whole row. --}}
        .pos-filter-row { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
        .pos-category-tabs { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 2px; flex: 1 1 auto; min-width: 0; }
        .pos-category-tab {
            flex-shrink: 0; padding: 8px 16px; border-radius: var(--radius-sm); border: 1.5px solid var(--border);
            background: var(--white); color: var(--text-secondary); font-weight: 700; font-size: 0.82rem;
        }
        .pos-category-tab.active { border-color: var(--maroon); background: color-mix(in srgb, var(--maroon) 10%, white); color: var(--maroon); }
        .pos-item-tile.pos-category-hidden { display: none; }

        {{-- Each category gets its own labeled section instead of one undifferentiated
             grid — this is what keeps "All" from looking like a messy wall of tiles: every
             group is clearly headed, and a section disappears entirely (not just its tiles)
             once a filter/search leaves nothing in it. --}}
        .pos-category-section { margin-bottom: 22px; }
        .pos-category-section:last-child { margin-bottom: 0; }
        .pos-category-section.pos-section-hidden { display: none; }
        .pos-category-heading {
            font-weight: 700; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em;
            color: var(--text-secondary); margin: 0 0 10px; padding-bottom: 6px; border-bottom: 1.5px solid var(--border);
        }
        {{-- Wider minimum than before (was 180px) — every tile is now a fixed, uniform
             height (see .pos-item-tile below) and reads left-to-right rather than
             top-to-bottom, so a wider column gives the description line real room instead
             of forcing the grid to grow taller to fit it. --}}
        {{-- Archana & tickets: a handful of tickets, so all of them at once as big touch
             tiles — colour bar on top, name, what's included, price, and a ×n badge once
             it's in the order. --}}
        .pos-category-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 16px; }
        .pos-item-tile {
            position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 6px;
            min-height: 176px; padding: 18px; text-align: left; cursor: pointer; overflow: hidden;
            background: var(--white); border: 1px solid var(--border); border-top: 0; border-radius: 0 0 16px 16px;
            box-shadow: 0 1px 2px rgba(15,23,42,0.05); transition: transform 0.1s; color: var(--text-primary);
        }
        .pos-item-tile::before { content: ''; position: absolute; left: 0; top: 0; right: 0; height: 6px; background: var(--tile-accent); }
        .pos-item-tile:active { transform: scale(0.97); }
        {{-- In the order: a soft wash and hairline ring in the ticket's own colour, and the
             count badge in that colour too — no heavy outline, and no layout shift. --}}
        .pos-item-tile { transition: transform 0.1s, background-color .15s, box-shadow .15s; }
        .pos-item-tile.in-cart {
            background: color-mix(in srgb, var(--tile-accent) 5%, white);
            border-color: color-mix(in srgb, var(--tile-accent) 22%, white);
            box-shadow: 0 0 0 1px color-mix(in srgb, var(--tile-accent) 22%, white), 0 6px 16px -8px color-mix(in srgb, var(--tile-accent) 45%, transparent);
        }
        .tile-icon { width: 44px; height: 44px; margin-top: 6px; border-radius: 12px; display: flex; align-items: center; justify-content: center; overflow: hidden; background: color-mix(in srgb, var(--tile-accent) 14%, white); color: var(--tile-accent); font-size: 1.3rem; }
        .tile-icon img { width: 100%; height: 100%; object-fit: cover; }
        .tile-name { font-weight: 800; font-size: 17px; line-height: 1.25; }
        .tile-description { font-size: 13px; line-height: 1.35; color: var(--text-secondary); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .tile-price-badge { margin-top: auto; font-size: 20px; font-weight: 800; }
        .tile-qty-badge { position: absolute; top: 20px; right: 14px; min-width: 34px; height: 34px; padding: 0 9px; border-radius: 99px; background: var(--tile-accent); color: #fff; font-weight: 800; font-size: 15px; display: none; align-items: center; justify-content: center; }
        .tile-qty-badge::before { content: '×'; }
        .pos-item-tile.in-cart .tile-qty-badge { display: flex; }

        {{-- Search bar above the grid, same bordered-field look as the rest of the page. --}}
        .pos-items-search { position: relative; flex: 0 1 260px; }
        .pos-items-search i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); }
        .pos-items-search input { padding-left: 38px; border: 1.5px solid var(--border); border-radius: var(--radius-sm); }
        .pos-items-empty { display: none; }


        /* Desktop/landscape-tablet: a normal full-height sidebar, exactly as before. Below
           900px this same element becomes a collapsible bottom sheet instead (see the mobile
           block further down) — collapsed to just its header bar by default so the item grid
           stays visible and usable, expanding only when the operator taps it to check out.
           Previously this panel had no height cap on mobile at all: flex-shrink:0 combined
           with flex-direction:column on .pos-body meant it always claimed however much height
           its full content needed (header+list+total+fields+payment+buttons), which was often
           the entire viewport — leaving the items grid squeezed into whatever sliver was left,
           sometimes nothing at all. That's the exact "order button hides the items" bug. */
        .pos-cart-pane { width: 100%; flex-shrink: 0; background: var(--white); border-left: 1px solid var(--border); display: flex; flex-direction: column; min-height: 0; }
        @media (min-width: 900px) { .pos-cart-pane { width: 420px; } }
        {{-- The cart only ever renders once an item has been added (see renderCart()'s own
             .has-items toggle) — an empty "Order" panel sitting on screen all day was chrome
             the operator had to look past on every sale, and the items grid now reclaims
             its full width/height until there's actually an order in progress. --}}
        {{-- Desktop keeps the order panel on screen (an empty order says "Tap a ticket");
             on a phone the bottom sheet only appears once there's something in it. --}}
        @media (max-width: 899px) {
            .pos-cart-pane:not(.has-items) { display: none; }
            .pos-body:has(.pos-cart-pane:not(.has-items)) .pos-items-pane { padding-bottom: 18px; }
        }
        .pos-cart-header { padding: 16px 18px; font-weight: 800; font-size: 1.05rem; flex-shrink: 0; display: flex; align-items: center; gap: 10px; }
        .pos-cart-header-summary { display: none; margin-left: auto; align-items: center; gap: 10px; font-weight: 700; font-size: 0.92rem; color: var(--gold-hover); }
        .pos-cart-header-chevron { display: none; transition: transform 0.2s; color: var(--text-secondary); }
        .pos-cart-list { flex: 1; min-height: 80px; overflow-y: auto; padding: 0 18px; }

        @media (max-width: 899px) {
            /* Room for the always-visible collapsed bar so the last row of tickets never
               sits underneath it. */
            .pos-items-pane { padding-bottom: 78px; }
            .pos-cart-pane {
                position: fixed; left: 0; right: var(--nav-w); bottom: 0; z-index: 55;
                max-height: 82vh; border-radius: var(--radius-lg) var(--radius-lg) 0 0;
                border-left: none; border-top: 1.5px solid var(--border);
                box-shadow: 0 -8px 28px rgba(31,42,55,0.22); overflow-y: auto;
            }
            .pos-cart-header { cursor: pointer; padding: 16px 18px; }
            .pos-cart-header-summary { display: flex; }
            .pos-cart-header-chevron { display: block; }
            .pos-cart-pane.expanded .pos-cart-header-chevron { transform: rotate(180deg); }
            /* Collapsed = just the header bar (title + live count/total + chevron); everything
               below only renders once expanded. */
            .pos-cart-list, .pos-cart-footer { display: none; }
            .pos-cart-pane.expanded .pos-cart-list, .pos-cart-pane.expanded .pos-cart-footer { display: block; }
        }
        .pos-cart-empty { text-align: center; color: var(--text-secondary); padding: 30px 10px; }
        .cart-line { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--border); }
        .cart-line-info { flex: 1; min-width: 0; }
        .cart-line-name { font-weight: 700; font-size: 0.92rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cart-line-unit { font-size: 0.76rem; color: var(--text-secondary); font-family: 'Inter', sans-serif; }
        .cart-line-qty-controls { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
        .cart-qty-btn { width: 30px; height: 30px; border-radius: 8px; border: 1.5px solid var(--border); background: var(--white); font-size: 1rem; font-weight: 800; color: var(--gold-hover); }
        .cart-qty-input { width: 40px; text-align: center; border: 1.5px solid var(--border); border-radius: 8px; padding: 4px 2px; font-weight: 700; font-family: 'Inter', sans-serif; }
        .cart-line-total { width: 66px; text-align: right; font-weight: 700; font-family: 'Inter', sans-serif; font-size: 0.88rem; flex-shrink: 0; }
        .cart-line-remove { width: 30px; height: 30px; border-radius: 8px; border: none; background: var(--error); color: #fff; font-size: 0.85rem; flex-shrink: 0; }

        .pos-cart-footer { flex-shrink: 0; padding: 12px 18px 16px; border-top: 2px solid var(--border); }
        .cart-total-row { display: flex; justify-content: space-between; font-weight: 800; font-size: 1.3rem; color: var(--text-primary); padding: 6px 0 12px; }
        .cart-total-row span:last-child { font-family: 'Inter', sans-serif; }

        .pos-field-label { display: block; font-weight: 700; font-size: 0.72rem; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 4px; }
        .pos-input { width: 100%; padding: 9px 10px; border: 1.5px solid var(--border); border-radius: var(--radius-sm); font-size: 0.88rem; font-weight: 600; color: var(--text-primary); background: var(--white); min-height: 38px; }
        .pos-input:focus { outline: none; border-color: var(--gold); box-shadow: 0 0 0 3px rgba(200,155,60,0.15); }
        .pos-row.two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px; }

        .pos-method-row { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
        .pos-method-btn { flex: 1 1 calc(50% - 8px); min-width: 90px; padding: 10px 8px; min-height: 46px; border-radius: var(--radius-sm); border: 2px solid var(--border); background: var(--shade); font-weight: 700; font-size: 0.82rem; color: var(--text-secondary); }
        {{-- Booking popup's method row always has exactly 3 options (Cash/Bank/Card) — one
             even row instead of the ticket cart's own 2-per-row wrap, which left the third
             button alone on its own row. --}}
        .pos-method-row-equal .pos-method-btn { flex: 1 1 0; }
        .pos-method-btn.active { border-color: var(--gold); background: var(--gold); color: white; box-shadow: 0 6px 16px rgba(200,155,60,0.3); }
        .pos-method-btn i { display: block; font-size: 1.1rem; margin-bottom: 2px; }
        /* No paired terminal at all — EFT Terminal isn't a usable option right now. */
        .pos-method-btn.disabled { opacity: 0.45; cursor: not-allowed; }
        .pos-method-btn.disabled.active { border-color: var(--border); background: var(--shade); color: var(--text-secondary); box-shadow: none; }

        {{-- Solid maroon, same as event-pos-donation's own PAY button — the two POS pages'
             primary action now reads as one shared brand colour instead of each inventing
             its own (this one was gold, donations' was maroon). --}}
        .pos-save-btn { width: 100%; padding: 16px; border-radius: var(--radius-md); border: none; background: var(--maroon); color: white; font-weight: 800; font-size: 1.1rem; box-shadow: 0 10px 26px rgba(107,15,26,0.3); min-height: 56px; }
        .pos-save-btn:disabled { opacity: 0.55; }
        .pos-save-btn:active { transform: scale(0.98); }
        .pos-save-btn-terminal { font-size: 0.74rem; font-weight: 700; letter-spacing: 0.03em; text-transform: uppercase; color: rgba(255,255,255,0.72); display: block; }

        .pos-toast { position: fixed; bottom: 24px; right: 24px; background: var(--success); color: white; padding: 18px 26px; border-radius: var(--radius-md); font-weight: 700; font-size: 1.1rem; box-shadow: 0 14px 34px rgba(0,0,0,0.2); z-index: 999; display: none; }
        .pos-toast.error { background: var(--error); }

        /* A bottom-corner toast is easy to miss mid-transaction, with both the operator and
           customer's attention on the center of the screen — warnings/errors now interrupt
           with a real popup instead; a plain confirmation still just uses the quieter corner
           toast above. */
        .pos-warning-overlay { position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 1100; display: none; align-items: center; justify-content: center; padding: 20px; }
        .pos-warning-overlay.active { display: flex; }
        .pos-warning-popup { background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 380px; box-shadow: 0 24px 60px rgba(0,0,0,0.35); overflow: hidden; text-align: center; }
        .pos-warning-icon { background: var(--error); color: #fff; font-size: 1.8rem; padding: 20px; }
        .pos-warning-body { padding: 22px 24px 26px; }
        .pos-warning-message { font-weight: 700; font-size: 1.05rem; color: var(--text-primary); margin-bottom: 18px; }
        .pos-warning-ok-btn { width: 100%; padding: 14px; border-radius: var(--radius-sm); border: none; background: var(--maroon); color: #fff; font-weight: 700; font-size: 0.98rem; }
        .pos-warning-ok-btn:active { filter: brightness(0.92); }

        /* ---------- Quantity picker modal (opened by tapping an item tile) ---------- */
        .qty-modal-overlay { position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 900; display: none; align-items: center; justify-content: center; padding: 20px; }
        .qty-modal-overlay.active { display: flex; }
        .qty-modal { background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 340px; box-shadow: 0 24px 60px rgba(0,0,0,0.35); overflow: hidden; text-align: center; }
        .qty-modal-header { background: linear-gradient(135deg, var(--maroon), var(--maroon-dark)); color: white; padding: 16px 20px; font-weight: 800; font-size: 1.05rem; }
        .qty-modal-body { padding: 24px 22px; }
        .qty-modal-price { color: var(--gold-hover); font-weight: 700; font-family: 'Inter', sans-serif; margin-bottom: 18px; }
        .qty-modal-controls { display: flex; align-items: center; justify-content: center; gap: 18px; margin-bottom: 22px; }
        {{-- Circular, icon-driven (not the plain −/+ text characters, which rendered thin
             and off-centre depending on the font) steppers — a filled gold circle for the
             more common "add another" action, a quieter outline for "remove one". --}}
        .qty-modal-btn {
            width: 52px; height: 52px; border-radius: 50%; display: inline-flex;
            align-items: center; justify-content: center; font-size: 1.3rem;
            border: none; transition: transform 0.08s;
        }
        .qty-modal-btn:active { transform: scale(0.92); }
        .qty-modal-btn-minus { background: var(--shade); border: 1.5px solid var(--border); color: var(--text-secondary); }
        .qty-modal-btn-minus:hover { background: var(--border); }
        .qty-modal-btn-plus { background: linear-gradient(135deg, var(--gold), var(--gold-hover)); color: white; box-shadow: 0 6px 16px rgba(200,155,60,0.35); }
        .qty-modal-btn-plus:hover { filter: brightness(1.05); }
        .qty-modal-value { font-size: 2rem; font-weight: 800; font-family: 'Inter', sans-serif; min-width: 60px; }
        .qty-modal-actions { display: flex; gap: 10px; }
        .qty-modal-cancel { flex: 1; padding: 13px; border-radius: var(--radius-sm); border: 2px solid var(--border); background: var(--white); color: var(--text-secondary); font-weight: 700; }
        .qty-modal-confirm { flex: 2; padding: 13px; border-radius: var(--radius-sm); border: none; background: linear-gradient(135deg, var(--gold), var(--gold-hover)); color: white; font-weight: 800; }

        .eft-modal-overlay { position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 1000; display: none; align-items: center; justify-content: center; padding: 20px; }
        .eft-modal-overlay.active { display: flex; }
        .eft-modal { background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 460px; max-height: calc(100vh - 40px); box-shadow: 0 24px 60px rgba(0,0,0,0.35); overflow: hidden; text-align: center; display: flex; flex-direction: column; position: relative; }
        @property --eft-chase-angle { syntax: '<angle>'; inherits: false; initial-value: 0deg; }
        .eft-modal::before {
            content: ''; position: absolute; inset: 0; border-radius: inherit; padding: 3px;
            background: conic-gradient(from var(--eft-chase-angle, 0deg), transparent 0deg, var(--gold) 70deg, transparent 150deg, transparent 360deg);
            -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
            -webkit-mask-composite: xor;
            mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
            mask-composite: exclude;
            opacity: 0; pointer-events: none; z-index: 5;
        }
        .eft-modal:has(.eft-modal-status-box.pending)::before {
            opacity: 1; animation: eftBorderChase 2.4s linear infinite;
        }
        @keyframes eftBorderChase { to { --eft-chase-angle: 360deg; } }
        {{-- Header colour reacts to #eftModalStatusBox's own state class (already toggled by the
             existing, untouched polling JS) via :has() — blue while in progress, green once
             approved, red once declined. Zero JS changes needed. --}}
        .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #a70918 0%, #d95f6b 100%); color: white; padding: 18px 20px; font-weight: 800; letter-spacing: 0.06em; font-size: 0.95rem; text-transform: uppercase; flex-shrink: 0; }
        .eft-modal:has(.eft-modal-status-box.success) .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #12b76a 0%, #039855 100%); }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.14), transparent 60%), linear-gradient(135deg, #F04438 0%, #D92D20 55%, #B42318 100%); }
        .eft-modal-header-icon-error, .eft-modal-header-title-error { display: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-icon-default, .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-title-default { display: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-icon-error, .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-title-error { display: inline-block; }
        {{-- min-height:0 is the flexbox gotcha fix — without it a flex child never actually
             shrinks to scroll, it just overflows its parent instead, which is exactly how a
             long Action Framework response (mx51's "13.37" full-element test case among them)
             used to push the whole modal past the viewport instead of scrolling internally. --}}
        .eft-modal-body { padding: 22px 22px 20px; overflow-y: auto; min-height: 0; }
        .eft-modal-amount { font-family: 'Inter', sans-serif; font-variant-numeric: tabular-nums; font-size: 2.4rem; font-weight: 700; color: var(--text-primary); margin-bottom: 14px; }
        .eft-modal-status-box { background: var(--cream); border: 2px solid var(--border); border-radius: var(--radius-md); padding: 16px; min-height: 72px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; margin-bottom: 16px; transition: background-color .15s, border-color .15s; }
        .eft-modal-status-box.success { background: rgba(16,185,129,0.08); border-color: rgba(16,185,129,0.4); }
        .eft-modal-status-box.error { background: #FEF3F2; border-color: #FEE4E2; flex-direction: row; justify-content: flex-start; text-align: left; }
        {{-- A pulsing card icon (like a contactless tap) instead of a plain spinning ring — this
             is specifically a payment being processed, not a generic "loading" moment. --}}
        .eft-modal-payment-anim { display: none; flex-direction: column; align-items: center; gap: 6px; margin: 0 auto 4px; }
        .eft-modal-status-box.pending .eft-modal-payment-anim { display: flex; }
        .eft-modal-payment-anim i { font-size: 1.3rem; color: var(--gold-hover); }
        .eft-modal-payment-anim-dots { display: flex; gap: 5px; }
        .eft-modal-payment-anim-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--gold-hover); opacity: 0.3; animation: eftDotPulse 1.2s ease-in-out infinite; }
        .eft-modal-payment-anim-dot:nth-child(2) { animation-delay: 0.2s; }
        .eft-modal-payment-anim-dot:nth-child(3) { animation-delay: 0.4s; }
        @keyframes eftDotPulse { 0%, 80%, 100% { opacity: 0.3; transform: scale(0.8); } 40% { opacity: 1; transform: scale(1.2); } }
        .eft-modal-status-icon { font-size: 2rem; margin-bottom: 2px; display: none; }
        .eft-modal-status-box.success .eft-modal-status-icon.icon-success { display: block; color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-icon.icon-error { display: flex; align-items: center; justify-content: center; margin: 0; flex-shrink: 0; width: 38px; height: 38px; border-radius: 50%; background: #F04438; color: #fff; font-size: 1.05rem; }
        .eft-modal-status-divider { display: none; width: 2px; align-self: stretch; background: #FECDCA; margin: 0 12px; flex-shrink: 0; }
        .eft-modal-status-box.error .eft-modal-status-divider { display: block; }
        .eft-modal-status-text { display: contents; }
        .eft-modal-status-box.error .eft-modal-status-text { display: flex; flex-direction: column; gap: 2px; }
        .eft-modal-status-line { font-weight: 700; font-size: 1.05rem; color: var(--text-primary); letter-spacing: 0.02em; }
        .eft-modal-status-box.success .eft-modal-status-line { color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-line { text-align: left; color: #D92D20; }
        .eft-modal-decline-hint { display: none; color: #667085; font-size: 0.88rem; line-height: 1.5; margin: 12px 0 0; }
        .eft-modal:has(.eft-modal-status-box.error):not(:has(.eft-modal-status-box.status-cancelled)) .eft-modal-decline-hint { display: block; }
        .eft-modal-cancel-btn { width: 100%; padding: 14px; border-radius: var(--radius-sm); border: 2px solid var(--border); background: var(--white); color: var(--text-secondary); font-weight: 700; font-size: 0.95rem; }
        .eft-modal-cancel-btn:active { background: var(--cream); }
        .eft-modal-cancel-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-cancel-btn { background: linear-gradient(135deg, #1570EF, #0560D8); color: #fff; border: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-cancel-btn:active { filter: brightness(0.92); }
        .eft-modal-keys { display: none; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
        .eft-modal-keys.active { display: flex; }
        .eft-modal-key-btn { flex: 1 1 auto; min-width: 90px; padding: 13px 10px; border-radius: var(--radius-sm); border: 2px solid transparent; font-weight: 700; font-size: 0.95rem; color: #fff; }
        .eft-modal-key-btn:active { filter: brightness(0.92); }
        .eft-modal-key-btn.key-ok, .eft-modal-key-btn.key-yes, .eft-modal-key-btn.key-authorise { background: var(--success); }
        .eft-modal-key-btn.key-no { background: var(--error); }

        /* CBA Smart Terminal (mx51 SCI) — dynamic Action Framework elements, rendered from
           whatever pos_instructions the terminal sends for this step (text/button/input/
           image), never a fixed set like the Linkly soft-keys above. */
        .sci-af-row { display: flex; gap: 8px 12px; flex-wrap: wrap; align-items: center; margin-bottom: 8px; }
        .sci-af-row:last-child { margin-bottom: 0; }
        .sci-af-text { font-size: 0.88rem; color: var(--text-secondary); text-align: left; }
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
        {{-- Deliberately plain — an amber "unknown" icon, a question, Yes/No — not styled as a
             decline (it isn't one: the whole point is that the real outcome is still unknown). --}}
        .eft-modal-override-icon { width: 48px; height: 48px; border-radius: 50%; background: #F2A900; color: #fff; font-size: 1.35rem; display: flex; align-items: center; justify-content: center; margin: 4px auto 12px; }
        .eft-modal-override-title { font-weight: 800; font-size: 1.1rem; color: var(--text-primary); margin-bottom: 8px; }
        .eft-modal-override-subtitle { font-size: 0.88rem; color: var(--text-secondary); margin-bottom: 16px; }
        .eft-modal-override-actions { display: flex; gap: 10px; margin-bottom: 10px; justify-content: center; }
        .eft-override-btn { flex: 0 1 110px; padding: 11px 10px; border-radius: var(--radius-sm); border: 1.5px solid var(--border); background: var(--white); font-weight: 700; font-size: 0.9rem; color: var(--text-primary); }
        .eft-override-btn:active { background: var(--cream); }
        .eft-override-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .eft-modal-override-saving { font-weight: 700; font-size: 1rem; color: var(--text-secondary); margin: 10px 0; }
        .eft-modal-countdown { font-size: 0.68rem; color: var(--text-secondary); margin: 8px 0 0; text-align: center; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-countdown { display: none; }
        {{-- The override is a genuinely different moment from a decline (mx51's own prompt
             literally asks whether it went through — the outcome is unknown, not negative), so
             none of the "Payment Declined" branding (header text/icon swap, big X, decline hint)
             applies here even though the status box also uses the 'error' tint for both. These
             rules win over the .error-driven ones above whenever the override is visible. --}}
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #a70918 0%, #d95f6b 100%); }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-title-error, .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-icon-error { display: none; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-title-default, .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-icon-default { display: inline-block; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-status-box, .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-decline-hint { display: none; }
        /* ---------- Bookings + New booking views ---------- */
        .pos-booking-pane { display: none; flex: 1; min-height: 0; gap: 16px; padding: 16px; }
        .pos-booking-pane.active { display: flex; }
        .bk-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 12px; min-height: 0; }
        .bk-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .bk-title { margin: 0 auto 0 8px; font-size: 17px; }
        .bk-nav-btn { min-width: 44px; height: 44px; padding: 0; border-radius: 10px; border: 1px solid var(--border); background: #fff; color: var(--text-primary); font-size: 16px; display: inline-flex; align-items: center; justify-content: center; }
        .bk-nav-btn--text { padding: 0 14px; font-size: 14px; font-weight: 700; }
        .bk-main .bd-week-scroll { flex: 1; }
        .bk-panel { width: 360px; flex-shrink: 0; }
        @media (max-width: 1100px) {
            .pos-booking-pane.active { flex-direction: column; overflow-y: auto; }
            .bk-panel { width: auto; }
            .bk-main .bd-week-scroll { min-height: 420px; }
        }

        .nb-col { background: #fff; border: 1px solid var(--border); border-radius: 16px; display: flex; flex-direction: column; min-height: 0; }
        .nb-col--pooja { width: 340px; flex-shrink: 0; padding: 16px; gap: 12px; }
        .nb-col--when { flex: 1; min-width: 0; padding: 16px; gap: 14px; overflow-y: auto; }
        .nb-col--who { width: 400px; flex-shrink: 0; overflow: hidden; }
        .nb-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .nb-head h3 { margin: 0; font-size: 16px; font-weight: 800; }
        .nb-head small { font-size: 12.5px; color: var(--text-secondary); }
        .nb-step { width: 26px; height: 26px; border-radius: 99px; background: #E2E8F0; color: #334155; font-size: 13px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; }
        .nb-step.is-current { background: var(--accent-blue); color: #fff; }
        .nb-step.is-done { background: var(--success); color: #fff; }
        .nb-step.is-done::after { content: '✓'; }
        .nb-step.is-done { font-size: 0; }
        .nb-step.is-done::after { font-size: 13px; }
        .nb-search { flex: none !important; }
        .nb-cats { display: flex; flex-wrap: wrap; gap: 6px; }
        .nb-cat { min-height: 34px; padding: 0 12px; border-radius: 8px; border: 1px solid var(--border); background: #fff; font-size: 12.5px; font-weight: 600; color: var(--text-primary); }
        .nb-cat.is-active { border-color: var(--accent-blue); background: var(--accent-blue); color: #fff; font-weight: 700; }
        .nb-pooja-list { flex: 1; min-height: 0; overflow-y: auto; display: flex; flex-direction: column; gap: 4px; margin: 0 -6px; padding: 0 6px; }
        .nb-pooja { display: flex; align-items: center; gap: 12px; min-height: 58px; padding: 8px 12px; text-align: left; border-radius: 10px; border: 1px solid transparent; background: #fff; color: var(--text-primary); }
        .nb-pooja:hover { background: var(--shade); }
        .nb-pooja span { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
        .nb-pooja strong { font-size: 14px; line-height: 1.3; }
        .nb-pooja small { font-size: 12px; color: var(--text-secondary); }
        .nb-pooja b { font-size: 14.5px; white-space: nowrap; }
        .nb-pooja.is-selected { border: 2px solid var(--accent-blue); background: var(--accent-blue-tint); }
        .nb-pooja--custom { border: 1px dashed #CBD5E1; }
        .nb-pooja.d-none { display: none; }
        .nb-custom { display: grid; grid-template-columns: 1fr 120px; gap: 8px; }
        .nb-custom label, .nb-new-devotee label, .nb-notes { display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #334155; }
        .nb-month-bar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .nb-month-bar strong { min-width: 140px; text-align: center; font-size: 16px; }
        .nb-month-bar .bd-legend { margin-left: auto; }
        .nb-day-head { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; }
        .nb-day-head strong { font-size: 15px; }
        .nb-day-head small { font-size: 12.5px; color: var(--text-secondary); }
        .nb-who-body { flex: 1; min-height: 0; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 18px; }
        .nb-block { display: flex; flex-direction: column; gap: 10px; }
        .nb-priests { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .nb-priest { display: flex; align-items: center; gap: 10px; min-height: 52px; padding: 6px 10px; border-radius: 12px; border: 1px solid var(--border); background: #fff; color: var(--text-primary); text-align: left; }
        .nb-priest--any { grid-column: 1 / -1; }
        .nb-priest i { width: 32px; height: 32px; flex: none; border-radius: 99px; background: #7C3AED; color: #fff; font-style: normal; font-size: 12px; font-weight: 800; display: flex; align-items: center; justify-content: center; }
        .nb-priest span { display: flex; flex-direction: column; min-width: 0; }
        .nb-priest strong { font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .nb-priest small { font-size: 11.5px; color: var(--text-secondary); }
        .nb-priest.is-selected { border: 2px solid var(--accent-blue); background: var(--accent-blue-tint); }
        .nb-priest[disabled] { background: var(--shade); color: #94A3B8; cursor: not-allowed; }
        .nb-priest[disabled] i { background: #94A3B8; }
        .nb-devotee-results { display: flex; flex-direction: column; gap: 4px; }
        .nb-devotee-results:empty { display: none; }
        .nb-devotee-hit, .nb-devotee-card { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 10px; border: 1px solid var(--border); background: #fff; text-align: left; color: var(--text-primary); }
        .nb-devotee-card { border-color: #BFDBFE; background: #F8FBFF; }
        .nb-devotee-hit span, .nb-devotee-card span { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .nb-devotee-hit small, .nb-devotee-card small { font-size: 12px; color: var(--text-secondary); }
        .nb-link { align-self: flex-start; min-height: 32px; padding: 0; border: 0; background: transparent; color: var(--accent-blue); font-size: 13px; font-weight: 700; }
        .nb-new-devotee { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .nb-new-devotee .nb-wide { grid-column: 1 / -1; }
        .nb-foot { padding: 14px 16px 16px; border-top: 1px solid var(--border); background: var(--shade); display: flex; flex-direction: column; gap: 8px; }
        .nb-summary { display: flex; flex-direction: column; gap: 3px; font-size: 13.5px; color: #475569; }
        .nb-summary div { display: flex; justify-content: space-between; gap: 10px; }
        .nb-summary strong { color: var(--text-primary); }
        .nb-label { font-size: 12px; font-weight: 700; color: #475569; }
        .nb-choice { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border-radius: 12px; border: 1px solid #CBD5E1; background: #fff; cursor: pointer; margin: 0; }
        .nb-choice input { margin-top: 3px; accent-color: var(--accent-blue); width: 18px; height: 18px; flex: none; }
        .nb-choice span { display: flex; flex-direction: column; gap: 2px; }
        .nb-choice strong { font-size: 13.5px; }
        .nb-choice small { font-size: 12px; color: #475569; }
        .nb-choice.is-active { border: 2px solid var(--accent-blue); background: var(--accent-blue-tint); }
        .nb-error { padding: 10px 12px; border-radius: 10px; background: #FEF2F2; border: 1px solid #FECACA; color: #B91C1C; font-size: 13px; font-weight: 600; }
        /* Tablet / narrow: the three steps stack, top to bottom, and the pane scrolls. */
        @media (max-width: 1240px) {
            .pos-booking-pane.nb.active { flex-direction: column; overflow-y: auto; overflow-x: hidden; }
            .nb-col { width: auto !important; flex: none !important; min-width: 0; }
            .nb-col--pooja { max-height: 380px; }
            .nb-col--when, .nb-col--who, .nb-who-body { overflow: visible; }
        }

        /* Payment / edit sheets */
        .bk-sheet-overlay { position: fixed; inset: 0; z-index: 990; background: rgba(15,23,42,0.55); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .bk-sheet-overlay[hidden] { display: none; }
        .bk-sheet { width: min(1080px, 100%); max-height: calc(100vh - 40px); display: flex; background: #fff; border-radius: 20px; box-shadow: 0 30px 80px rgba(15,23,42,0.35); overflow: hidden; }
        .bk-sheet--edit { width: min(860px, 100%); }
        .bk-sheet__order { width: 340px; flex: none; display: flex; flex-direction: column; gap: 6px; padding: 24px; background: var(--shade); border-right: 1px solid var(--border); overflow-y: auto; }
        .bk-sheet__order h2 { margin: 8px 0 0; font-size: 20px; font-weight: 800; }
        .bk-sheet__order p { margin: 0; font-size: 13px; color: var(--text-secondary); }
        .bk-sheet__lines { margin: 14px 0 0; display: flex; flex-direction: column; gap: 10px; font-size: 13.5px; }
        .bk-sheet__lines div { display: flex; justify-content: space-between; gap: 12px; }
        .bk-sheet__lines dt { font-weight: 500; color: var(--text-secondary); }
        .bk-sheet__lines dd { margin: 0; font-weight: 600; text-align: right; }
        .bk-sheet__total { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: baseline; }
        .bk-sheet__total span { font-weight: 800; }
        .bk-sheet__total strong { font-size: 30px; font-weight: 800; }
        .bk-sheet__note { margin-top: auto !important; padding-top: 14px; }
        .bk-sheet__pay { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 16px; padding: 24px 28px; overflow-y: auto; }
        .bk-sheet__head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .bk-sheet__head h2 { margin: 0; font-size: 20px; font-weight: 800; }
        .bk-terminal { font-size: 12.5px; font-weight: 600; color: #166534; }
        .bk-methods { display: flex; gap: 8px; }
        .bk-method { flex: 1; min-height: 64px; border-radius: 14px; border: 1px solid #CBD5E1; background: #fff; color: var(--text-primary); font-size: 15px; font-weight: 700; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; }
        .bk-method i { font-size: 1.15rem; }
        .bk-method.is-active { border: 2px solid var(--accent-blue); background: var(--accent-blue-tint); color: #1D4ED8; font-weight: 800; }
        .bk-method[disabled] { opacity: .45; cursor: not-allowed; }
        .bk-cash { display: flex; gap: 24px; }
        .bk-cash__left { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 12px; }
        .bk-cash__received { height: 64px; padding: 0 16px; border: 2px solid var(--accent-blue); border-radius: 12px; display: flex; align-items: center; font-size: 30px; font-weight: 800; }
        .bk-quick { display: flex; gap: 8px; }
        .bk-quick button { flex: 1; min-height: 48px; border-radius: 10px; border: 1px solid #CBD5E1; background: #fff; font-weight: 700; color: var(--text-primary); }
        .bk-change { padding: 18px; border-radius: 14px; background: #F0FDF4; border: 1px solid #BBF7D0; display: flex; justify-content: space-between; align-items: baseline; color: #166534; }
        .bk-change span { font-weight: 800; font-size: 15px; }
        .bk-change strong { font-size: 32px; font-weight: 800; }
        .bk-change.is-short { background: #FEF2F2; border-color: #FECACA; color: #B91C1C; }
        .bk-keypad { width: 270px; flex: none; display: grid; grid-template-columns: repeat(3, 1fr); grid-auto-rows: 64px; gap: 8px; }
        .bk-keypad button { border-radius: 14px; border: 1px solid var(--border); background: var(--shade); font-size: 24px; font-weight: 700; color: var(--text-primary); }
        .bk-info { margin: 0; padding: 14px; border-radius: 12px; background: var(--shade); border: 1px solid var(--border); font-size: 14px; line-height: 1.5; color: #334155; }
        .bk-sheet__actions { display: flex; gap: 10px; margin-top: auto; }
        .bk-sheet__actions .bd-btn { width: 160px; min-height: 60px; }
        .bk-complete { flex: 1; background: var(--success) !important; box-shadow: none; }
        .bk-edit-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 860px) {
            .bk-sheet { flex-direction: column; overflow-y: auto; }
            .bk-sheet__order { width: auto; border-right: 0; border-bottom: 1px solid var(--border); }
            .bk-cash { flex-direction: column; }
            .bk-keypad { width: 100%; }
            .bk-edit-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    @include('partials.test-banner')

    {{-- Top bar: one switch between the counter's jobs. Till / Terminal / Account sit on
         the right. Every switchable view is a .pos-nav-item[data-view] driven by
         setActiveView() below. --}}
    <nav class="pos-side-nav" id="posSideNav" aria-label="Counter">
        <div class="pos-brand">
            <span class="pos-brand-mark">
                @if($temple['logo'] ?? null)<img src="{{ $temple['logo'] }}" alt="">@else{{ mb_substr($temple['name'] ?? 'S', 0, 1) }}@endif
            </span>
            <span class="pos-brand-text"><strong>{{ $temple['admin_logo_text'] ?? 'Counter' }} Counter</strong><span>{{ auth()->user()->name }}</span></span>
        </div>
        <div class="pos-side-nav-items">
            <button type="button" class="pos-nav-item active" data-view="archana"><i class="bi bi-flower1"></i>Archana &amp; tickets</button>
            @if($canViewBookings)
            <button type="button" class="pos-nav-item" data-view="bookings"><i class="bi bi-calendar-week"></i>Bookings <span class="pos-nav-badge" id="posToCollectBadge"></span></button>
            @endif
            @if($canCreateBookings)
            <button type="button" class="pos-nav-item" data-view="new-booking"><i class="bi bi-plus-lg"></i>New booking</button>
            @endif
        </div>
        <div class="pos-nav-tools">
            @if($canSettleCash)
            <button type="button" class="pos-nav-item" data-view="till" title="Till"><i class="bi bi-cash-stack"></i><span class="pos-nav-label">Till</span></button>
            @endif
            {{-- Always visible, paired or not — the one way into terminal pairing a counter
                 user can always reach (see EftTerminalAccess). The dot flags that nothing is
                 paired yet. --}}
            <button type="button" class="pos-nav-item" id="posEftSettingsTopbarBtn" data-view="eft-settings" title="EFT Terminal Settings"><i class="bi bi-credit-card-2-front-fill"></i><span class="pos-nav-label">Terminal</span></button>
            <div class="pos-nav-user-wrap">
                <button type="button" class="pos-nav-item" id="posNavUserBtn" title="Account"><i class="bi bi-person-fill"></i><span class="pos-nav-label">Account</span></button>
                <div class="pos-user-flyout" id="posUserFlyout">
                    @if($canManagePosPin)
                    <a href="{{ route('pos.pin.edit') }}"><i class="bi bi-grid-3x3-gap-fill"></i>Manage POS PIN</a>
                    @endif
                    {{-- Only inside the SSVK Counter Android app: its server and printer settings. --}}
                    <a href="#" id="posAppSettingsLink" hidden><i class="bi bi-phone"></i>App settings</a>
                    {{-- Reloads the counter if something looks stuck (handy in the app, which has no address bar). --}}
                    <a href="#" onclick="event.preventDefault(); window.location.reload();"><i class="bi bi-arrow-clockwise"></i>Reload page</a>
                    <a href="{{ route('logout', ['from' => 'pos']) }}" id="posLogoutLink"><i class="bi bi-box-arrow-right"></i>Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <div class="pos-app-shell">
    <div class="pos-body">
        <div class="pos-items-pane">
            <div class="pos-view-header">
                <h2 id="posViewHeaderTitle">Archana &amp; tickets</h2>
                <span class="pos-view-hint">Tap a ticket to add it · tap again for more</span>
                <div class="pos-items-search">
                    <i class="bi bi-search"></i>
                    <input type="text" id="posItemsSearch" class="form-control" placeholder="Find a ticket">
                </div>
            </div>

            {{-- Only a handful of tickets, so no categories — every ticket on one screen. --}}
            <div id="itemsGrid">
                <div class="pos-menu-panel" data-menu="archana">
                    <div class="pos-category-section" data-category="">
                        <div class="pos-category-tiles">
                            @forelse($tickets as $ticket)
                            @php $accent = $ticket->background_color ?: '#1B3A6B'; @endphp
                            <button type="button" class="pos-item-tile" data-type="ticket" data-id="{{ $ticket->id }}" data-name="{{ $ticket->name }}" data-price="{{ $ticket->price }}"
                                style="--tile-accent: {{ $accent }};">
                                <span class="tile-qty-badge">0</span>
                                <span class="tile-icon">
                                    @if($ticket->image)
                                    <img src="{{ $ticket->image }}" alt="">
                                    @else
                                    <i class="bi bi-flower1"></i>
                                    @endif
                                </span>
                                <span class="tile-name">{{ $ticket->name }}</span>
                                @if($ticket->description)
                                <span class="tile-description">{{ $ticket->description }}</span>
                                @endif
                                <span class="tile-price-badge">{{ $temple['currency'] ?? '' }} {{ number_format($ticket->price, 2) }}</span>
                            </button>
                            @empty
                            <p class="text-muted text-center py-4">No active ticket types — add one in the Ticket Console.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
            <p class="pos-items-empty text-muted text-center py-4 d-none" id="posItemsEmpty">Nothing matches your search.</p>
        </div>

        <div class="pos-cart-pane">
            <div class="pos-cart-header" id="cartHeaderToggle">
                <i class="bi bi-receipt me-2"></i>Current order
                <span class="pos-cart-header-summary" id="cartHeaderSummary"></span>
                <i class="bi bi-chevron-up pos-cart-header-chevron"></i>
            </div>
            <div class="pos-cart-list" id="cartList">
                <div class="pos-cart-empty" id="cartEmptyMsg">Tap a ticket to add it to the order.</div>
            </div>
            <div class="pos-cart-footer">
                <div class="cart-total-row"><span>Total</span><span id="cartTotal">{{ $temple['currency'] ?? '' }} 0.00</span></div>

                <div class="pos-row two-col">
                    <div>
                        <label class="pos-field-label">Name</label>
                        <input type="text" class="pos-input" id="ticketCustomerName" placeholder="Optional" autocomplete="off">
                    </div>
                    <div>
                        <label class="pos-field-label">Mobile</label>
                        <input type="text" class="pos-input" id="ticketCustomerMobile" placeholder="Optional" autocomplete="off">
                    </div>
                </div>

                <div class="pos-method-row pos-method-row-equal" id="posMethodRow"></div>

                <div class="pos-actions-main-row">
                    {{-- Which terminal a sale charges to is now set once from the EFT Terminal
                         Settings icon in the topbar (or the Pooja Portal's own "This Computer's
                         EFT Terminal" picker) — not re-picked per sale here. The PAY button's
                         own label already names the active terminal (see updatePosSaveBtnLabel()
                         in the script below), so the operator always sees it without a second
                         control to tap. --}}
                    @if($canSell)
                    <button type="button" class="pos-save-btn" id="posSaveBtn"><i class="bi bi-credit-card-2-front-fill me-2"></i>PAY {{ $temple['currency'] ?? '' }} 0.00</button>
                    @else
                    <button type="button" class="pos-save-btn" disabled title="View-only access"><i class="bi bi-eye-fill me-2"></i>View Only</button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Till — the old Settle Till modal's figures, now their own full view instead of a
         popup (see the Till side-nav item's click handler below, which also re-fetches
         these figures every time the view is opened, exactly as the old modal did on
         show.bs.modal). --}}
    @if($canSettleCash)
    <div class="pos-till-pane" id="posTillPane">
        <div id="posTillPaneBody">
            @include('admin.partials.cash-settlement-pane', ['context' => 'pos', 'scope' => 'tickets', 'eventId' => null, 'cashPreview' => $cashPreview, 'cashBankings' => $cashBankings, 'cashSettlements' => $cashSettlements, 'canViewCashHistory' => $canViewCashHistory, 'temple' => $temple])
        </div>
    </div>
    @endif

    {{-- Bookings — the week's pooja bookings for the counter. What the counter can do
         depends on the status: awaiting the priest → change, cancel or confirm (the priest
         agreed); confirmed → take payment. Changing a confirmed booking is done by the
         office in the main portal. --}}
    @if($canViewBookings)
    <div class="pos-booking-pane" id="posBookingsPane">
        <div class="bk-main">
            <div class="bk-toolbar">
                <button type="button" class="bk-nav-btn" id="bkPrevWeek" aria-label="Previous week"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="bk-nav-btn bk-nav-btn--text" id="bkThisWeek">This week</button>
                <button type="button" class="bk-nav-btn" id="bkNextWeek" aria-label="Next week"><i class="bi bi-chevron-right"></i></button>
                <strong class="bk-title" id="bkWeekTitle">This week</strong>
                <div class="bd-filters" id="bkFilters">
                    <button type="button" class="bd-filter is-active" data-filter="all"><i></i>All <span data-count="all"></span></button>
                    <button type="button" class="bd-filter" data-filter="awaiting"><i></i>Awaiting priest <span data-count="awaiting"></span></button>
                    <button type="button" class="bd-filter" data-filter="to_collect"><i></i>To collect <span data-count="to_collect"></span></button>
                    <button type="button" class="bd-filter" data-filter="paid"><i></i>Paid <span data-count="paid"></span></button>
                </div>
            </div>
            <div class="bd-week-scroll" id="bkWeek"><p class="bd-empty">Loading the week…</p></div>
        </div>
        <aside class="bd-panel bk-panel" id="bkPanel" aria-live="polite">
            <p class="bd-panel__empty">Tap a booking to see it here.<br><br><strong>Awaiting priest</strong> — change it, cancel it, or confirm it once the priest agrees.<br><strong>To collect</strong> — confirmed; take the payment.</p>
        </aside>
    </div>
    @endif

    {{-- New booking — three steps side by side instead of one long form: the pooja, then
         the date and an open slot (live availability), then the priest and devotee. Ends
         with either "priest agreed — confirm & take payment" or "ask the priest later". --}}
    @if($canCreateBookings)
    <div class="pos-booking-pane nb" id="posNewBookingPane">
        <section class="nb-col nb-col--pooja" aria-label="Choose the pooja">
            <header class="nb-head"><span class="nb-step" data-step="pooja">1</span><h3>Pooja</h3></header>
            <div class="pos-items-search nb-search"><i class="bi bi-search"></i><input type="text" id="nbPoojaSearch" class="form-control" placeholder="Find a pooja" autocomplete="off"></div>
            <div class="nb-cats" id="nbPoojaCats">
                <button type="button" class="nb-cat is-active" data-cat="">All</button>
                @foreach($bookingPoojas->pluck('category')->filter()->unique()->sort() as $cat)
                <button type="button" class="nb-cat" data-cat="{{ $cat }}">{{ $cat }}</button>
                @endforeach
            </div>
            <div class="nb-pooja-list" id="nbPoojaList">
                @foreach($bookingPoojas as $pooja)
                <button type="button" class="nb-pooja" data-id="{{ $pooja->pooja_id }}" data-name="{{ $pooja->pooja_name }}" data-fee="{{ $pooja->pooja_fee }}" data-minutes="{{ \App\Services\BookingSlots::durationMinutes($pooja) }}" data-cat="{{ $pooja->category }}">
                    <span><strong>{{ $pooja->pooja_name }}</strong><small>{{ \App\Services\BookingSlots::durationMinutes($pooja) }} min</small></span>
                    <b>{{ $temple['currency'] ?? '' }} {{ number_format($pooja->pooja_fee, 2) }}</b>
                </button>
                @endforeach
                <button type="button" class="nb-pooja nb-pooja--custom" data-custom="1" data-name="Custom pooja" data-fee="0" data-minutes="{{ \App\Services\BookingSlots::slotMinutes() }}" data-cat="">
                    <span><strong>Custom pooja</strong><small>Not in the list — describe it and set the fee</small></span>
                    <b><i class="bi bi-plus-lg"></i></b>
                </button>
                <p class="bd-empty d-none" id="nbPoojaEmpty">No pooja matches.</p>
            </div>
            <div class="nb-custom d-none" id="nbCustomFields">
                <label>What is it?<input type="text" id="nbCustomLabel" class="pos-input" maxlength="255" placeholder="e.g. House blessing"></label>
                <label>Fee ({{ $temple['currency'] ?? '' }})<input type="number" id="nbCustomFee" class="pos-input" min="0" step="0.01" placeholder="0.00"></label>
            </div>
        </section>

        <section class="nb-col nb-col--when" aria-label="Choose the date and time">
            <header class="nb-head"><span class="nb-step" data-step="when">2</span><h3>Date &amp; time</h3><small id="nbWhenHint">Pick a pooja first</small></header>
            <div class="nb-month-bar">
                <button type="button" class="bk-nav-btn" id="nbPrevMonth" aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
                <strong id="nbMonthTitle"></strong>
                <button type="button" class="bk-nav-btn" id="nbNextMonth" aria-label="Next month"><i class="bi bi-chevron-right"></i></button>
                <div class="bd-legend"><span><i></i>Open</span><span><i class="few"></i>Few left</span><span><i class="full"></i>Full / closed</span></div>
            </div>
            <div id="nbMonth"></div>
            <div class="nb-day-head"><strong id="nbDayLabel">Choose a day</strong><small id="nbDaySummary"></small></div>
            <div id="nbSlots"><p class="bd-empty">Pick a day to see its open slots.</p></div>
        </section>

        <aside class="nb-col nb-col--who" aria-label="Priest, devotee and confirmation">
            <div class="nb-who-body">
                <div class="nb-block">
                    <header class="nb-head"><span class="nb-step" data-step="priest">3</span><h3>Priest</h3><small id="nbPriestHint"></small></header>
                    <div class="nb-priests" id="nbPriests"><p class="bd-empty">Pick a time to see who is free.</p></div>
                </div>
                <div class="nb-block">
                    <header class="nb-head"><span class="nb-step" data-step="devotee">4</span><h3>Devotee</h3></header>
                    <div class="pos-items-search nb-search"><i class="bi bi-search"></i><input type="text" id="nbDevoteeSearch" class="form-control" placeholder="Name or phone" autocomplete="off"></div>
                    <div class="nb-devotee-results" id="nbDevoteeResults"></div>
                    <div class="nb-devotee-card d-none" id="nbDevoteeSelected"></div>
                    <button type="button" class="nb-link" id="nbNewDevoteeBtn">+ New devotee</button>
                    <div class="nb-new-devotee d-none" id="nbNewDevotee">
                        <label>Name<input type="text" id="nbDevName" class="pos-input" maxlength="255" autocomplete="off"></label>
                        <label>Mobile<input type="tel" id="nbDevMobile" class="pos-input" inputmode="numeric" maxlength="10" placeholder="10 digits" autocomplete="off"></label>
                        <label class="nb-wide">Email<input type="email" id="nbDevEmail" class="pos-input" maxlength="255" placeholder="For their confirmation" autocomplete="off"></label>
                    </div>
                    <label class="nb-notes">Names, gothram, nakshatram for the priest<textarea id="nbNotes" class="pos-input" rows="2" maxlength="2000" placeholder="Optional"></textarea></label>
                </div>
            </div>
            <footer class="nb-foot">
                <div class="nb-summary" id="nbSummary"><span>Choose a pooja, a time and the devotee.</span></div>
                <span class="nb-label">How is the priest confirming?</span>
                <label class="nb-choice is-active"><input type="radio" name="nbConfirm" value="now" checked><span><strong>Priest agreed just now</strong><small>In person or by phone · confirm and take the payment</small></span></label>
                <label class="nb-choice"><input type="radio" name="nbConfirm" value="later"><span><strong>Ask the priest later</strong><small>Held as Awaiting priest · payment once confirmed</small></span></label>
                <div class="nb-error d-none" id="nbError" role="alert"></div>
                <button type="button" class="pos-save-btn" id="nbSubmit" disabled>Confirm &amp; take payment</button>
            </footer>
        </aside>
    </div>
    @endif

    {{-- EFT Terminal Settings — the same pairing/settings page, now its own full view
         (loaded in an iframe, exactly as the old popup did) instead of a popup over the
         rest of the page. Lazy-loaded on first visit (see setActiveView() below) rather
         than on every page load, and the whole page reloads on leaving this view if the
         iframe ever navigated away from blank — the simplest reliable way to reflect
         whatever changed (a new terminal, a fresh pairing) in this page's own terminal
         list/picker, which is otherwise baked into server-rendered HTML or a JS array
         from page load. --}}
    <div class="pos-eft-settings-pane" id="posEftSettingsPane">
        <div class="pos-view-header"><h2><i class="bi bi-credit-card-2-front-fill me-2"></i>Terminal Settings</h2></div>
        <div class="pos-iframe-wrap">
            <div class="pos-iframe-loading active" id="posEftSettingsLoading">
                <div class="pos-iframe-spinner"></div>
                <span>Loading terminal settings…</span>
            </div>
            <iframe id="posEftSettingsFrame" src="about:blank" title="EFT Terminal Settings"></iframe>
        </div>
    </div>
    </div>

    <div class="pos-toast" id="posToast"></div>

    <div class="pos-warning-overlay" id="posWarningOverlay">
        <div class="pos-warning-popup">
            <div class="pos-warning-icon"><i class="bi bi-exclamation-triangle-fill"></i></div>
            <div class="pos-warning-body">
                <div class="pos-warning-message" id="posWarningMessage"></div>
                <button type="button" class="pos-warning-ok-btn" id="posWarningOkBtn">OK</button>
            </div>
        </div>
    </div>

    <div id="eftResumeBanner" style="display:none; position:fixed; top:0; left:0; right:0; z-index:2000; background:#7a1f1f; color:#fff; padding:12px 18px; align-items:center; gap:14px; flex-wrap:wrap; justify-content:center;">
        <span id="eftResumeBannerText"></span>
        <button type="button" id="eftResumeBannerDismissBtn" style="background:transparent; color:#fff; border:1px solid #fff; border-radius:8px; padding:6px 16px;">Dismiss</button>
    </div>

    <!-- Quantity picker — opened by tapping an item tile -->
    <div class="qty-modal-overlay" id="qtyModalOverlay">
        <div class="qty-modal">
            <div class="qty-modal-header" id="qtyModalTitle">Ticket</div>
            <div class="qty-modal-body">
                <div class="qty-modal-price" id="qtyModalPrice"></div>
                <div class="qty-modal-controls">
                    <button type="button" class="qty-modal-btn qty-modal-btn-minus" id="qtyModalMinus"><i class="bi bi-dash-lg"></i></button>
                    <span class="qty-modal-value" id="qtyModalValue">1</span>
                    <button type="button" class="qty-modal-btn qty-modal-btn-plus" id="qtyModalPlus"><i class="bi bi-plus-lg"></i></button>
                </div>
                <div class="qty-modal-actions">
                    <button type="button" class="qty-modal-cancel" id="qtyModalCancel">Cancel</button>
                    <button type="button" class="qty-modal-confirm" id="qtyModalConfirm">Add to Order</button>
                </div>
            </div>
        </div>
    </div>


    <div class="eft-modal-overlay" id="eftModalOverlay">
        <div class="eft-modal" role="dialog" aria-modal="true" aria-labelledby="eftModalHeaderTitle">
            <div class="eft-modal-header" id="eftModalHeaderTitle">
                <i class="bi bi-credit-card-2-front-fill me-2 eft-modal-header-icon-default"></i>
                <i class="bi bi-credit-card-2-front-fill me-2 eft-modal-header-icon-error"></i>
                <span class="eft-modal-header-title-default">Card Payment</span>
                <span class="eft-modal-header-title-error" id="eftModalHeaderTitleError">Payment Declined</span>
            </div>
            <div class="eft-modal-body">
                <div class="eft-modal-amount" id="eftModalAmount">{{ $temple['currency'] ?? '' }} 0.00</div>
                <div class="eft-modal-status-box pending" id="eftModalStatusBox">
                    <div class="eft-modal-payment-anim">
                        <i class="bi bi-credit-card-2-front-fill"></i>
                        <div class="eft-modal-payment-anim-dots">
                            <span class="eft-modal-payment-anim-dot"></span>
                            <span class="eft-modal-payment-anim-dot"></span>
                            <span class="eft-modal-payment-anim-dot"></span>
                        </div>
                    </div>
                    <i class="bi bi-check-circle-fill eft-modal-status-icon icon-success"></i>
                    <i class="bi bi-x-circle-fill eft-modal-status-icon icon-error"></i>
                    <span class="eft-modal-status-divider"></span>
                    <div class="eft-modal-status-text">
                        <span class="eft-modal-status-line" id="eftModalStatusLine1">Starting…</span>
                        <span class="eft-modal-status-line" id="eftModalStatusLine2"></span>
                    </div>
                </div>
                <p class="eft-modal-decline-hint">Please check your card details and try again, or use a different payment method.</p>
                <div class="eft-modal-keys" id="eftModalKeys">
                    <button type="button" class="eft-modal-key-btn key-yes" id="eftModalKeyYes">Yes</button>
                    <button type="button" class="eft-modal-key-btn key-ok" id="eftModalKeyOk">OK</button>
                    <button type="button" class="eft-modal-key-btn key-no" id="eftModalKeyNo">No</button>
                    <button type="button" class="eft-modal-key-btn key-authorise" id="eftModalKeyAuthorise">Authorise</button>
                </div>
                <!-- CBA Smart Terminal (mx51 SCI) — dynamic Action Framework elements for
                     whichever step the terminal is currently on (text/button/input/image). -->
                <div id="eftModalActionFramework" hidden></div>
                <div class="eft-modal-override" id="eftModalOverride" hidden>
                    <div id="eftModalOverrideQuestion">
                        <div class="eft-modal-override-icon"><i class="bi bi-exclamation-lg"></i></div>
                        <div class="eft-modal-override-title">Unknown transaction status</div>
                        <p class="eft-modal-override-subtitle">Was the transaction successful on the Eftpos terminal?</p>
                        <div class="eft-modal-override-actions">
                            <button type="button" class="eft-override-btn eft-override-yes" id="eftModalOverrideYes">Yes</button>
                            <button type="button" class="eft-override-btn eft-override-no" id="eftModalOverrideNo">No</button>
                        </div>
                    </div>
                    {{-- Replaces the question above the instant Yes/No is tapped — disabling the
                         buttons alone gave no visible sign the tap had registered. --}}
                    <p class="eft-modal-override-saving" id="eftModalOverrideSaving" hidden>Recording the transaction…</p>
                    {{-- Kept in the DOM (JS still references it) but not part of this simplified
                         prompt — a forced Yes/No decision, not an option to keep deferring it. --}}
                    <button type="button" class="eft-modal-cancel-btn" id="eftModalOverrideKeepWaiting" hidden>Keep Waiting</button>
                </div>
                <button type="button" class="eft-modal-cancel-btn" id="eftModalCancelBtn">Cancel Payment</button>
                {{-- Tiny caption, not a second line inside the status box above — a plain "still
                     watching" indicator, not something that reads as part of the terminal's own
                     message. --}}
                <p class="eft-modal-countdown" id="eftModalCountdown"></p>
            </div>
        </div>
    </div>

    {{-- Take payment for a confirmed pooja booking — the counter stays dimmed behind it.
         Cash (with change), Card (sent straight to this station's terminal) or Bank
         transfer. --}}
    @if($canViewBookings)
    <div class="bk-sheet-overlay" id="bkPaySheet" hidden>
        <div class="bk-sheet" role="dialog" aria-modal="true" aria-labelledby="bkPayHeading">
            <section class="bk-sheet__order">
                <button type="button" class="nb-link" id="bkPayBack">‹ Back</button>
                <h2 id="bkPayTitle">Pooja</h2>
                <p id="bkPayMeta"></p>
                <dl class="bk-sheet__lines" id="bkPayLines"></dl>
                <div class="bk-sheet__total"><span>To pay</span><strong id="bkPayAmount"></strong></div>
                <p class="bk-sheet__note">The devotee is emailed their confirmation and receipt once it's paid.</p>
            </section>
            <section class="bk-sheet__pay">
                <div class="bk-sheet__head">
                    <h2 id="bkPayHeading">Take payment</h2>
                    <span class="bk-terminal" id="bkPayTerminal"></span>
                </div>
                <div class="bk-methods" id="bkPayMethods">
                    <button type="button" class="bk-method is-active" data-method="Cash"><i class="bi bi-cash-coin"></i>Cash</button>
                    <button type="button" class="bk-method" data-method="EFT Terminal"><i class="bi bi-credit-card-2-front-fill"></i>Card</button>
                    <button type="button" class="bk-method" data-method="Bank Transfer"><i class="bi bi-bank2"></i>Bank transfer</button>
                </div>
                <div class="bk-pay-body" data-panel="Cash">
                    <div class="bk-cash">
                        <div class="bk-cash__left">
                            <span class="nb-label">Cash received</span>
                            <div class="bk-cash__received" id="bkCashReceived">0.00</div>
                            <div class="bk-quick" id="bkQuick"></div>
                            <div class="bk-change" id="bkChangeBox"><span>Change to give</span><strong id="bkChange">0.00</strong></div>
                        </div>
                        <div class="bk-keypad" id="bkKeypad">
                            @foreach(['1','2','3','4','5','6','7','8','9','.','0','⌫'] as $k)
                            <button type="button" data-key="{{ $k }}">{{ $k }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="bk-pay-body" data-panel="EFT Terminal" hidden>
                    <p class="bk-info" id="bkCardInfo"></p>
                </div>
                <div class="bk-pay-body" data-panel="Bank Transfer" hidden>
                    <label class="nb-notes">Transfer reference (optional)<input type="text" id="bkBankRef" class="pos-input" maxlength="100" placeholder="e.g. the bank's receipt number"></label>
                    <p class="bk-info">Only complete this once the transfer has reached the temple's account.</p>
                </div>
                <div class="nb-error d-none" id="bkPayError" role="alert"></div>
                <div class="bk-sheet__actions">
                    <button type="button" class="bd-btn" id="bkPayCancel">Not now</button>
                    <button type="button" class="pos-save-btn bk-complete" id="bkPayComplete">Complete</button>
                </div>
            </section>
        </div>
    </div>

    {{-- Change a booking that's still awaiting the priest: day, time, priest, notes. --}}
    <div class="bk-sheet-overlay" id="bkEditSheet" hidden>
        <div class="bk-sheet bk-sheet--edit" role="dialog" aria-modal="true" aria-labelledby="bkEditHeading">
            <section class="bk-sheet__pay">
                <div class="bk-sheet__head"><h2 id="bkEditHeading">Change booking</h2><span id="bkEditPooja"></span></div>
                <div class="bk-edit-grid">
                    <div>
                        <div class="nb-month-bar">
                            <button type="button" class="bk-nav-btn" id="bkEditPrevMonth" aria-label="Previous month"><i class="bi bi-chevron-left"></i></button>
                            <strong id="bkEditMonthTitle"></strong>
                            <button type="button" class="bk-nav-btn" id="bkEditNextMonth" aria-label="Next month"><i class="bi bi-chevron-right"></i></button>
                        </div>
                        <div id="bkEditMonth"></div>
                    </div>
                    <div>
                        <div class="nb-day-head"><strong id="bkEditDayLabel"></strong></div>
                        <div id="bkEditSlots"></div>
                        <label class="nb-notes">Priest
                            <select id="bkEditPriest" class="pos-input"><option value="">No priest yet</option>
                                @foreach($bookingPriests as $priest)<option value="{{ $priest->priest_id }}">{{ $priest->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="nb-notes">Notes for the priest<textarea id="bkEditNotes" class="pos-input" rows="3" maxlength="2000"></textarea></label>
                    </div>
                </div>
                <div class="nb-error d-none" id="bkEditError" role="alert"></div>
                <div class="bk-sheet__actions">
                    <button type="button" class="bd-btn" id="bkEditCancel">Close</button>
                    <button type="button" class="pos-save-btn bk-complete" id="bkEditSave">Save changes</button>
                </div>
            </section>
        </div>
    </div>
    @endif

    {{-- A real popup (not the corner toast) for a finished booking or payment, so it reads
         as a deliberate confirmation. --}}
    <div class="modal fade" id="bookingSuccessModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 18px; border: none; text-align: center;">
                <div class="modal-body px-4 py-5">
                    <div style="width: 64px; height: 64px; margin: 0 auto 18px; border-radius: 50%; background: #dcfce7; display: flex; align-items: center; justify-content: center;">
                        <i class="bi bi-check-lg" style="font-size: 2.2rem; color: #16a34a;"></i>
                    </div>
                    <h5 class="fw-bold mb-2" id="bookingSuccessTitle">Booking Confirmed</h5>
                    <p class="text-muted mb-4" id="bookingSuccessMessage"></p>
                    <div class="d-flex gap-2">
                        <a href="#" target="_blank" class="bd-btn flex-fill d-none" id="bookingSuccessReceipt">Print receipt</a>
                        <button type="button" class="pos-save-btn flex-fill" data-bs-dismiss="modal">OK</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    {{-- ?v= busts the browser's (and any CDN's) 7-day Cache-Control on this static file --
         otherwise a fix shipped here never reaches an already-open POS tab or a browser
         that cached the old copy days ago, since nothing about the <script> tag itself
         changes between deploys. --}}
    <script src="{{ asset('js/sci-action-framework.js') }}?v={{ @filemtime(public_path('js/sci-action-framework.js')) }}"></script>
    <script src="{{ asset('js/print-agent.js') }}?v={{ @filemtime(public_path('js/print-agent.js')) }}"></script>
    @php
        $pendingEftRecoveryForJs = $pendingEftRecovery ? [
            'sessionId' => $pendingEftRecovery->linkly_session_id,
            'clientRef' => $pendingEftRecovery->client_ref,
            'amount' => (float) $pendingEftRecovery->amount,
            'name' => $pendingEftRecovery->meta['customer_name'] ?? 'Customer',
            'email' => $pendingEftRecovery->meta['email'] ?? '',
            'mobile' => $pendingEftRecovery->meta['mobile'] ?? '',
        ] : null;
    @endphp
    <script>
        // A session that expires while this POS page is left open only ever surfaces to a
        // background fetch() (the various polling/save calls below) as a plain 401 JSON body
        // — Laravel's default unauthenticated() handler never redirects a request that
        // expects JSON. Reloading the page turns that into a normal full-page navigation,
        // which (now unauthenticated) is what actually triggers the server-side redirect to
        // the POS login screen — see Authenticate::redirectUsing() in AppServiceProvider.
        (function () {
            const nativeFetch = window.fetch;
            window.fetch = function () {
                return nativeFetch.apply(this, arguments).then(function (res) {
                    if (res.status === 401) { window.location.reload(); }
                    return res;
                });
            };
        })();

        const CSRF_TOKEN = @json(csrf_token());
        const STORE_ORDER_URL = @json(route('admin.tickets.storeOrder'));
        const EFT_CHARGE_START_URL = @json(route('admin.eft.charge.start'));
        const EFT_CHARGE_STATUS_URL_BASE = @json(url('/admin/eft/charge/status'));
        const EFT_CHARGE_CANCEL_URL_BASE = @json(url('/admin/eft/charge/cancel'));
        const EFT_CHARGE_SENDKEY_URL_BASE = @json(url('/admin/eft/charge/sendkey'));
        const CURRENCY_CODE = @json($temple['currency'] ?? '');
        const CAN_SELL = @json($canSell);
        const PENDING_EFT_RECOVERY = @json($pendingEftRecoveryForJs);
        // Server-rendered once at page load — which terminal to use is resolved from this
        // (loadSelectedTerminalId()) and never re-fetched live on this page anymore; the
        // live pairing check now happens only on the actual EFT Terminal Settings screen.
        const EFT_TERMINALS = @json($eftTerminalsForJs);
        const CBA_SCI_CHARGE_START_URL = @json(route('admin.cba-sci.charge.start'));
        const CBA_SCI_CHARGE_STATUS_URL_BASE = @json(url('/admin/cba-sci/charge/status'));
        const CBA_SCI_CHARGE_ACTION_URL_BASE = @json(url('/admin/cba-sci/charge/action'));
        const CBA_SCI_CHARGE_CANCEL_URL_BASE = @json(url('/admin/cba-sci/charge/cancel'));
        const CBA_SCI_CHARGE_OVERRIDE_URL_BASE = @json(url('/admin/cba-sci/charge/override'));
        const THERMAL_PRINT_RECEIPT_URL = @json(route('admin.thermal-print.receipt'));
        const TICKET_AUTO_PRINT_URL_BASE = @json(url('/admin/tickets/auto-print'));

        // ---------- This station's EFT terminal ----------
        // Two storage layers, deliberately, and deliberately asymmetric between read and
        // write: sessionStorage is scoped per TAB and is both read AND written by the picker
        // below — picking a terminal there changes this tab's own choice for as long as this
        // browser session lasts, and a genuinely new session (new tab, new browser, or this one
        // closed and reopened) has nothing saved, falling straight back to whatever this
        // computer is configured for. localStorage is only ever READ here, never written by the
        // picker — it holds this COMPUTER's configured default, set via the Ticket Console's
        // "This Computer's EFT Terminal" control (see ticket-console.blade.php), a separate,
        // deliberate admin action, not something an operator's in-the-moment pick should ever
        // silently overwrite. Without the sessionStorage split, reloading a tab after a
        // different tab picked a different terminal would silently move THIS tab onto that
        // other terminal too — which is what previously caused two concurrent sessions to land
        // on the same physical/virtual terminal and get rejected by Linkly as offline/
        // auto-cancelled.
        const TERMINAL_LOCAL_KEY = 'ticketPosEftTerminalId';
        const TERMINAL_SESSION_KEY = 'ticketPosEftTerminalId_tab';
        function loadSelectedTerminalId() {
            let saved = null;
            try { saved = sessionStorage.getItem(TERMINAL_SESSION_KEY); } catch (e) {}
            if (saved && EFT_TERMINALS.some(function (t) { return String(t.id) === String(saved); })) { return saved; }
            try { saved = localStorage.getItem(TERMINAL_LOCAL_KEY); } catch (e) {}
            if (saved && EFT_TERMINALS.some(function (t) { return String(t.id) === String(saved); })) { return saved; }
            const def = EFT_TERMINALS.find(function (t) { return t.is_default; }) || EFT_TERMINALS[0];
            return def ? String(def.id) : null;
        }
        let selectedTerminalId = loadSelectedTerminalId();
        function currentTerminalLabel() {
            const t = EFT_TERMINALS.find(function (t) { return String(t.id) === String(selectedTerminalId); });
            return t ? t.label : 'No terminal';
        }
        // Which terminal is "current" is resolved once from loadSelectedTerminalId() (the
        // Pooja Portal's own "This Computer's EFT Terminal" setting, or the registry default)
        // and never re-picked from this page — this just keeps the Pay button's own label in
        // sync with that, called from updatePosTerminalStatus() whenever the method changes.
        function updateTerminalStatusName() {
            if (typeof updatePosSaveBtnLabel === 'function') { updatePosSaveBtnLabel(); }
        }
        const SCI_LOGO_URL = @json(asset('images/sci-logo.jpg'));

        // ---------- Cart ----------
        let cart = {}; // ticket_id -> {id, name, price, quantity}

        function renderCart() {
            const list = document.getElementById('cartList');
            const lines = Object.values(cart);
            list.innerHTML = '';
            if (!lines.length) {
                list.innerHTML = '<div class="pos-cart-empty" id="cartEmptyMsg">Tap a ticket to add it to the order.</div>';
            } else {
                lines.forEach(function (line) {
                    const row = document.createElement('div');
                    row.className = 'cart-line';
                    row.dataset.id = line.id;
                    row.innerHTML =
                        '<div class="cart-line-info">' +
                            '<div class="cart-line-name">' + line.name + '</div>' +
                            '<div class="cart-line-unit">' + CURRENCY_CODE + ' ' + line.price.toFixed(2) + ' each</div>' +
                        '</div>' +
                        '<div class="cart-line-qty-controls">' +
                            '<button type="button" class="cart-qty-btn cart-line-minus">−</button>' +
                            '<input type="number" class="cart-qty-input cart-line-qty-input" min="0" value="' + line.quantity + '">' +
                            '<button type="button" class="cart-qty-btn cart-line-plus">+</button>' +
                        '</div>' +
                        '<div class="cart-line-total">' + (line.price * line.quantity).toFixed(2) + '</div>' +
                        '<button type="button" class="cart-line-remove"><i class="bi bi-trash-fill"></i></button>';
                    list.appendChild(row);
                });
            }

            // Scoped to ticket tiles only — pooja tiles share the .pos-item-tile base class
            // but have no .tile-qty-badge (they're not cart/quantity items), so including
            // them here throws on the missing badge and silently aborts the rest of
            // renderCart() (the cart pane never gets marked .has-items, the qty modal never
            // closes — exactly the "popup stays, cart doesn't show" symptom this fixes).
            document.querySelectorAll('.pos-item-tile[data-type="ticket"]').forEach(function (tile) {
                const id = tile.dataset.id;
                const qty = (cart[id] && cart[id].quantity) || 0;
                tile.classList.toggle('in-cart', qty > 0);
                tile.querySelector('.tile-qty-badge').textContent = qty;
            });

            // The cart panel itself only appears once there's something to check out —
            // an empty "Order" sidebar/sheet permanently on screen was dead chrome the
            // operator had to look past on every single sale.
            document.querySelector('.pos-cart-pane').classList.toggle('has-items', lines.length > 0);

            recalcCartTotal();
            updatePosSaveBtnLabel();
        }

        function recalcCartTotal() {
            let total = 0, itemCount = 0;
            Object.values(cart).forEach(function (line) { total += line.price * line.quantity; itemCount += line.quantity; });
            document.getElementById('cartTotal').textContent = CURRENCY_CODE + ' ' + total.toFixed(2);
            // Kept live even while the mobile cart sheet is collapsed, so the operator can see
            // there's something in progress without needing to open it first.
            const summary = document.getElementById('cartHeaderSummary');
            summary.textContent = itemCount ? (itemCount + (itemCount === 1 ? ' item · ' : ' items · ') + CURRENCY_CODE + ' ' + total.toFixed(2)) : '';
            return total;
        }

        document.getElementById('cartHeaderToggle').addEventListener('click', function () {
            document.querySelector('.pos-cart-pane').classList.toggle('expanded');
        });

        function setLineQuantity(id, name, price, quantity) {
            quantity = Math.max(0, quantity);
            if (quantity === 0) { delete cart[id]; }
            else { cart[id] = { id: id, name: name, price: price, quantity: quantity }; }
            renderCart();
        }

        document.getElementById('cartList').addEventListener('click', function (e) {
            const row = e.target.closest('.cart-line');
            if (!row) { return; }
            const id = row.dataset.id;
            const line = cart[id];
            if (!line) { return; }
            if (e.target.closest('.cart-line-plus')) { setLineQuantity(id, line.name, line.price, line.quantity + 1); }
            else if (e.target.closest('.cart-line-minus')) { setLineQuantity(id, line.name, line.price, line.quantity - 1); }
            else if (e.target.closest('.cart-line-remove')) { setLineQuantity(id, line.name, line.price, 0); }
        });
        document.getElementById('cartList').addEventListener('change', function (e) {
            if (!e.target.classList.contains('cart-line-qty-input')) { return; }
            const row = e.target.closest('.cart-line');
            const id = row.dataset.id;
            const line = cart[id];
            if (!line) { return; }
            setLineQuantity(id, line.name, line.price, parseInt(e.target.value, 10) || 0);
        });

        function resetCart() {
            cart = {};
            renderCart();
            document.getElementById('ticketCustomerName').value = '';
            document.getElementById('ticketCustomerMobile').value = '';
        }
        function cartAsArray() {
            return Object.values(cart).map(function (l) { return { ticket_id: l.id, name: l.name, price: l.price, quantity: l.quantity }; });
        }

        // ---------- Quantity modal (tap-to-add) ----------
        const qtyModalOverlay = document.getElementById('qtyModalOverlay');
        let qtyModalTicket = null;
        function openQtyModal(tile) {
            if (!CAN_SELL) { return; }
            const id = tile.dataset.id;
            qtyModalTicket = { id: id, name: tile.dataset.name, price: parseFloat(tile.dataset.price) };
            document.getElementById('qtyModalTitle').textContent = qtyModalTicket.name;
            document.getElementById('qtyModalPrice').textContent = CURRENCY_CODE + ' ' + qtyModalTicket.price.toFixed(2) + ' each';
            document.getElementById('qtyModalValue').textContent = (cart[id] && cart[id].quantity) || 1;
            qtyModalOverlay.classList.add('active');
        }
        document.getElementById('itemsGrid').addEventListener('click', function (e) {
            const tile = e.target.closest('.pos-item-tile');
            if (!tile) { return; }
            openQtyModal(tile);
        });

        // Side nav (Archana / Poojas / Till) + per-menu category tabs + search — plain
        // client-side show/hide, same "no server round-trip for something this cheap"
        // approach as the cart/quantity logic already on this page. Archana and Poojas
        // never share a grid or a category-tab bar; switching the view swaps both the
        // visible panel and which tab bar applies. Within a panel, each category is its
        // own labeled section — a whole section (not just its tiles) hides once nothing
        // in it matches the active category/search, which is what keeps "All" from
        // reading as a messy, undifferentiated wall of tiles. The Custom Pooja tile's
        // own section (data-category="") is exempt from category filtering — it's pinned,
        // visible under every pooja category tab — but still respects search.
        (function () {
            const navItems = document.querySelectorAll('.pos-nav-item[data-view]');
            const searchInput = document.getElementById('posItemsSearch');
            const emptyMsg = document.getElementById('posItemsEmpty');
            const panels = document.querySelectorAll('#itemsGrid .pos-menu-panel');
            const tabBars = document.querySelectorAll('.pos-category-tabs');
            const bodyPane = document.querySelector('.pos-body');
            const itemsPane = document.querySelector('.pos-items-pane');
            const cartPane = document.querySelector('.pos-cart-pane');
            const tillPane = document.getElementById('posTillPane');
            const headerTitle = document.getElementById('posViewHeaderTitle');
            const eftSettingsPane = document.getElementById('posEftSettingsPane');
            const eftSettingsFrame = document.getElementById('posEftSettingsFrame');
            const eftSettingsLoading = document.getElementById('posEftSettingsLoading');
            const EFT_SETTINGS_URL = @json(route('admin.eft-terminals.index') . '?embedded=1');
            const bookingsPane = document.getElementById('posBookingsPane');
            const newBookingPane = document.getElementById('posNewBookingPane');
            // A full page reload once the operator leaves this view is the simplest reliable
            // way to reflect whatever changed in the embedded settings page (a new terminal,
            // a fresh pairing) in this page's own terminal list/picker — same reasoning the
            // old popup version used on close, just triggered by switching away instead.
            let eftSettingsChanged = false;
            let currentView = 'archana';
            if (eftSettingsFrame) {
                eftSettingsFrame.addEventListener('load', function () {
                    // Blank's own initial load fires this too — only the real settings page
                    // loading counts as "done" (and as a change worth reloading for on exit).
                    if (eftSettingsFrame.src !== 'about:blank') {
                        eftSettingsChanged = true;
                        eftSettingsLoading?.classList.remove('active');
                    }
                });
            }
            let activeMenu = 'archana';
            let activeCategory = '';

            function applyFilters() {
                const q = searchInput.value.trim().toLowerCase();
                const panel = document.querySelector('.pos-menu-panel[data-menu="' + activeMenu + '"]');
                let anyVisible = false;
                if (panel) {
                    panel.querySelectorAll('.pos-category-section').forEach(function (section) {
                        const isPinned = section.dataset.category === '';
                        const matchesCategory = isPinned || !activeCategory || section.dataset.category === activeCategory;
                        let sectionHasVisible = false;
                        // Grid tiles and table rows carry the same data-name/-category — one
                        // predicate drives both, since only one of the two is ever displayed
                        // at a time (see the view-toggle below) but both stay in sync.
                        section.querySelectorAll('.pos-item-tile, .pos-table-row').forEach(function (tile) {
                            const matchesSearch = !q || tile.dataset.name.toLowerCase().includes(q);
                            const visible = matchesCategory && matchesSearch;
                            tile.classList.toggle('pos-category-hidden', !visible);
                            if (visible) { sectionHasVisible = true; }
                        });
                        section.classList.toggle('pos-section-hidden', !sectionHasVisible);
                        if (sectionHasVisible) { anyVisible = true; }
                    });
                }
                emptyMsg.classList.toggle('d-none', anyVisible);
            }

            function setActiveView(view, opts) {
                // Leaving the EFT settings view — reload the whole page rather than try to
                // patch this page's own terminal list/picker piecemeal (it's otherwise baked
                // into server-rendered HTML or a JS array from page load).
                if (currentView === 'eft-settings' && view !== 'eft-settings' && eftSettingsChanged) {
                    window.location.reload();
                    return;
                }

                cartPane?.classList.remove('expanded');

                navItems.forEach(function (btn) {
                    btn.classList.toggle('active', btn.dataset.view === view);
                });
                currentView = view;
                tillPane?.classList.remove('active');
                eftSettingsPane?.classList.remove('active');
                bookingsPane?.classList.remove('active');
                newBookingPane?.classList.remove('active');

                // The booking views are their own full panes (see the booking desk script
                // further down, which loads their data when they open).
                if (view === 'bookings' || view === 'new-booking') {
                    bodyPane?.classList.add('d-none');
                    (view === 'bookings' ? bookingsPane : newBookingPane)?.classList.add('active');
                    document.dispatchEvent(new CustomEvent('pos:view', { detail: view }));
                    return;
                }

                if (view === 'till') {
                    // Hiding .pos-body itself (not just its two children) matters here — it's
                    // a flex:1 sibling of .pos-till-pane/.pos-eft-settings-pane in the same
                    // column; left visible-but-empty, it would still claim half the available
                    // height and squeeze whichever pane is actually active into the other half.
                    bodyPane?.classList.add('d-none');
                    tillPane?.classList.add('active');
                    // Straight after a settle the page has only just loaded these figures (and
                    // any validation message lives only in this render), so don't refetch.
                    if (!(opts && opts.noRefresh) && typeof window.refreshPosTillPane === 'function') { window.refreshPosTillPane(); }
                    return;
                }
                if (view === 'eft-settings') {
                    bodyPane?.classList.add('d-none');
                    eftSettingsPane?.classList.add('active');
                    if (eftSettingsFrame && eftSettingsFrame.src === 'about:blank') {
                        eftSettingsFrame.src = EFT_SETTINGS_URL;
                    }
                    return;
                }
                bodyPane?.classList.remove('d-none');
                itemsPane?.classList.remove('d-none');
                cartPane?.classList.remove('d-none');

                activeMenu = view;
                activeCategory = '';
                panels.forEach(function (panel) {
                    panel.classList.toggle('d-none', panel.dataset.menu !== view);
                });
                tabBars.forEach(function (bar) {
                    const isActiveBar = bar.dataset.menu === view;
                    bar.classList.toggle('d-none', !isActiveBar);
                    if (isActiveBar) {
                        // Default to "Recent" when it exists (see the recently-booked
                        // section below) rather than "All", so the counter's most commonly
                        // re-booked poojas are the very first thing they see.
                        const recentTab = bar.querySelector('.pos-category-tab[data-category="__recent__"]');
                        bar.querySelectorAll('.pos-category-tab').forEach(function (t) {
                            t.classList.toggle('active', recentTab ? t === recentTab : t === bar.querySelector('.pos-category-tab'));
                        });
                        activeCategory = recentTab ? '__recent__' : '';
                    }
                });
                searchInput.value = '';
                applyFilters();
            }

            navItems.forEach(function (btn) {
                btn.addEventListener('click', function () { setActiveView(btn.dataset.view); });
            });
            window.posSetView = setActiveView;
            // Settling posts the form and reloads the page — come back to the Till.
            try {
                if (sessionStorage.getItem('posReturnView') === 'till') {
                    sessionStorage.removeItem('posReturnView');
                    if (tillPane) { setActiveView('till', { noRefresh: true }); }
                }
            } catch (e) {}

            tabBars.forEach(function (bar) {
                bar.addEventListener('click', function (e) {
                    const tab = e.target.closest('.pos-category-tab');
                    if (!tab || bar.dataset.menu !== activeMenu) { return; }
                    bar.querySelectorAll('.pos-category-tab').forEach(function (t) { t.classList.remove('active'); });
                    tab.classList.add('active');
                    activeCategory = tab.dataset.category || '';
                    applyFilters();
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', applyFilters);
            }

            applyFilters();
        })();

        // User account flyout (Manage PIN / Logout) + a confirmation before logout actually
        // navigates away — the plain link used to log out with no warning at all.
        (function () {
            const userBtn = document.getElementById('posNavUserBtn');
            const flyout = document.getElementById('posUserFlyout');
            const appSettingsLink = document.getElementById('posAppSettingsLink');
            if (appSettingsLink && window.SsvkNative) {
                appSettingsLink.hidden = false;
                appSettingsLink.addEventListener('click', function (e) { e.preventDefault(); window.SsvkNative.openSettings(); });
            }
            const logoutLink = document.getElementById('posLogoutLink');
            if (userBtn && flyout) {
                userBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    flyout.classList.toggle('open');
                });
                document.addEventListener('click', function (e) {
                    if (flyout.classList.contains('open') && !e.target.closest('.pos-nav-user-wrap')) {
                        flyout.classList.remove('open');
                    }
                });
            }
            if (logoutLink) {
                logoutLink.addEventListener('click', function (e) {
                    if (!confirm('Log out of the POS?')) { e.preventDefault(); }
                });
            }
        })();
        document.getElementById('qtyModalPlus').addEventListener('click', function () {
            const el = document.getElementById('qtyModalValue');
            el.textContent = parseInt(el.textContent, 10) + 1;
        });
        document.getElementById('qtyModalMinus').addEventListener('click', function () {
            const el = document.getElementById('qtyModalValue');
            el.textContent = Math.max(0, parseInt(el.textContent, 10) - 1);
        });
        document.getElementById('qtyModalCancel').addEventListener('click', function () {
            qtyModalOverlay.classList.remove('active');
        });
        document.getElementById('qtyModalConfirm').addEventListener('click', function () {
            const qty = parseInt(document.getElementById('qtyModalValue').textContent, 10) || 0;
            setLineQuantity(qtyModalTicket.id, qtyModalTicket.name, qtyModalTicket.price, qty);
            qtyModalOverlay.classList.remove('active');
        });

        // ---------- Payment method ----------
        const methodRow = document.getElementById('posMethodRow');
        let selectedMethod = null;
        const methodIcons = { Cash: 'bi-cash-coin', 'Bank Transfer': 'bi-bank2', 'EFT Terminal': 'bi-credit-card-2-front-fill' };
        // Display terms only — the underlying method value ('EFT Terminal', 'Bank
        // Transfer') is unchanged everywhere else on this page and in the backend
        // (payment_method columns, every selectedMethod === '...' check), since renaming
        // those would mean a wider schema/reporting change than what was asked for.
        const methodLabels = { Cash: 'Cash', 'Bank Transfer': 'Bank', 'EFT Terminal': 'Card' };

        // The Pay button's own label/icon track the live cart total and selected method,
        // same pattern as event-pos-donation's PAY {amount} — called from recalcCartTotal()
        // (quantity changes) and updatePosTerminalStatus() (method/terminal changes), so it
        // never goes stale regardless of which changed first.
        function updatePosSaveBtnLabel() {
            const saveBtn = document.getElementById('posSaveBtn');
            if (!saveBtn) { return; }
            let amt = 0;
            Object.values(cart).forEach(function (line) { amt += line.price * line.quantity; });
            const amtText = CURRENCY_CODE + ' ' + amt.toFixed(2);
            if (selectedMethod === 'EFT Terminal') {
                saveBtn.innerHTML = '<i class="bi bi-credit-card-2-front-fill me-2"></i>PAY ' + amtText + '<span class="pos-save-btn-terminal">on ' + currentTerminalLabel() + ' Terminal</span>';
            } else {
                saveBtn.innerHTML = '<i class="bi bi-credit-card-2-front-fill me-2"></i>PAY ' + amtText;
            }
        }
        const PAYMENT_METHODS = @json($paymentMethods);
        const posMethodList = PAYMENT_METHODS.length ? PAYMENT_METHODS : ['Cash'];
        // EFT Terminal is the fastest, most reconciliation-friendly method when it's on offer
        // at all — default to it rather than whichever method happens to sort first, so a
        // clerk doesn't have to remember to switch off Cash every single sale. But it's only
        // genuinely "on offer" if some terminal is actually paired right now — EFT_TERMINALS is
        // paired-only on first load (see TicketController::pos()) and re-filtered the same way
        // after every live picker refresh (see renderTerminalModalList()), so this one check
        // covers both.
        function eftTerminalAvailable() { return EFT_TERMINALS.some(function (t) { return t.paired; }); }
        const posDefaultMethod = (posMethodList.includes('EFT Terminal') && eftTerminalAvailable())
            ? 'EFT Terminal'
            : posMethodList.find(function (m) { return m !== 'EFT Terminal' || eftTerminalAvailable(); }) || posMethodList[0];
        posMethodList.forEach(function (m) {
            const btn = document.createElement('button');
            btn.type = 'button';
            const disabled = m === 'EFT Terminal' && !eftTerminalAvailable();
            btn.className = 'pos-method-btn' + (m === posDefaultMethod ? ' active' : '') + (disabled ? ' disabled' : '');
            btn.innerHTML = '<i class="bi ' + (methodIcons[m] || 'bi-wallet2') + '"></i>' + (methodLabels[m] || m);
            btn.dataset.method = m;
            if (disabled) { btn.title = 'No EFT terminal is currently paired.'; }
            btn.addEventListener('click', function () {
                if (btn.classList.contains('disabled')) { return; }
                methodRow.querySelectorAll('.pos-method-btn').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                selectedMethod = m;
                updatePosTerminalStatus();
            });
            methodRow.appendChild(btn);
            if (m === posDefaultMethod) { selectedMethod = m; }
        });

        // Keeps the Pay button's own label in sync with the selected method/terminal —
        // called on every method switch (and once here for the initial default method).
        function updatePosTerminalStatus() {
            updateTerminalStatusName();
        }
        updatePosTerminalStatus();

        // Always-visible entry point to terminal pairing/settings — unlike "Switch" above the
        // Pay button, which only ever appears while "EFT Terminal" is selected (and that method
        // stays disabled with nothing paired to pick), this one works with zero terminals paired.
        const posEftSettingsTopbarBtn = document.getElementById('posEftSettingsTopbarBtn');
        function updateEftSettingsTopbarBtn() {
            if (!posEftSettingsTopbarBtn) { return; }
            posEftSettingsTopbarBtn.classList.toggle('pos-nav-item-setup', !eftTerminalAvailable());
        }
        updateEftSettingsTopbarBtn();
        // Opening/closing the settings view itself is handled generically by setActiveView()
        // below (this button carries data-view="eft-settings" like the other nav items) —
        // nothing extra to wire up here beyond the dot indicator above.

        let toastHideTimer = null;
        function showToast(message, isError) {
            // A warning/error interrupts with a real popup — easy to miss as a bottom-corner
            // toast when attention is on the center of the screen during a sale. A plain
            // success confirmation stays as the quieter corner toast.
            if (isError) {
                document.getElementById('posWarningMessage').textContent = message;
                document.getElementById('posWarningOverlay').classList.add('active');
                return;
            }
            if (toastHideTimer) { clearTimeout(toastHideTimer); toastHideTimer = null; }
            const toast = document.getElementById('posToast');
            toast.textContent = message;
            toast.classList.remove('error');
            toast.style.display = 'block';
            toastHideTimer = setTimeout(function () { toast.style.display = 'none'; }, 2200);
        }
        document.getElementById('posWarningOkBtn').addEventListener('click', function () {
            document.getElementById('posWarningOverlay').classList.remove('active');
        });

        const eftModalOverlay = document.getElementById('eftModalOverlay');
        const eftModalAmount = document.getElementById('eftModalAmount');
        const eftModalStatusBox = document.getElementById('eftModalStatusBox');
        const eftModalStatusLine1 = document.getElementById('eftModalStatusLine1');
        const eftModalStatusLine2 = document.getElementById('eftModalStatusLine2');
        const eftModalKeys = document.getElementById('eftModalKeys');
        const eftKeyButtons = {
            ok: document.getElementById('eftModalKeyOk'),
            yes: document.getElementById('eftModalKeyYes'),
            no: document.getElementById('eftModalKeyNo'),
            authorise: document.getElementById('eftModalKeyAuthorise'),
        };

        const EFT_ATTEMPT_KEY = 'ticketEftAttempt';
        function newClientRef() {
            return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : (Date.now() + '-' + Math.random().toString(36).slice(2));
        }
        function saveEftAttempt(attempt) {
            try { sessionStorage.setItem(EFT_ATTEMPT_KEY, JSON.stringify(attempt)); } catch (e) {}
        }
        function loadEftAttempt() {
            try { return JSON.parse(sessionStorage.getItem(EFT_ATTEMPT_KEY) || 'null'); } catch (e) { return null; }
        }
        function clearEftAttempt() {
            try { sessionStorage.removeItem(EFT_ATTEMPT_KEY); } catch (e) {}
        }

        // Which payment flow currently owns the shared eft-modal-overlay DOM — Linkly's own
        // handlers below and the SCI module (sci-action-framework.js) both attach listeners
        // to the SAME cancel/status elements, so each must no-op on a click that isn't theirs.
        let activeEftProvider = null;
        // What the current/last EFT Terminal charge is actually for — a ticket order (the
        // default) or a pooja booking — so pollEftTransaction's single shared success
        // handler knows whether to open a print view + clear the cart, or close the booking
        // popup. Set right before starting each charge (ticket PAY button / startBookingEftPurchase).
        let eftPurchaseKind = 'ticket_order';
        // The button a Linkly purchase is actually running for — posSaveBtn for a ticket
        // sale, the booking popup's own submit button for a booking (set alongside
        // eftPurchaseKind, right before each path's own showEftModal() call) — so the
        // shared Cancel Payment handler below can reset the RIGHT button instead of always
        // assuming it's the ticket cart's. Previously hardcoded to posSaveBtn, cancelling a
        // booking's EFT payment left its submit button stuck disabled with the spinner it
        // was showing when the charge started.
        let activeEftButton = null;
        let eftModalLastSignature = null;
        let eftModalKeysSignature = null;
        function showEftModal(amount) {
            activeEftProvider = 'linkly';
            eftModalAmount.textContent = CURRENCY_CODE + ' ' + amount.toFixed(2);
            eftModalLastSignature = null;
            setEftModalStatus(['Starting…'], 'pending');
            updateEftModalKeys(null, null);
            document.getElementById('eftModalActionFramework').hidden = true;
            document.getElementById('eftModalActionFramework').innerHTML = '';
            document.getElementById('eftModalOverride').hidden = true;
            document.getElementById('eftModalCancelBtn').hidden = false;
            document.getElementById('eftModalCancelBtn').textContent = 'Cancel Payment';
            eftModalOverlay.classList.add('active');
        }
        function updateEftModalKeys(controls, sessionId) {
            const signature = controls ? JSON.stringify(controls) : 'none';
            if (signature === eftModalKeysSignature) { return; }
            eftModalKeysSignature = signature;
            let anyVisible = false;
            Object.keys(eftKeyButtons).forEach(function (key) {
                const visible = !!(controls && controls[key]);
                eftKeyButtons[key].hidden = !visible;
                eftKeyButtons[key].onclick = visible ? function () { sendEftModalKey(key, sessionId); } : null;
                if (visible) { anyVisible = true; }
            });
            eftModalKeys.classList.toggle('active', anyVisible);
        }
        function sendEftModalKey(key, sessionId) {
            Object.values(eftKeyButtons).forEach(function (b) { b.disabled = true; });
            fetch(EFT_CHARGE_SENDKEY_URL_BASE + '/' + encodeURIComponent(sessionId), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'key=' + encodeURIComponent(key),
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    Object.values(eftKeyButtons).forEach(function (b) { b.disabled = false; });
                    if (!data.success) { showToast(data.message || 'The terminal did not accept that.', true); }
                })
                .catch(function () {
                    Object.values(eftKeyButtons).forEach(function (b) { b.disabled = false; });
                    showToast('Could not reach the terminal — please try again.', true);
                });
        }
        function setEftModalStatus(lines, state) {
            lines = lines && lines.length ? lines : ['Please wait…'];
            const signature = state + '|' + lines.join('|');
            if (signature === eftModalLastSignature) { return; }
            eftModalLastSignature = signature;
            eftModalStatusBox.classList.remove('pending', 'success', 'error');
            eftModalStatusBox.classList.add(state);
            eftModalStatusLine1.textContent = lines[0] || '';
            eftModalStatusLine2.textContent = lines[1] || '';
        }
        function hideEftModal() {
            activeEftProvider = null;
            eftModalOverlay.classList.remove('active');
            eftCurrentSessionId = null;
            updateEftModalKeys(null, null);
        }

        // CBA Smart Terminal (mx51 SCI) payment flow — shares the same modal DOM as the
        // Linkly flow above (see activeEftProvider guards) but is driven by
        // sci-action-framework.js's generic Action Framework renderer/poller instead of
        // Linkly's fixed 4-key layout.
        const sciPaymentFlow = SciActionFramework.createFlow({
            startUrl: CBA_SCI_CHARGE_START_URL,
            statusUrlBase: CBA_SCI_CHARGE_STATUS_URL_BASE,
            actionUrlBase: CBA_SCI_CHARGE_ACTION_URL_BASE,
            cancelUrlBase: CBA_SCI_CHARGE_CANCEL_URL_BASE,
            overrideUrlBase: CBA_SCI_CHARGE_OVERRIDE_URL_BASE,
            thermalPrintUrl: THERMAL_PRINT_RECEIPT_URL,
            csrfToken: CSRF_TOKEN,
            currencyCode: CURRENCY_CODE,
            attemptStorageKey: 'sciTicketAttempt',
            el: {
                overlay: eftModalOverlay,
                amount: eftModalAmount,
                statusBox: eftModalStatusBox,
                statusLine1: eftModalStatusLine1,
                statusLine2: eftModalStatusLine2,
                actionContainer: document.getElementById('eftModalActionFramework'),
                cancelBtn: document.getElementById('eftModalCancelBtn'),
                overrideBox: document.getElementById('eftModalOverride'),
                overrideYesBtn: document.getElementById('eftModalOverrideYes'),
                overrideNoBtn: document.getElementById('eftModalOverrideNo'),
                overrideKeepWaitingBtn: document.getElementById('eftModalOverrideKeepWaiting'),
                overrideQuestion: document.getElementById('eftModalOverrideQuestion'),
                overrideSaving: document.getElementById('eftModalOverrideSaving'),
                countdown: document.getElementById('eftModalCountdown'),
                headerTitleError: document.getElementById('eftModalHeaderTitleError'),
            },
            buildStartBody: function (attempt) {
                return { record_type: 'ticket_order', cart_json: JSON.stringify(attempt.cart || []) };
            },
            onToast: function (message, isError) { showToast(message, isError); },
            onApproved: function (donationId) {
                activeEftProvider = null;
                showToast('Sale recorded — printing…');
                openPrintView(donationId);
                resetCart();
            },
            // No extra warning popup here — the modal's own status box already shows this exact
            // message (setStatus() sets it right before calling onDeclined/onUnresolved), so a
            // second popup on top of it was pure duplication, not new information. The cart
            // still resets here exactly as it does on approval — by the time either of these
            // fires the transaction is genuinely finished (unlike start()'s own "never even
            // reached the terminal" failure path, which deliberately leaves the cart alone so
            // the operator can just retry the same sale), and the modal stays on screen with
            // its own Done/Retry buttons until the operator is ready to move on anyway, so
            // clearing the cart underneath it now is invisible until that moment.
            onDeclined: function () {
                activeEftProvider = null;
                resetCart();
            },
            onUnresolved: function () {
                activeEftProvider = null;
                resetCart();
            },
            onLocalCancel: function () {
                activeEftProvider = null;
                showToast('Sale cancelled.', true);
            },
        });

        // Three-tier fallback, same reasoning as sci-action-framework.js's autoPrintReceipt():
        //  1. The backend tries a direct server-side print (only reachable when the backend
        //     itself is on the same network as the printer — e.g. local testing).
        //  2. Failing that, it hands back the raw stub data, which this computer's local
        //     Print Agent (public/js/print-agent.js) prints instead — the path that actually
        //     works once deployed, since the printer is on the temple's own LAN, not reachable
        //     from the backend's remote hosting.
        //  3. Failing THAT too (agent not configured/not running), fall back to the old
        //     browser-print tab — never leave an order with nothing printed at all.
        function openPrintView(orderId) {
            if (!orderId) { return; }
            function openBrowserView() { window.open('/admin/tickets/print/' + orderId, '_blank'); }
            fetch(TICKET_AUTO_PRINT_URL_BASE + '/' + encodeURIComponent(orderId), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.success) { return; }
                    if (data.stubs && data.stubs.length && window.PrintAgent && PrintAgent.isConfigured()) {
                        Promise.all(data.stubs.map(function (stub) { return PrintAgent.printTicketStub(stub); }))
                            .then(function (results) { if (results.some(function (r) { return !r.success; })) { openBrowserView(); } });
                        return;
                    }
                    openBrowserView();
                })
                .catch(openBrowserView);
        }

        const posSaveBtn = document.getElementById('posSaveBtn');
        if (posSaveBtn) {
            posSaveBtn.addEventListener('click', function () {
                const cartLines = cartAsArray();
                const total = recalcCartTotal();
                if (!cartLines.length || total <= 0) { showToast('Add at least one ticket to the order.', true); return; }

                const name = document.getElementById('ticketCustomerName').value.trim();
                const mobile = document.getElementById('ticketCustomerMobile').value.trim();
                const btn = this;

                let selectedTerminal = null;
                if (selectedMethod === 'EFT Terminal') {
                    selectedTerminal = EFT_TERMINALS.find(function (t) { return String(t.id) === String(selectedTerminalId); });
                    if (!selectedTerminal || !selectedTerminal.paired) {
                        // Deliberately not embedding currentTerminalLabel() here — a terminal's
                        // own label can carry a provider's brand name (as "mx51 Certification
                        // Terminal" did), which has no place leaking into a customer-facing
                        // error. Matches the server's own certification-required wording
                        // (SCITX01).
                        showToast('No active pairings found — check the terminal picker.', true);
                        return;
                    }
                }
                btn.disabled = true;
                eftPurchaseKind = 'ticket_order';

                if (selectedMethod === 'EFT Terminal') {
                    if (selectedTerminal.provider === 'cba_sci') {
                        activeEftProvider = 'cba_sci';
                        sciPaymentFlow.start(btn, {
                            clientRef: newClientRef(),
                            amount: total,
                            name: name || 'Customer',
                            email: '',
                            mobile: mobile,
                            cart: cartLines,
                            terminalId: selectedTerminalId,
                        });
                        return;
                    }

                    startOrResumeEftPurchase(btn, {
                        clientRef: newClientRef(),
                        amount: total,
                        name: name || 'Customer',
                        email: '',
                        mobile: mobile,
                        cart: cartLines,
                    });
                    return;
                }

                const body = new URLSearchParams();
                body.set('customer_name', name);
                body.set('email', '');
                body.set('mobile', mobile);
                body.set('cart_json', JSON.stringify(cartLines));
                body.set('payment_method', selectedMethod);

                fetch(STORE_ORDER_URL, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString(),
                })
                    .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
                    .then(function (result) {
                        btn.disabled = false;
                        if (result.status >= 200 && result.status < 300 && result.data.success) {
                            showToast('Sale recorded — printing…');
                            openPrintView(result.data.order_id);
                            resetCart();
                        } else {
                            showToast(result.data.message || 'Failed to save.', true);
                        }
                    })
                    .catch(function () {
                        btn.disabled = false;
                        showToast('Network error — please try again.', true);
                    });
            });
        }

        function startOrResumeEftPurchase(btn, freshAttempt) {
            const attempt = loadEftAttempt() || freshAttempt;
            saveEftAttempt(attempt);

            eftPollCancelled = false;
            eftCurrentSessionId = null;
            eftConsecutiveTransientErrors = 0;
            activeEftButton = btn;
            showEftModal(attempt.amount);
            const startBody = new URLSearchParams();
            startBody.set('record_type', 'ticket_order');
            startBody.set('amount', attempt.amount.toFixed(2));
            startBody.set('client_ref', attempt.clientRef);
            startBody.set('donor_name', attempt.name || '');
            startBody.set('email', attempt.email || '');
            startBody.set('mobile', attempt.mobile || '');
            startBody.set('cart_json', JSON.stringify(attempt.cart || []));
            if (selectedTerminalId) { startBody.set('terminal_id', selectedTerminalId); }

            fetch(EFT_CHARGE_START_URL, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: startBody.toString(),
            })
                .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
                .then(function (result) {
                    if (!(result.status >= 200 && result.status < 300 && result.data.success)) {
                        btn.disabled = false;
                        hideEftModal();
                        showToast(result.data.message || 'Could not start the terminal transaction.', true);
                        return;
                    }
                    eftCurrentSessionId = result.data.session_id;
                    pollEftTransaction(result.data.session_id, btn, attempt.amount, Date.now());
                })
                .catch(function () {
                    btn.disabled = false;
                    hideEftModal();
                    showToast('Could not reach the EFT terminal — please try again.', true);
                });
        }

        let eftPollCancelled = false;
        let eftCurrentSessionId = null;
        // Resets whichever button actually started the running Linkly purchase (ticket
        // cart or booking popup — see activeEftButton's own docblock above) back to its
        // normal, clickable state. The booking popup's own submit button also needs its
        // spinner label ("Creating…") restored, not just un-disabled — stashed on the
        // button itself via dataset.originalText when the charge started (see
        // startBookingEftPurchase), since this handler lives outside that popup's own
        // script scope and can't see its submitBtnOriginalText variable directly.
        function resetActiveEftButton() {
            if (!activeEftButton) { return; }
            activeEftButton.disabled = false;
            if (eftPurchaseKind === 'pooja_booking' && activeEftButton.dataset.originalText) {
                activeEftButton.innerHTML = activeEftButton.dataset.originalText;
            }
        }
        document.getElementById('eftModalCancelBtn').addEventListener('click', function () {
            if (activeEftProvider !== 'linkly') { return; }
            const sessionId = eftCurrentSessionId;
            if (!sessionId) {
                eftPollCancelled = true;
                clearEftAttempt();
                hideEftModal();
                resetActiveEftButton();
                showToast('Sale cancelled.', true);
                return;
            }

            const cancelBtn = this;
            cancelBtn.disabled = true;
            setEftModalStatus(['Cancelling…'], 'pending');

            fetch(EFT_CHARGE_CANCEL_URL_BASE + '/' + encodeURIComponent(sessionId), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    cancelBtn.disabled = false;
                    if (data.success) {
                        eftPollCancelled = true;
                        clearEftAttempt();
                        hideEftModal();
                        resetActiveEftButton();
                        showToast('Cancelled on the terminal.');
                    } else {
                        showToast(data.message || 'Could not cancel — the transaction may still complete. Please wait for the result.', true);
                    }
                })
                .catch(function () {
                    cancelBtn.disabled = false;
                    showToast('Could not reach the terminal to cancel — the transaction may still complete. Please wait for the result.', true);
                });
        });

        let eftConsecutiveTransientErrors = 0;
        function eftNextPollDelay(wasTransientError) {
            if (!wasTransientError) { eftConsecutiveTransientErrors = 0; return 1200; }
            eftConsecutiveTransientErrors++;
            return Math.min(1200 * Math.pow(2, eftConsecutiveTransientErrors), 30000);
        }

        function pollEftTransaction(sessionId, btn, amount, startedAt) {
            if (eftPollCancelled) { return; }

            // Matches mx51's own 60-second recommendation (SCIREC03) for how long a POS should
            // wait before surfacing a recovery prompt, applied here too for consistency across
            // both providers — see event-pos-donation.blade.php's own pollEftTransaction() for
            // the full reasoning (this guard only stops local polling, it's always safe to
            // resume).
            if (Date.now() - startedAt > 60000) {
                btn.disabled = false;
                setEftModalStatus(['No response from the terminal yet', 'Press the button to keep checking — this will not charge twice'], 'error');
                setTimeout(hideEftModal, 2200);
                showToast('No final result yet — press the button to keep checking (safe, will not double-charge).', true);
                return;
            }

            fetch(EFT_CHARGE_STATUS_URL_BASE + '/' + encodeURIComponent(sessionId), { headers: { 'Accept': 'application/json' } })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (eftPollCancelled) { return; }

                    if (data.display && data.display.length) { setEftModalStatus(data.display, 'pending'); }
                    updateEftModalKeys(data.done ? null : data.controls, sessionId);
                    if (!data.done) {
                        setTimeout(function () { pollEftTransaction(sessionId, btn, amount, startedAt); }, eftNextPollDelay(!!data.transient_error));
                        return;
                    }
                    if (data.success) {
                        clearEftAttempt();
                        if (eftPurchaseKind === 'pooja_booking') {
                            setEftModalStatus(['PAYMENT APPROVED', data.auth_code ? 'Auth ' + data.auth_code : 'Booking confirmed…'], 'success');
                            setTimeout(function () {
                                hideEftModal();
                                if (typeof window.finishBookingPopup === 'function') {
                                    window.finishBookingPopup('Booking #' + data.donation_id + ' made successfully and paid on the terminal — a confirmation email has been sent.');
                                }
                                eftPurchaseKind = 'ticket_order';
                            }, 1200);
                            return;
                        }
                        setEftModalStatus(['PAYMENT APPROVED', data.auth_code ? 'Auth ' + data.auth_code : 'Printing…'], 'success');
                        setTimeout(function () {
                            hideEftModal();
                            openPrintView(data.donation_id);
                            resetCart();
                            btn.disabled = false;
                        }, 1200);
                    } else if (data.payment_status === 'unknown') {
                        setEftModalStatus(['RESULT UNKNOWN', 'Check the terminal/bank statement before retrying'], 'error');
                        setTimeout(hideEftModal, 2600);
                        btn.disabled = false;
                        if (eftPurchaseKind === 'pooja_booking' && btn.dataset.originalText) { btn.innerHTML = btn.dataset.originalText; }
                        showToast(data.message || 'No final result was received — check before retrying.', true);
                    } else {
                        clearEftAttempt();
                        setEftModalStatus(['PAYMENT DECLINED', data.message || ''], 'error');
                        setTimeout(hideEftModal, 1800);
                        btn.disabled = false;
                        if (eftPurchaseKind === 'pooja_booking' && btn.dataset.originalText) { btn.innerHTML = btn.dataset.originalText; }
                        showToast(data.message || 'Card declined.', true);
                    }
                })
                .catch(function () {
                    setTimeout(function () { pollEftTransaction(sessionId, btn, amount, startedAt); }, eftNextPollDelay(true));
                });
        }

        document.addEventListener('DOMContentLoaded', function () {
            renderCart();

            const banner = document.getElementById('eftResumeBanner');
            if (!banner || !posSaveBtn) { return; }

            if (PENDING_EFT_RECOVERY) {
                const p = PENDING_EFT_RECOVERY;
                document.getElementById('eftResumeBannerText').textContent =
                    'Checking a previous ticket sale (' + CURRENCY_CODE + ' ' + p.amount.toFixed(2) + ') that did not finish…';
                banner.style.display = 'flex';
                document.getElementById('eftResumeBannerDismissBtn').addEventListener('click', function () {
                    banner.style.display = 'none';
                    eftPollCancelled = true;
                    clearEftAttempt();
                });

                posSaveBtn.disabled = true;
                eftPollCancelled = false;
                eftCurrentSessionId = p.sessionId;
                eftConsecutiveTransientErrors = 0;
                activeEftButton = posSaveBtn;
                saveEftAttempt({ clientRef: p.clientRef, amount: p.amount, name: p.name, email: p.email, mobile: p.mobile, cart: [] });
                showEftModal(p.amount);
                pollEftTransaction(p.sessionId, posSaveBtn, p.amount, Date.now());
                return;
            }

            // CBA Smart Terminal has no server-authoritative recovery query yet (unlike
            // PENDING_EFT_RECOVERY above) — this same-tab-refresh fallback is all that's
            // wired up for it so far.
            activeEftProvider = 'cba_sci';
            if (!sciPaymentFlow.resumeFromStorage(posSaveBtn)) {
                activeEftProvider = null;
            }
        });
    </script>

    @if($canSettleCash)
    @php
        // Built as a plain variable — see event-pos-donation.blade.php's identical comment
        // on why an inline array literal inside @json()'s own argument isn't safe here.
        $settleTillPaneUrl = route('admin.cash-settlement.pane', ['scope' => 'tickets', 'context' => 'pos']);
    @endphp
    <script>
        // See event-pos-donation.blade.php's identical script for why — the pane's own
        // markup is stale page-load-time HTML otherwise, missing any Cash sale recorded
        // since (from another station, or the public donation page). Previously refetched
        // on the old Settle Till modal's own show.bs.modal event; the Till nav item's click
        // handler (setActiveView()) now calls this directly every time that view opens.
        window.refreshPosTillPane = function () {
            const bodyEl = document.getElementById('posTillPaneBody');
            if (!bodyEl) { return; }
            const paneUrl = @json($settleTillPaneUrl);

            bodyEl.style.opacity = '0.5';
            fetch(paneUrl, { headers: { 'Accept': 'text/html' } })
                .then(function (res) { return res.ok ? res.text() : Promise.reject(); })
                .then(function (html) {
                    bodyEl.innerHTML = html;
                    bodyEl.style.opacity = '1';
                    bodyEl.querySelectorAll('script').forEach(function (oldScript) {
                        const newScript = document.createElement('script');
                        Array.from(oldScript.attributes).forEach(function (attr) { newScript.setAttribute(attr.name, attr.value); });
                        newScript.textContent = oldScript.textContent;
                        oldScript.replaceWith(newScript);
                    });
                })
                .catch(function () {
                    bodyEl.style.opacity = '1';
                    showToast('Could not refresh — showing the last loaded figures.', true);
                });
        };
    </script>
    @endif

    {{-- This page is a classic form POST + redirect for Settle Till (unlike the AJAX-driven
         ticket sale/EFT flows above), so its result only ever reaches the browser as a
         session flash — reused through the same corner toast() every other confirmation on
         this page already uses, rather than a different-looking banner just for this form. --}}
    @if(session('success') || session('error'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            showToast(@json(session('success', session('error'))), {{ session('error') ? 'true' : 'false' }});
        });
    </script>
    @endif

    @if($canViewBookings)
    @include('admin.partials.counter-booking-desk-script')
    @endif
@include('partials.session-timeout')
</body>
</html>
