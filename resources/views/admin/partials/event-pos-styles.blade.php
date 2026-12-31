{{-- Event counter (POS) look, shared by the donation counter (admin/event-pos-donation)
     and the event ticket counter (event-tickets/counter), so both follow the event's POS
     theme (body.pos-theme-maroon / body.pos-theme-navy). --}}
    <style>
        :root {
            /* Two colour schemes, picked per event in the portal (Settings → Donations &
               Payments → Donation Counter): the temple maroon below is the default, and
               body.pos-theme-navy (further down) matches the tickets counter. --maroon is
               "the primary action colour" and --gold "the selected/active accent" in both. */
            --maroon: #6B0F1A;
            --maroon-dark: #741521;
            --gold: #C9952E;
            --gold-hover: #B8862A;
            --cream: #FBF7F0;
            --nav-bg: #5A0C16;
            --nav-tab-active-text: #6B0F1A;
            --nav-accent: #E9C46A;
            --accent-rgb: 201,149,46;
            --primary-rgb: 107,15,26;
            --summary-bg: linear-gradient(135deg, #FFF9ED 0%, #FFF2D0 100%);
            --summary-border: #E5C27A;
            --summary-label: #8A6A1E;
            --summary-divider: rgba(165,107,19,0.25);
            --banner-bg: #FDF0DB;
            --banner-border: #EBCB8B;
            --banner-text: #7A5A12;
            --eft-head: linear-gradient(135deg, #8A0F1C 0%, #C23C4D 100%);
            --white: #FFFFFF;
            /* Firmer than the old #E6E9ED — a POS is read at a glance and worked fast, so
               every card/input/button needs a border that actually registers rather than
               nearly matching the white it sits on. */
            --border: #D5DCE4;
            --shade: #E7ECF1;
            --shade-border: #C3CEDA;
            --text-primary: #102A43;
            --text-secondary: #52667A;
            --success: #10B981;
            --error: #EF4444;
            --serif: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            /* One shared radius scale, deliberately tighter than the old 12-22px range — a
               terminal/POS screen reads as more purposeful with crisp, moderate corners than
               with soft app-style bubbles. */
            --radius-sm: 8px;
            --radius-md: 10px;
            --radius-lg: 14px;
        }

        /* Navy and blue — same palette as the tickets counter. */
        body.pos-theme-navy {
            --maroon: #2563EB; --maroon-dark: #0F1F3D; --gold: #2563EB; --gold-hover: #1D4ED8;
            --cream: #F1F5F9; --border: #CBD5E1; --text-primary: #0F172A; --text-secondary: #64748B;
            --nav-bg: #0F1F3D; --nav-tab-active-text: #0F1F3D; --nav-accent: #93C5FD;
            --accent-rgb: 37,99,235; --primary-rgb: 37,99,235;
            --summary-bg: linear-gradient(135deg, #EFF6FF 0%, #DBEAFE 100%);
            --summary-border: #BFDBFE; --summary-label: #1E40AF; --summary-divider: rgba(37,99,235,0.2);
            --banner-bg: #EFF6FF; --banner-border: #BFDBFE; --banner-text: #1E40AF;
            --eft-head: linear-gradient(135deg, #1D4ED8 0%, #3B82F6 100%);
        }
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        /* POS hardening: no accidental text selection/callouts from a fast tap-and-hold,
           and no 300ms ghost-click delay on older mobile Safari/Chrome — both matter more
           here than on an ordinary page since this runs as an unattended counter device. */
        button, .pos-tier-pill, .pos-method-btn { -webkit-user-select: none; user-select: none; touch-action: manipulation; }
        /* One single, native scroll region (the document itself) rather than an inner
           overflow-y:auto container — that nested-scroll trick depends on a perfect height
           chain (html/body/flex-child all reporting real heights) that iOS Safari does not
           reliably honour once its own chrome (address bar collapse, safe-area insets) gets
           involved, which is what silently clipped content like the Details card on iPad.
           body is still a flex column so the footer is pushed to the true bottom of the
           screen when the page's own content is shorter than the viewport (instead of
           floating right under the cards with a gap of empty page below it) — min-height,
           not a fixed height, is what lets the page grow taller and scroll normally once
           the content needs more room than that. */
        html, body { overflow-x: hidden; }
        body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; background: var(--cream); color: var(--text-primary); }
        h1, h2 { font-family: var(--serif); }
        button, input, select, textarea { font-family: inherit; }

        /* ---------- Counter bar: who/what on the left, the two jobs (New entry / Pending) as
           tabs in the middle, and the tools (Till, Terminal, Switch event, Account) on the
           right — same layout as the tickets counter. ---------- */
        .pos-nav {
            position: sticky; top: 0; z-index: 30; flex-shrink: 0;
            display: flex; align-items: center; gap: 16px; min-height: 68px; padding: 10px 18px;
            padding-top: calc(10px + env(safe-area-inset-top, 0px));
            background: var(--nav-bg); color: #fff; box-shadow: 0 2px 10px rgba(15,23,42,0.18);
        }
        .pos-brand { display: flex; align-items: center; gap: 11px; min-width: 0; flex: 1 1 0; }
        .pos-brand-logo { width: 40px; height: 40px; border-radius: 50%; object-fit: contain; background: #fff; padding: 2px; flex-shrink: 0; }
        .pos-brand-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
        .pos-brand-eyebrow { font-size: 0.66rem; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--nav-accent); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pos-brand-text h1 { font-family: inherit; font-size: 1.02rem; font-weight: 800; color: #fff; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pos-brand-sub { font-size: 0.74rem; color: rgba(255,255,255,0.62); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .pos-nav-tabs { display: flex; gap: 4px; padding: 4px; background: rgba(255,255,255,0.09); border-radius: 12px; flex-shrink: 0; }
        .pos-nav-tab {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 44px; padding: 0 20px;
            border: none; border-radius: 9px; background: transparent; color: rgba(255,255,255,0.82);
            font-weight: 600; font-size: 0.92rem; white-space: nowrap;
        }
        .pos-nav-tab i { font-size: 1.05rem; }
        .pos-nav-tab:hover { color: #fff; background: rgba(255,255,255,0.08); }
        .pos-nav-tab.active { background: #fff; color: var(--nav-tab-active-text); font-weight: 700; box-shadow: 0 1px 3px rgba(0,0,0,0.18); }
        .pos-nav-badge { min-width: 22px; padding: 1px 7px; border-radius: 99px; font-size: 0.74rem; font-weight: 700; line-height: 1.5; background: #F59E0B; color: #1F1300; text-align: center; }
        .pos-nav-badge:empty { display: none; }

        .pos-nav-tools { display: flex; align-items: center; justify-content: flex-end; gap: 6px; flex: 1 1 0; min-width: 0; }
        .pos-nav-tool {
            position: relative; display: inline-flex; align-items: center; gap: 7px; height: 42px; padding: 0 13px;
            border: 1px solid rgba(255,255,255,0.22); border-radius: 10px; background: rgba(255,255,255,0.06);
            color: #fff; font-weight: 600; font-size: 0.85rem; white-space: nowrap; text-decoration: none;
        }
        .pos-nav-tool:hover, .pos-nav-tool[aria-expanded="true"] { background: rgba(255,255,255,0.16); color: #fff; }
        .pos-nav-tool.active { background: #fff; color: var(--nav-tab-active-text); border-color: #fff; }
        .pos-nav-tool i { font-size: 1.02rem; }
        .pos-nav-tool.dropdown-toggle::after { margin-left: 2px; }
        /* Flags that EFT setup is incomplete — only ever shown when no terminal is paired yet. */
        .pos-nav-tool.pos-topbar-btn-setup::after { content: ''; position: absolute; top: 5px; right: 5px; width: 9px; height: 9px; border-radius: 50%; background: #FBBF24; border: 1.5px solid var(--nav-bg); }
        .pos-nav .dropdown-menu { border-radius: 12px; border: 1px solid var(--border); box-shadow: 0 12px 30px rgba(15,23,42,0.18); padding: 6px; min-width: 220px; }
        .pos-nav .dropdown-item { border-radius: 8px; padding: 9px 12px; font-weight: 600; font-size: 0.88rem; color: var(--text-primary); }
        .pos-nav .dropdown-item:hover { background: var(--shade); }
        .pos-nav .dropdown-header { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 700; }
        .pos-nav .dropdown-item i { width: 20px; color: var(--text-secondary); }

        .pos-nav { width: 100%; max-width: 100vw; }
        .pos-nav > * { min-width: 0; }
        .pos-brand-rule, .pos-nav-rule { width: 1px; height: 38px; background: rgba(255,255,255,0.22); flex-shrink: 0; }
        .pos-nav-rule { margin: 0 2px; }
        .pos-brand { gap: 14px; }
        .pos-brand-logo { width: 46px; height: 46px; }
        .pos-brand-text h1 { font-size: 1.3rem; letter-spacing: -0.01em; }
        .pos-brand-sub { font-size: 0.84rem; color: rgba(255,255,255,0.78); }
        .pos-nav-badge { background: #F2B33D; color: #2B1A00; }
        .pos-nav-tab { height: 46px; font-size: 0.98rem; }
        .pos-nav-tool { height: 44px; }
        @media (max-width: 1280px) { .pos-nav-rule { display: none; } }
        @media (max-width: 1180px) { .pos-nav-tool-label { display: none; } .pos-nav-tool { padding: 0 12px; } .pos-brand-text h1 { font-size: 1.12rem; } }
        /* Tablet portrait and phones: brand + icon tools on the first row, the two tabs
           full width on the second. Tools are fixed-size icons and the event name truncates,
           so the bar can never be wider than the screen. */
        @media (max-width: 860px) {
            .pos-nav { flex-wrap: wrap; gap: 8px 10px; min-height: 0; padding: 8px 12px 10px; padding-top: calc(8px + env(safe-area-inset-top, 0px)); }
            .pos-brand { flex: 1 1 0; gap: 10px; }
            .pos-brand-rule { display: none; }
            .pos-brand-logo { width: 36px; height: 36px; }
            .pos-brand-text h1 { font-size: 1.02rem; }
            .pos-brand-sub { font-size: 0.74rem; }
            .pos-nav-tools { flex: 0 0 auto; gap: 6px; }
            .pos-nav-tool { width: 42px; height: 42px; padding: 0; justify-content: center; }
            .pos-nav-tool.dropdown-toggle::after { display: none; }
            .pos-nav-tabs { order: 3; flex: 1 1 100%; width: 100%; }
            .pos-nav-tab { flex: 1 1 0; min-width: 0; padding: 0 10px; height: 44px; }
        }
        @media (max-width: 420px) {
            .pos-nav { padding-left: 10px; padding-right: 10px; }
            .pos-brand-logo { width: 32px; height: 32px; }
            .pos-brand-sub { display: none; }
            .pos-nav-tools { gap: 4px; }
            .pos-nav-tool { width: 38px; height: 38px; border-radius: 9px; }
            .pos-nav-tab { font-size: 0.9rem; gap: 6px; }
        }

        /* ---------- Main entry area ---------- */
        /* Full-width POS workspace, not a narrow centred web form — the container just gets
           a comfortable max-width so it doesn't stretch absurdly on a huge monitor, but on
           every tablet/laptop size it fills essentially the whole browser width. */
        .pos-main { padding: 14px 24px 8px; flex: 1 0 auto; }

        /* Two-column layout, primary target = landscape tablet/desktop — left ~64% for the
           entry fields, right ~36% for the running total/payment/actions, always visible
           without scrolling. Collapses to one column (right panel falls below) on portrait
           tablets and phones. */
        .pos-grid { max-width: 1600px; width: 100%; margin: 0 auto; display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; align-items: start; }
        @media (min-width: 900px) { .pos-grid { grid-template-columns: minmax(0, 1.8fr) minmax(340px, 1fr); } }

        /* ---------- Settle Till — full replacement view, not a popup ---------- */
        .pos-view-header { max-width: 1400px; margin: 0 auto 14px; width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .pos-view-header h2 { margin: 0; font-size: 1.15rem; font-weight: 800; color: var(--text-primary); font-family: 'Inter', sans-serif; display: flex; align-items: center; }
        .pos-view-header h2 i { color: var(--gold-hover); }
        .pos-view-back-btn {
            background: var(--white); border: 1px solid var(--border); color: var(--text-secondary);
            font-weight: 700; font-size: 0.82rem; border-radius: var(--radius-sm); padding: 8px 14px;
            display: inline-flex; align-items: center; gap: 6px;
        }
        .pos-view-back-btn:hover { border-color: var(--gold-hover); color: var(--text-primary); }
        .pos-settle-view { display: none; }
        .pos-settle-view.active { display: block; }

        /* Pending — its own tab now, not a dropdown over the form. */
        .pos-pending-view { max-width: 1400px; margin: 0 auto; width: 100%; }
        .pos-pending-view[hidden] { display: none; }
        .pos-panel { background: var(--white); border: 1px solid var(--border); border-radius: var(--radius-lg); box-shadow: 0 1px 4px rgba(15,23,42,0.06); padding: 20px 22px; }
        .pos-panel-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; }
        .pos-panel-head h2 { font-family: inherit; font-size: 1.2rem; font-weight: 800; margin: 0 0 3px; color: var(--text-primary); }
        .pos-panel-head p { margin: 0; font-size: 0.86rem; color: var(--text-secondary); }
        .pos-panel-tools { display: flex; align-items: center; gap: 8px; flex: 0 1 420px; min-width: 260px; }
        .pos-search { position: relative; flex: 1; }
        .pos-search i { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); pointer-events: none; }
        .pos-search input { width: 100%; height: 46px; padding: 0 14px 0 38px; border: 1.5px solid var(--border); border-radius: var(--radius-sm); font-size: 0.95rem; color: var(--text-primary); background: var(--white); }
        .pos-search input:focus { outline: none; border-color: var(--gold); box-shadow: 0 0 0 4px rgba(var(--accent-rgb),0.15); }
        .pos-icon-btn { width: 46px; height: 46px; flex-shrink: 0; border: 1.5px solid var(--border); border-radius: var(--radius-sm); background: var(--white); color: var(--text-secondary); font-size: 1.05rem; }
        .pos-icon-btn:hover { color: var(--text-primary); border-color: var(--gold); }
        .pos-pending-view .pt-table-wrap { margin-top: 0; }
        .pos-pending-view .pt-table tbody td { padding: 13px 14px; font-size: 0.92rem; }
        .pos-pending-view .pt-name { font-weight: 600; }
        .pos-pending-empty { text-align: center; padding: 48px 16px; color: var(--text-secondary); }
        .pos-pending-empty i { display: block; font-size: 2rem; color: var(--success); margin-bottom: 8px; }
        .pos-pending-empty strong { display: block; color: var(--text-primary); font-size: 1rem; margin-bottom: 2px; }
        @media (max-width: 640px) { .pos-panel { padding: 16px 14px; } .pos-panel-tools { min-width: 0; flex-basis: 100%; } }

        /* Edit-mode strip above the form (shown while taking payment on a pending donation). */
        .pos-edit-banner { max-width: 1600px; margin: 0 auto 14px; background: var(--banner-bg); border: 1px solid var(--banner-border); color: var(--banner-text); border-radius: var(--radius-md); padding: 12px 16px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; font-weight: 600; }
        .pos-edit-banner[hidden] { display: none; }
        .pos-edit-banner > i { font-size: 1.2rem; }
        .pos-edit-banner-figures { display: flex; gap: 6px 16px; flex-wrap: wrap; font-weight: 500; font-size: 0.86rem; }
        .pos-edit-banner-figures b { font-weight: 700; }
        .pos-edit-banner a { flex-shrink: 0; margin-left: auto; display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px; font-size: 0.8rem; font-weight: 700; color: var(--banner-text); background: #fff; border: 1px solid var(--banner-border); border-radius: 8px; text-decoration: none; }
        /* Same comfortable max-width as .pos-grid, not full-bleed — wide tables read easier
           with a sensible line length than stretched edge-to-edge on a desktop monitor, while
           still getting the full width available on a tablet. */
        .pos-settle-view #posSettleTillBody { max-width: 1400px; margin: 0 auto; width: 100%; }
        @media (max-width: 640px) {
            .pos-view-header { padding: 0 2px; }
            .pos-settle-view #posSettleTillBody { padding: 0 2px; }
        }

        .pos-col-left { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
        .pos-card {
            background: var(--white); border-radius: var(--radius-md); border: 1px solid var(--border);
            box-shadow: 0 1px 3px rgba(15,23,42,0.06); padding: 14px 18px;
        }
        /* Inter, not the serif display face — a section header you scan past a dozen times a
           shift (Donor Details, Donation Amount...) reads faster in the same grotesque the
           form fields themselves use than in a decorative face, which is better spent on the
           temple branding up in the topbar instead. */
        .pos-card-title { display: flex; align-items: center; gap: 10px; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-weight: 700; font-size: 1.08rem; color: var(--text-primary); margin: 0; letter-spacing: -0.01em; }
        .pos-card-title i { font-size: 1.05rem; color: var(--gold-hover); }
        {{-- Only for a title with no .pos-card-subtitle under it (card 3's "Details" step) —
             without either one, its content sat flush against the title with zero gap. --}}
        .pos-card-title-spaced { margin-bottom: 12px; }
        .pos-card-subtitle { margin: 4px 0 16px; font-size: 0.85rem; color: var(--text-secondary); font-weight: 500; }
        {{-- Numbered steps instead of generic icons for the three cards that make up the
             actual donor->amount->details sequence — a plain icon doesn't communicate "do
             this first", a number does, and it's the single biggest thing that makes a page
             read as a guided flow rather than a form with sections. --}}
        .pos-step-badge {
            display: flex; align-items: center; justify-content: center; flex-shrink: 0;
            width: 32px; height: 32px; border-radius: 50%; background: var(--maroon); color: #fff;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-weight: 800;
            font-size: 1rem;
        }

        .pos-side { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
        @media (min-width: 900px) { .pos-side { position: sticky; top: 96px; } }

        /* Donation Summary — deliberately NOT another plain white card, so the running total
           reads at a glance as the "money" panel rather than just more form. Kept to ONE
           compact row (the Settle Till / session-orders trigger on the left, the running Total
           on the right) plus a single muted meta line underneath — the previous version spent
           a label row, a centred hero-sized total block and a divider on the same information,
           which was most of what pushed the page past one screen's height on a laptop/tablet. */
        .pos-summary-card {
            background: var(--summary-bg);
            border: 1.5px solid var(--summary-border); border-radius: var(--radius-md); padding: 12px 16px;
            box-shadow: 0 1px 4px rgba(15,23,42,0.07);
        }
        .pos-summary-top-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
        .pos-summary-label { display: flex; align-items: center; gap: 8px; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--summary-label); font-weight: 800; }
        .pos-summary-total-center { text-align: center; margin: 12px 0 10px; }
        .pos-summary-divider { height: 1px; background: var(--summary-divider); }
        .pos-summary-total-value { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; font-size: clamp(1.9rem, 5vw, 2.4rem); font-weight: 800; color: var(--maroon); line-height: 1.1; }
        .pos-summary-meta-line { margin-top: 8px; text-align: left; font-size: 0.82rem; color: var(--text-secondary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pos-summary-meta-line #posSummaryName { color: var(--text-primary); font-weight: 600; }
        .pos-summary-meta-sep { margin: 0 5px; opacity: 0.6; }

        .pos-actions-row { display: flex; flex-direction: column; gap: 10px; }

        {{-- Small, inline with the Donor Details heading rather than its own full-width row —
             a clerk reaches for Search/Clear far less often than Save, so neither needs equal
             visual weight, and sitting inside the title's own flex row means they add no extra
             height to the card at all.
             margin-left:auto lives on the WRAPPER, not the individual buttons — two flex items
             each with their own margin-left:auto split the row's free space BETWEEN them (one
             auto margin per item, each independently pulling leftward), landing Search roughly
             mid-row with a big gap before Clear instead of sitting next to it. One auto margin
             on their shared wrapper pushes the pair over together, with only the wrapper's own
             gap separating the two buttons. --}}
        .pos-card-title-actions { margin-left: auto; display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .pos-card-title-clear-btn {
            flex-shrink: 0; display: flex; align-items: center; gap: 5px;
            padding: 5px 11px; font-size: 0.78rem; font-weight: 700; color: var(--text-secondary);
            background: var(--white); border: 1.5px solid var(--border); border-radius: 7px;
        }
        .pos-card-title-clear-btn:active { background: var(--cream); }
        /* A phone's own card width is already tight with two buttons here — the icon alone
           (search glass / undo arrow) reads clearly enough on its own, so the label is the
           first thing to go rather than letting the row wrap or crowd the title text. */
        @media (max-width: 420px) {
            .pos-card-title-clear-btn { padding: 6px 9px; }
            .pos-card-title-btn-label { display: none; }
        }

        /* A proper full-width bar (like the header) rather than plain text sitting on the
           page background — bottom of the page reads as a distinct navigation-style strip.
           A 3-column grid (not flex) is deliberate: the left/right slots stay pinned to their
           own column whether or not the center slot has anything in it, so hiding the center
           on a narrow screen can never leave the date/time stranded without its right-alignment
           (a flex:1 center spacer used to do that pushing — disappearing along with the
           content it held, which is exactly what broke it). The two outer tracks are equal
           1fr shares (not auto) specifically so the center track sits on the true page
           center regardless of how lopsided the temple name vs. the date/time text are —
           auto/auto would instead center it in whatever space happens to be left over
           between two differently-sized outer columns, which drifts off-center exactly when
           one side's text is much longer than the other's. The outer tracks' own edges are
           still the footer's true left/right edges either way, so left/right alignment is
           unaffected (and stays correct even once the center is hidden on a narrow screen). */
        .pos-footer-bar { flex-shrink: 0; background: var(--white); border-top: 1px solid var(--border); box-shadow: 0 -2px 10px rgba(15,23,42,0.04); }
        .pos-footer { margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 10px 24px; color: var(--text-secondary); }
        .pos-footer-powered { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
        .pos-footer-powered-top { display: flex; align-items: center; gap: 6px; font-size: 0.76rem; white-space: nowrap; }
        .pos-footer-powered-top img { height: 16px; width: auto; opacity: 0.82; flex-shrink: 0; }
        .pos-footer-powered-top .version { color: var(--text-secondary); opacity: 0.75; }
        .pos-footer-powered-top strong { color: var(--text-primary); font-weight: 700; }
        .pos-footer-powered-sub { font-size: 0.68rem; color: var(--text-secondary); opacity: 0.65; }
        .pos-footer-right { text-align: right; flex-shrink: 0; line-height: 1.35; }
        .pos-footer-date { font-weight: 700; font-size: 0.82rem; color: var(--text-primary); white-space: nowrap; }
        .pos-footer-time { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; font-weight: 600; font-size: 0.78rem; color: var(--text-secondary); white-space: nowrap; }

        .pos-field-label { display: block; font-weight: 700; font-size: 0.8rem; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 6px; }
        .pos-input {
            width: 100%; padding: 12px 14px; border: 1.5px solid var(--border); border-radius: var(--radius-sm); font-size: 1.02rem; font-weight: 600;
            color: var(--text-primary); background: var(--white); min-height: 50px;
        }
        .pos-input:focus { outline: none; border-color: var(--gold); box-shadow: 0 0 0 4px rgba(var(--accent-rgb),0.15); }
        .pos-input::placeholder, .pos-amount-input-wrap input::placeholder, .pos-field-inline-input::placeholder { color: #9AA7B4; font-weight: 400; opacity: 1; }
        .pos-textarea { min-height: 72px; font-weight: 500; font-size: 0.98rem; resize: vertical; }
        .pos-row { display: grid; grid-template-columns: 1fr; gap: 10px; margin-bottom: 12px; }
        .pos-row:last-child { margin-bottom: 0; }
        .pos-row.two-col { grid-template-columns: 1fr; }
        @media (min-width: 560px) { .pos-row.two-col { grid-template-columns: 1fr 1fr; } }

        /* Donor fields — a leading icon plus a stacked label/placeholder inside one bordered
           box; touch targets stay at/above the ~48px minimum without ballooning past it. */
        .pos-field-box { display: flex; align-items: center; gap: 10px; border: 1.5px solid var(--border); border-radius: var(--radius-sm); padding: 6px 14px; min-height: 54px; background: var(--white); }
        .pos-field-box:focus-within { border-color: var(--gold); box-shadow: 0 0 0 4px rgba(var(--accent-rgb),0.15); }
        .pos-field-icon { font-size: 1.1rem; color: var(--text-secondary); flex-shrink: 0; }
        .pos-field-stack { display: flex; flex-direction: column; flex: 1; min-width: 0; }
        .pos-field-inline-label { font-size: 0.74rem; color: var(--text-secondary); font-weight: 700; }
        .pos-field-inline-input { border: none; outline: none; background: transparent; font-size: 1.02rem; font-weight: 600; color: var(--text-primary); padding: 0; width: 100%; }
        .pos-field-inline-input:disabled { color: var(--text-secondary); }

        /* Anonymous-donor row — sits under the donor fields, not inside its own pos-field-box,
           since it's a toggle/action pair rather than another text input. */
        .pos-anon-row { margin-top: 12px; padding-top: 12px; border-top: 1px dashed var(--border); display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; }
        .pos-anon-check { display: flex; align-items: center; gap: 8px; font-size: 0.85rem; font-weight: 600; color: var(--text-primary); cursor: pointer; }
        .pos-anon-check input { width: 18px; height: 18px; accent-color: var(--gold); cursor: pointer; }
        .pos-anon-nodetails-btn { border: 1px solid var(--border); background: var(--cream); color: var(--text-secondary); font-size: 0.78rem; font-weight: 700; padding: 7px 14px; border-radius: 999px; cursor: pointer; }
        .pos-anon-nodetails-btn:hover { border-color: var(--gold); color: var(--maroon); }
        .pos-anon-note { width: 100%; font-size: 0.78rem; color: #8a6d1f; background: #fff7ea; border: 1px solid #f0dfb8; border-radius: 8px; padding: 7px 12px; }
        .pos-anon-note a { color: #8a6d1f; font-weight: 700; margin-left: 6px; }

        /* Shared "currency-prefixed" amount field — used for both the plain free-amount
           input and any per-tier free-amount input, so a donor/operator always sees the
           currency right next to what they're typing. Mono figure face so the typed amount
           matches the preset tiles and summary total it feeds into. */
        .pos-amount-input-wrap { display: flex; align-items: stretch; border: 1.5px solid var(--border); border-radius: var(--radius-sm); overflow: hidden; background: var(--white); }
        .pos-amount-input-wrap:focus-within { border-color: var(--gold); box-shadow: 0 0 0 4px rgba(var(--accent-rgb),0.15); }
        .pos-amount-prefix { display: flex; align-items: center; justify-content: center; padding: 0 14px; background: var(--cream); color: var(--text-secondary); font-weight: 800; font-size: 1.02rem; border-right: 1.5px solid var(--border); flex-shrink: 0; }
        .pos-amount-input-wrap input { border: none; flex: 1; min-width: 0; min-height: 52px; padding: 12px 14px; font-size: 1.15rem; font-weight: 600; color: var(--text-primary); background: transparent; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; }
        .pos-amount-input-wrap input:focus { outline: none; box-shadow: none; }
        .pos-amount-input-stack { display: flex; flex-direction: column; justify-content: center; flex: 1; min-width: 0; }
        .pos-amount-input-stack input { padding: 0 14px 10px; min-height: auto; }
        {{-- Above the field, not below it — a hint reading "Any amount" under the input looked
             like it was describing a value just entered, rather than guiding what to type. --}}
        .pos-amount-hint { padding: 10px 16px 0; font-size: 0.8rem; color: var(--text-secondary); }

        .pos-pledge-amount-wrap { margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--border); }
        .pos-pledge-amount-label { display: block; font-size: 0.82rem; font-weight: 700; color: var(--text-primary); margin-bottom: 8px; }
        .pos-pledge-amount-hint { font-weight: 500; color: var(--text-secondary); }

        .pos-section-title { display: flex; align-items: center; gap: 8px; font-weight: 800; font-size: 0.95rem; color: var(--text-primary); margin: 20px 0 10px; }
        .pos-section-title:first-child { margin-top: 0; }
        .pos-section-title i { font-size: 1rem; color: var(--gold-hover); }

        .pos-card-header-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
        .pos-card-header-row .pos-card-subtitle { margin: 4px 0 0; }

        /* auto-fit rather than a fixed 3 columns — reflows gracefully at any width instead of
           forcing three equal columns that can squeeze text at narrow (phone/POS) sizes. */
        .pos-quick-amounts { display: grid; grid-template-columns: repeat(auto-fit, minmax(84px, 1fr)); gap: 8px; margin-bottom: 14px; }
        .pos-quick-amount-btn, .pos-tier-quick-btn {
            display: flex; align-items: center; justify-content: center;
            background: var(--shade); border: 1px solid var(--shade-border); color: var(--text-primary);
            font-weight: 700; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            font-variant-numeric: tabular-nums; padding: 8px 6px; min-height: 48px;
            border-radius: var(--radius-sm); font-size: 1rem;
        }
        .pos-quick-amount-btn:active, .pos-tier-quick-btn:active { background: #E7ECF1; }
        .pos-quick-amount-btn.active, .pos-tier-quick-btn.active {
            background: linear-gradient(135deg, var(--gold) 0%, var(--gold-hover) 100%);
            border-color: var(--gold); color: white; box-shadow: 0 3px 8px rgba(var(--accent-rgb),0.35);
        }

        /* Donation-type pills — sit in the card's header row (top-right), each toggling its
           own detail block below. A single-option event (the common case today) shows one
           pill that's always active; multiple options behave as an additive multi-select
           "cart", each with its own detail area revealed only while its pill is active. */
        .pos-tier-pills-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .pos-tier-pill { display: inline-flex; align-items: center; gap: 8px; padding: 0 18px; min-height: 48px; border-radius: var(--radius-sm); border: 1.5px solid var(--border); background: var(--white); font-weight: 700; font-size: 0.95rem; color: var(--text-primary); cursor: pointer; user-select: none; }
        .pos-tier-pill input[type="checkbox"] { display: none; }
        .pos-tier-pill.active { background: var(--gold); border-color: var(--gold); color: #fff; }

        .pos-tier-detail { display: none; }
        .pos-tier-detail.active { display: block; }
        .pos-tier-fixed-row { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 4px 0; }
        .pos-tier-fixed-amount { font-weight: 700; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; font-size: 1.05rem; color: var(--text-primary); }
        .pos-tier-qty { width: 76px; min-height: 48px; padding: 8px; font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-size: 1.05rem; font-weight: 700; border: 1.5px solid var(--border); border-radius: var(--radius-sm); text-align: center; }
        /* Same auto-fit reflow as .pos-quick-amounts above, and the same reasoning — this is
           the exact grid that was reported "breaking" at narrow widths under a fixed 3-column
           track. Size/look otherwise comes entirely from the shared .pos-quick-amount-btn,
           .pos-tier-quick-btn rule above. */
        .pos-tier-free-quick-amounts { display: grid; grid-template-columns: repeat(auto-fit, minmax(84px, 1fr)); gap: 8px; width: 100%; margin-bottom: 12px; }
        .pos-tier-total-row { display: none; }

        /* One row of equal tiles (column count set from JS as --method-count, since Pledge
           can be shown/hidden), keyed off the Payment Method card's own width rather than the
           viewport — that card is a narrow side column on a tablet even when the screen isn't.
           Too narrow for one row → a 2-column grid, with a lone last tile spanning both. */
        .pos-method-container { container-type: inline-size; }
        .pos-method-row { display: grid; gap: 10px; grid-template-columns: repeat(var(--method-count, 3), minmax(0, 1fr)); margin-bottom: 10px; }
        @container (max-width: 400px) {
            .pos-method-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .pos-method-row .pos-method-btn.pos-method-span { grid-column: 1 / -1; }
        }
        .pos-method-btn[hidden] { display: none; }
        /* Pledge records a promise, not money — dashed outline so it never reads as just
           another way of paying right now. */
        .pos-method-btn.pos-method-pledge:not(.active) { border-style: dashed; background: var(--white); }
        .pos-method-btn { position: relative; min-width: 0; padding: 12px 8px; text-align: center; line-height: 1.2; min-height: 92px; border-radius: var(--radius-sm); border: 1.5px solid var(--border); background: var(--shade); font-weight: 700; font-size: 0.92rem; color: var(--text-primary); display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .pos-method-btn.active { border-color: var(--gold); background: var(--gold); color: white; box-shadow: 0 4px 10px rgba(var(--accent-rgb),0.3); }
        .pos-method-btn.active::after {
            content: ''; position: absolute; left: 50%; bottom: -8px; transform: translateX(-50%);
            width: 0; height: 0; border-left: 8px solid transparent; border-right: 8px solid transparent;
            border-top: 8px solid var(--gold);
        }
        .pos-method-icon-badge { width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: var(--white); border: 1.5px solid var(--shade-border); margin-bottom: 6px; }
        .pos-method-btn.active .pos-method-icon-badge { background: rgba(255,255,255,0.25); border-color: transparent; }
        .pos-method-icon-badge i { font-size: 1.1rem; color: var(--gold-hover); }
        .pos-method-btn.active .pos-method-icon-badge i { color: #fff; }
        /* No paired terminal at all — EFT Terminal isn't a usable option right now. */
        .pos-method-btn.disabled { opacity: 0.45; cursor: not-allowed; }
        .pos-method-btn.disabled.active { border-color: var(--border); background: var(--shade); color: var(--text-primary); box-shadow: none; }
        .pos-method-btn.disabled.active::after { display: none; }

        .pos-save-btn {
            width: 100%; padding: 18px; border-radius: var(--radius-md); border: none;
            background: var(--maroon); color: white; font-weight: 700; font-size: 1.15rem;
            box-shadow: 0 4px 14px rgba(var(--primary-rgb),0.3); min-height: 68px;
        }
        .pos-save-btn:disabled { opacity: 0.55; }
        .pos-save-btn:active { transform: scale(0.98); }
        {{-- Inline on the same line as PAY, not its own row — keeps the button exactly the same
             height as the Bank Transfer/Cash state. Visually distinct (smaller, lighter, spaced
             caps) so the terminal name still reads as supporting detail, not competing with the
             amount for attention. --}}
        .pos-save-btn-terminal { font-size: 0.74rem; font-weight: 700; letter-spacing: 0.03em; text-transform: uppercase; color: rgba(255,255,255,0.72); }

        /* ---------- Pending Transactions — reuses the "Find Existing Devotee" overlay's own
           result-card look (same .find-devotee-result shell) instead of a data table, now
           that it shares that popup's trigger button. .pos-pending-amount sits where that
           card's second meta line would, styled as its own pill so the money is the thing
           that reads first, not just more small grey text. ---------- */
        .pos-pending-amount {
            display: inline-block; margin-top: 3px; padding: 2px 9px; border-radius: 20px;
            background: rgba(var(--accent-rgb),0.12); color: var(--maroon); font-weight: 800; font-size: 0.78rem;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums;
        }

        .pos-toast { position: fixed; bottom: 24px; right: 24px; background: var(--success); color: white; padding: 18px 26px; border-radius: var(--radius-md); font-weight: 700; font-size: 1.1rem; box-shadow: 0 14px 34px rgba(0,0,0,0.2); z-index: 999; display: none; }
        .pos-toast.error { background: var(--error); }

        /* A bottom-corner toast is easy to miss mid-transaction, with both the operator and
           donor's attention on the center of the screen — warnings/errors now interrupt with
           a real popup instead; a plain confirmation (e.g. "Clipboard copied") still just
           uses the quieter corner toast above. */
        .pos-warning-overlay { position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 1100; display: none; align-items: center; justify-content: center; padding: 20px; }
        .pos-warning-overlay.active { display: flex; }
        .pos-warning-popup { background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 380px; box-shadow: 0 24px 60px rgba(0,0,0,0.35); overflow: hidden; text-align: center; }
        .pos-warning-icon { background: var(--error); color: #fff; font-size: 1.8rem; padding: 20px; }
        .pos-warning-body { padding: 22px 24px 26px; }
        .pos-warning-message { font-weight: 700; font-size: 1.05rem; color: var(--text-primary); margin-bottom: 18px; }
        .pos-warning-ok-btn { width: 100%; padding: 14px; border-radius: var(--radius-sm); border: none; background: var(--maroon); color: #fff; font-weight: 700; font-size: 0.98rem; }
        .pos-warning-ok-btn:active { filter: brightness(0.92); }

        /* ---------- find-devotee-* — originally "Find Existing Devotee" (now disabled; see
           the HTML below), this shell is reused as-is for the Pending Transactions popup so
           it inherits the same colour theme and scrollable result-card look. ---------- */
        .find-devotee-overlay { position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 1100; display: none; align-items: center; justify-content: center; padding: 20px; }
        .find-devotee-overlay.active { display: flex; }
        .find-devotee-modal {
            background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 480px;
            max-height: calc(100vh - 40px); box-shadow: 0 24px 60px rgba(0,0,0,0.35);
            overflow: hidden; display: flex; flex-direction: column;
        }
        /* iPadOS/iOS Safari's address/toolbar chrome makes plain `vh` taller than what's
           actually visible — a fixed, vh-sized, vertically-centred modal then renders with
           its top clipped above the real viewport, reading as "stuck to the bottom" with
           most of a long list hidden above the fold. `dvh` tracks the real visible area;
           browsers that don't support it just keep the `vh` rule above. */
        @supports (max-height: 100dvh) {
            .find-devotee-modal { max-height: calc(100dvh - 40px); }
        }
        .find-devotee-modal.pending-transactions-modal { max-width: 960px; }
        .find-devotee-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 20px; border-bottom: 1px solid var(--border); flex-shrink: 0; }
        .find-devotee-header-title { display: flex; align-items: center; gap: 9px; font-weight: 700; font-size: 1.05rem; color: var(--text-primary); }
        .find-devotee-header-title i { color: var(--gold-hover); font-size: 1.05rem; }
        .find-devotee-close-btn { background: none; border: none; font-size: 1.5rem; line-height: 1; color: var(--text-secondary); padding: 0 4px; }
        .find-devotee-body { padding: 18px 20px 20px; overflow-y: auto; }
        .find-devotee-search-input {
            width: 100%; border: 1.5px solid var(--border); border-radius: var(--radius-sm);
            padding: 12px 14px; font-size: 1rem; outline: none; color: var(--text-primary);
        }
        .find-devotee-search-input:focus { border-color: var(--gold); box-shadow: 0 0 0 4px rgba(var(--accent-rgb),0.15); }
        .find-devotee-hint { font-size: 0.8rem; color: var(--text-secondary); margin-top: 7px; }
        .find-devotee-results { margin-top: 14px; display: flex; flex-direction: column; gap: 10px; }
        .find-devotee-result { display: flex; align-items: center; gap: 12px; border: 1.5px solid var(--border); border-radius: var(--radius-sm); padding: 12px 14px; background: var(--shade); }
        .find-devotee-result-icon {
            width: 38px; height: 38px; border-radius: 50%; background: var(--white); border: 1.5px solid var(--border);
            display: flex; align-items: center; justify-content: center; color: var(--text-secondary); font-size: 1rem; flex-shrink: 0;
        }
        .find-devotee-result-info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
        .find-devotee-result-name { font-weight: 700; color: var(--text-primary); font-size: 0.95rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .find-devotee-result-meta { font-size: 0.78rem; color: var(--text-secondary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .find-devotee-select-btn {
            flex-shrink: 0; border: 1.5px solid var(--border); background: var(--white); border-radius: 20px;
            padding: 7px 17px; font-weight: 700; font-size: 0.82rem; color: var(--text-primary);
            text-decoration: none; display: inline-block;
        }
        .find-devotee-select-btn:active { background: var(--cream); }
        .find-devotee-empty, .find-devotee-loading { text-align: center; color: var(--text-secondary); font-size: 0.88rem; padding: 22px 0; }

        /* ---------- Pending Transactions table — one row per line, wide enough for Mobile
           and Email together (both masked, same privacy bar searchDevotee() already uses),
           distinct header colour (gold-on-cream) from the Select action (white/bordered
           pill) so the two never read as the same control. ---------- */
        .pt-table-wrap { overflow-x: auto; margin-top: 14px; border: 1px solid #E2E8F0; border-radius: 12px; }
        .pt-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
        .pt-table thead th { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: #64748B; background: #F8FAFC; padding: 10px 14px; text-align: left; border-bottom: 1px solid #E2E8F0; position: sticky; top: 0; }
        .pt-table tbody td { padding: 9px 14px; border-bottom: 1px solid #EEF2F6; font-size: 0.85rem; vertical-align: middle; color: var(--text-primary); }
        .pt-table tbody tr:last-child td { border-bottom: none; }
        .pt-table .text-end { text-align: right; }
        .pt-masked { color: var(--text-secondary); font-variant-numeric: tabular-nums; }
        .pt-amount { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-variant-numeric: tabular-nums; font-weight: 700; color: var(--maroon); }
        /* The whole row is the tap target (no separate Select button that a narrow,
           horizontally-scrolling table could push off-screen). A trailing chevron is the
           only affordance, always in the last, narrow column so it never scrolls away. */
        .pt-row { cursor: pointer; -webkit-tap-highlight-color: transparent; transition: background 0.12s; }
        .pt-row:hover { background: #F8FAFC; }
        .pt-row:active { background: var(--cream); }
        .pt-row:focus-visible { outline: 2px solid var(--gold); outline-offset: -2px; background: #F8FAFC; }
        .pt-chevron-cell { width: 28px; padding-left: 0 !important; color: var(--text-secondary); }
        .pt-row:hover .pt-chevron-cell, .pt-row:focus-visible .pt-chevron-cell { color: var(--maroon); }
        .pt-meta { display: none; }

        /* Compact layout — keyed off the popup's own width (it's sized to the Donor Details
           card, which can be narrow on a tablet even when the viewport isn't), not the
           viewport. Each row becomes a two-line card: donor + amount on top, date and
           masked contact details underneath, chevron on the right. No horizontal scroll. */
        .pt-table-wrap { container-type: inline-size; }
        @container (max-width: 640px) {
            .pt-table, .pt-table tbody { display: block; white-space: normal; }
            .pt-table thead { display: none; }
            .pt-table tbody tr.pt-row {
                display: grid; grid-template-columns: minmax(0, 1fr) auto 22px;
                grid-template-areas: "name amount chev" "meta meta chev";
                align-items: center; column-gap: 10px; row-gap: 3px;
                padding: 12px 14px; border-bottom: 1px solid #EEF2F6;
            }
            .pt-table tbody tr.pt-row:last-child { border-bottom: none; }
            .pt-table tbody tr.pt-row td { padding: 0; border: none; }
            .pt-table tbody td.pt-date, .pt-table tbody td.pt-mobile, .pt-table tbody td.pt-email { display: none; }
            .pt-table tbody td.pt-name { grid-area: name; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .pt-table tbody td.pt-amount { grid-area: amount; white-space: nowrap; }
            .pt-table tbody td.pt-meta { grid-area: meta; display: block; font-size: 0.76rem; color: var(--text-secondary); line-height: 1.4; overflow-wrap: anywhere; }
            .pt-table tbody td.pt-chevron-cell { grid-area: chev; width: auto; text-align: right; font-size: 1rem; }
        }

        /* Cash/Bank Transfer confirmation — these two methods aren't verified on the spot by
           a terminal, so the clerk and donor both need a clear "it's recorded, a receipt is
           on its way" moment rather than a corner toast. Same popup shell as the warning
           above (just green instead of red), and dismisses itself: a tap anywhere on the
           overlay (OK button included, since the click bubbles to it) or a short timeout. */
        .pos-confirm-overlay { position: fixed; inset: 0; background: rgba(20,30,45,0.6); backdrop-filter: blur(3px); -webkit-backdrop-filter: blur(3px); z-index: 1100; display: none; align-items: center; justify-content: center; padding: 20px; cursor: pointer; }
        .pos-confirm-overlay.active { display: flex; }
        .pos-confirm-popup { background: #fff; border-radius: 20px; width: 620px; max-width: 92vw; box-shadow: 0 24px 60px rgba(15,23,42,0.35); overflow: hidden; text-align: center; cursor: default; }
        {{-- The corner highlight is a second background-image, not a ::before — a pseudo-element
             here would paint as its own positioned layer above the plain inline icon/title text
             (positioned content paints after in-flow content, regardless of source order),
             washing over them. Stacked backgrounds have no such risk: a background always
             paints behind its own element's content, full stop. --}}
        .pos-confirm-header {
            min-height: 110px; padding: 20px 28px;
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #12b76a 0%, #039855 100%);
            color: #fff; display: flex; align-items: center; justify-content: center; gap: 16px;
        }
        .pos-confirm-header-icon { font-size: 1.7rem; flex-shrink: 0; }
        .pos-confirm-header-divider { width: 1px; align-self: stretch; background: rgba(255,255,255,0.4); flex-shrink: 0; }
        .pos-confirm-header-title { font-weight: 700; font-size: 1.7rem; letter-spacing: 0.3px; }
        .pos-confirm-body { padding: 36px 32px 32px; }
        .pos-confirm-icon-wrap { position: relative; width: 90px; height: 90px; margin: 0 auto 26px; display: flex; align-items: center; justify-content: center; }
        .pos-confirm-icon-halo { position: absolute; inset: 0; border-radius: 50%; background: rgba(7,148,85,0.12); }
        .pos-confirm-icon-circle { position: relative; width: 64px; height: 64px; border-radius: 50%; background: #12b76a; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; box-shadow: 0 6px 16px rgba(18,183,106,0.35); }
        .pos-confirm-accent { position: absolute; width: 10px; height: 2px; border-radius: 1px; background: #12b76a; opacity: 0.6; }
        .pos-confirm-accent.accent-tl { top: 6px; left: 6px; transform: rotate(45deg); }
        .pos-confirm-accent.accent-tr { top: 6px; right: 6px; transform: rotate(-45deg); }
        .pos-confirm-accent.accent-bl { bottom: 6px; left: 6px; transform: rotate(-45deg); }
        .pos-confirm-accent.accent-br { bottom: 6px; right: 6px; transform: rotate(45deg); }
        .pos-confirm-message { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; font-weight: 600; font-size: 21px; line-height: 1.5; color: #142B45; margin: 0 auto 28px; max-width: 460px; }
        .pos-confirm-message .pos-confirm-amount { color: #079455; font-weight: 700; }
        .pos-confirm-message .pos-confirm-email { color: #1570EF; font-weight: 600; overflow-wrap: break-word; }
        .pos-confirm-ok-btn {
            width: 100%; min-height: 60px; padding: 14px; border-radius: 12px; border: none; cursor: pointer;
            background: linear-gradient(135deg, #1570EF, #0560D8); color: #fff;
            font-weight: 700; font-size: 18px; display: flex; align-items: center; justify-content: center; gap: 10px;
        }
        .pos-confirm-ok-btn:hover { filter: brightness(1.05); }
        .pos-confirm-ok-btn:active { filter: brightness(0.92); transform: scale(0.99); }
        .pos-confirm-ok-btn:focus-visible { outline: 3px solid #1570EF; outline-offset: 2px; }
        @media (max-width: 480px) {
            .pos-confirm-header { min-height: 90px; }
            .pos-confirm-header-title { font-size: 1.3rem; }
            .pos-confirm-message { font-size: 18px; }
            .pos-confirm-ok-btn { min-height: 54px; }
        }

        /* ---------- EFT terminal status popup — center-screen, mirrors what's on the
           physical/virtual PIN pad while a card payment is in progress ---------- */
        .eft-modal-overlay {
            position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 1000;
            display: none; align-items: center; justify-content: center; padding: 20px;
        }
        .eft-modal-overlay.active { display: flex; }
        .eft-modal {
            background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 460px;
            max-height: calc(100vh - 40px); box-shadow: 0 24px 60px rgba(0,0,0,0.35);
            overflow: hidden; text-align: center; display: flex; flex-direction: column;
            position: relative;
        }
        {{-- A thin light chases around the modal's own border while a payment is in flight —
             only during .pending, via :has(), so it stops the instant success/error/override
             land. Built from a conic-gradient ring masked down to just the border using the
             padding-box/content-box dual-mask trick. The bright segment's angle is animated
             directly via an @property custom property — NOT by rotating the masked element
             itself, which was the earlier bug: rotating a rectangular ring as a rigid shape
             spins the rectangle away from the modal's own bounds, showing as a diagonal bar
             sweeping across the card instead of a light following its fixed border path. --}}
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
        {{-- Header colour reacts to #eftModalStatusBox's own state class (already toggled by
             the existing, untouched polling JS) via :has() — the app's own maroon brand while
             the transaction is still in progress, green once approved, red once declined. Zero
             JS changes needed. --}}
        .eft-modal-header {
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), var(--eft-head);
            color: white; padding: 18px 20px; font-weight: 800; letter-spacing: 0.06em;
            font-size: 0.95rem; text-transform: uppercase; flex-shrink: 0;
        }
        .eft-modal:has(.eft-modal-status-box.success) .eft-modal-header {
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #12b76a 0%, #039855 100%);
        }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header {
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.14), transparent 60%), linear-gradient(135deg, #F04438 0%, #D92D20 55%, #B42318 100%);
        }
        {{-- Same :has() trick swaps the header's own title/icon text for the declined state —
             both variants are always in the DOM, CSS just shows one or the other. --}}
        .eft-modal-header-icon-error, .eft-modal-header-title-error { display: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-icon-default,
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-title-default { display: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-icon-error,
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-title-error { display: inline-block; }
        {{-- min-height:0 is the flexbox gotcha fix — without it a flex child never actually
             shrinks to scroll, it just overflows its parent instead, which is exactly how a
             long Action Framework response (mx51's "13.37" full-element test case among them)
             used to push the whole modal past the viewport instead of scrolling internally. --}}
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
        {{-- Declined specifically switches to a horizontal icon+divider+message row (per the
             supplied design) rather than the stacked layout pending/success keep — .eft-modal-
             status-text is `display:contents` by default so wrapping statusLine1/2 in it doesn't
             change anything for those two states; only .error turns it into its own column. --}}
        .eft-modal-status-box.error { background: #FEF3F2; border-color: #FEE4E2; flex-direction: row; justify-content: flex-start; text-align: left; }
        {{-- A static card icon with three pulsing dots beneath it, instead of the earlier
             expanding "waving circle" rings — a payment-themed but calmer processing cue. --}}
        .eft-modal-payment-anim { display: none; flex-direction: column; align-items: center; gap: 7px; margin: 0 auto 4px; }
        .eft-modal-status-box.pending .eft-modal-payment-anim { display: flex; }
        .eft-modal-payment-anim i { font-size: 1.5rem; color: var(--gold-hover); }
        .eft-modal-payment-anim-dots { display: flex; gap: 5px; }
        .eft-modal-payment-anim-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--gold-hover); opacity: 0.3; animation: eftDotPulse 1.2s ease-in-out infinite; }
        .eft-modal-payment-anim-dot:nth-child(2) { animation-delay: 0.2s; }
        .eft-modal-payment-anim-dot:nth-child(3) { animation-delay: 0.4s; }
        @keyframes eftDotPulse { 0%, 80%, 100% { opacity: 0.3; transform: scale(0.8); } 40% { opacity: 1; transform: scale(1.2); } }
        .eft-modal-status-icon { font-size: 2rem; margin-bottom: 2px; display: none; }
        .eft-modal-status-box.success .eft-modal-status-icon.icon-success { display: block; color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-icon.icon-error {
            display: flex; align-items: center; justify-content: center; margin: 0; flex-shrink: 0;
            width: 40px; height: 40px; border-radius: 50%; background: #F04438; color: #fff; font-size: 1.1rem;
        }
        .eft-modal-status-divider { display: none; width: 2px; align-self: stretch; background: #FECDCA; margin: 0 14px; flex-shrink: 0; }
        .eft-modal-status-box.error .eft-modal-status-divider { display: block; }
        .eft-modal-status-text { display: contents; }
        .eft-modal-status-box.error .eft-modal-status-text { display: flex; flex-direction: column; gap: 2px; }
        .eft-modal-status-line { font-weight: 700; font-size: 1.05rem; color: var(--text-primary); letter-spacing: 0.02em; }
        .eft-modal-status-box.success .eft-modal-status-line { color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-line { text-align: left; color: #D92D20; }
        {{-- Always the same wording, deliberately separate from statusLine1/2 above (which keep
             showing mx51's own real decline reason, untouched) — a fixed, generic next-step hint
             rather than a second attempt at explaining what went wrong. Suppressed specifically
             for a CANCELLED result (status-cancelled, set by finishDeclined()) — "check your
             card details" doesn't apply to a terminal timeout/cancellation, only to an actual
             card decline, and mx51's own reference UI for a cancellation shows no such hint. --}}
        .eft-modal-decline-hint { display: none; color: #667085; font-size: 0.92rem; line-height: 1.5; margin: 14px 0 0; }
        .eft-modal:has(.eft-modal-status-box.error):not(:has(.eft-modal-status-box.status-cancelled)) .eft-modal-decline-hint { display: block; }
        .eft-modal-cancel-btn {
            width: 100%; padding: 14px; border-radius: var(--radius-sm); border: 2px solid var(--border);
            background: var(--white); color: var(--text-secondary); font-weight: 700; font-size: 0.95rem;
        }
        .eft-modal-cancel-btn:active { background: var(--cream); }
        {{-- Visibly greyed out the instant it's clicked (cancelBtn.disabled = true happens
             synchronously in the click handler) — without this it kept its normal look, so
             nothing on screen confirmed the tap had actually registered. --}}
        .eft-modal-cancel-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        {{-- Once declined, this same button (still "Cancel Payment" — nothing left to cancel,
             so it's the dismiss action) becomes the blue primary treatment the design calls for,
             matching the OK button on Donation Recorded. --}}
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-cancel-btn {
            background: linear-gradient(135deg, #1570EF, #0560D8); color: #fff; border: none;
        }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-cancel-btn:active { filter: brightness(0.92); }

        /* Terminal soft-key buttons (OK/Yes/No/Authorise) — only ever shown when Linkly's own
           display notification currently flags that key as available (data.controls), never
           guessed at or shown speculatively. */
        .eft-modal-keys { display: none; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
        .eft-modal-keys.active { display: flex; }
        .eft-modal-key-btn {
            flex: 1 1 auto; min-width: 90px; padding: 13px 10px; border-radius: var(--radius-sm); border: 2px solid transparent;
            font-weight: 700; font-size: 0.95rem; color: #fff;
        }
        .eft-modal-key-btn:active { filter: brightness(0.92); }
        .eft-modal-key-btn.key-ok, .eft-modal-key-btn.key-yes, .eft-modal-key-btn.key-authorise { background: var(--success); }
        .eft-modal-key-btn.key-no { background: var(--error); }

        /* CBA Smart Terminal (mx51 SCI) — dynamic Action Framework elements, rendered from
           whatever pos_instructions the terminal sends for this step (text/button/input/
           image), never a fixed set like the Linkly soft-keys above. */
        .sci-af-row { display: flex; gap: 8px 12px; flex-wrap: wrap; align-items: center; margin-bottom: 8px; }
        .sci-af-row:last-child { margin-bottom: 0; }
        {{-- No forced width:100% — mx51 groups related text elements into the same
             horizontal_layout row expecting them to sit side by side (e.g. "Label 1: Value 1"
             next to "Label 2: Value 2"); forcing each onto its own line defeated that grouping
             entirely. A text element alone in its own row still reads fine at its natural
             width. --}}
        .sci-af-text { font-size: 0.88rem; color: var(--text-secondary); text-align: left; }
        {{-- Outlined, same blue accent as the Donation Recorded popup's OK button and this
             modal's own header highlight — one shared payment-flow palette, not a block of
             solid colour identical to the header above it. --}}
        .sci-af-btn { flex: 1 1 auto; min-width: 90px; padding: 10px 10px; border-radius: var(--radius-sm); border: 2px solid #1570EF; font-weight: 700; font-size: 0.88rem; color: #1570EF; background: var(--white); }
        .sci-af-btn:active { background: #EFF6FF; }
        {{-- flex-wrap lets a long label (mx51's own test fields can be verbose, e.g.
             "Input 1 (input_name_1_...)") drop to its own line above the input instead of
             forcing the row wider than the modal — that horizontal overflow was the other
             half of the "doesn't fit" complaint, alongside the vertical one above. --}}
        .sci-af-input-wrap { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; flex: 1 1 100%; }
        .sci-af-input-label { font-size: 0.8rem; color: var(--text-secondary); }
        .sci-af-input { flex: 1 1 160px; min-width: 120px; padding: 9px 12px; border-radius: var(--radius-sm); border: 2px solid var(--border); font-size: 0.88rem; }
        {{-- Capped height — mx51's own supplied branding image (SCITX06's signature step
             among others) is a real `type: 'image'` element rendered like any other, not a
             locally bundled logo; without a height cap it could render at an arbitrarily large
             natural size and dominate the whole modal. --}}
        .sci-af-image { max-width: 100%; max-height: 64px; display: block; margin: 6px auto; border-radius: var(--radius-sm); }
        .sci-af-details { text-align: left; font-size: 0.78rem; color: var(--text-secondary); line-height: 1.45; }
        #eftModalActionFramework { margin-bottom: 10px; }

        /* Manual recovery override — CBA SCI has no cancel API, so once a transaction has
           actually started, "Cancel" is replaced by an honest "confirm the real outcome"
           prompt instead of pretending the payment can be stopped mid-flight. Deliberately
           plain — an amber "unknown" icon, a question, Yes/No — not styled as a decline (it
           isn't one: the whole point is that the real outcome is still unknown). */
        .eft-modal-override-icon { width: 52px; height: 52px; border-radius: 50%; background: #F2A900; color: #fff; font-size: 1.5rem; display: flex; align-items: center; justify-content: center; margin: 4px auto 14px; }
        .eft-modal-override-title { font-weight: 800; font-size: 1.2rem; color: var(--text-primary); margin-bottom: 8px; }
        .eft-modal-override-subtitle { font-size: 0.92rem; color: var(--text-secondary); margin-bottom: 18px; }
        .eft-modal-override-actions { display: flex; gap: 10px; margin-bottom: 10px; justify-content: center; }
        .eft-override-btn { flex: 0 1 120px; padding: 12px 10px; border-radius: var(--radius-sm); border: 1.5px solid var(--border); background: var(--white); font-weight: 700; font-size: 0.95rem; color: var(--text-primary); }
        .eft-override-btn:active { background: var(--cream); }
        .eft-override-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .eft-modal-override-saving { font-weight: 700; font-size: 1.05rem; color: var(--text-secondary); margin: 10px 0; }
        {{-- Tiny and muted, not part of the status box — a quiet "still watching" caption, not
             a claim from the terminal itself. Hidden once the override takes over, same as the
             status box it used to live inside. --}}
        .eft-modal-countdown { font-size: 0.72rem; color: var(--text-secondary); margin: 10px 0 0; text-align: center; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-countdown { display: none; }
        {{-- The override is a genuinely different moment from a decline (mx51's own prompt
             literally asks whether it went through — the outcome is unknown, not negative), so
             none of the "Payment Declined" branding (header text/icon swap, big X, decline hint)
             applies here even though the status box also uses the 'error' tint for both. These
             rules win over the .error-driven ones above whenever the override is visible. --}}
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header {
            background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), var(--eft-head);
        }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-title-error,
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-icon-error { display: none; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-title-default,
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-icon-default { display: inline-block; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-status-box,
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-decline-hint { display: none; }

        /* ================================================================
           Cashier layout (Dec 2026): one entry card on the left (donor → amount →
           details), and a fixed checkout column on the right (summary → payment method →
           what will happen → the one big button). Touch-sized throughout.
           ================================================================ */
        .pos-main { padding: 16px 20px 12px; }
        .pos-grid { max-width: 1680px; gap: 18px; }
        @media (min-width: 900px) { .pos-grid { grid-template-columns: minmax(0, 1.42fr) minmax(360px, 1fr); } }
        @media (min-width: 900px) { .pos-side { top: 88px; } }

        .pos-entry-card { padding: 0; border-radius: var(--radius-lg); box-shadow: 0 1px 3px rgba(15,23,42,0.06), 0 6px 18px rgba(15,23,42,0.04); }
        .pos-section { padding: 18px 22px 20px; }
        .pos-section + .pos-section { border-top: 1px solid var(--border); }
        .pos-card-title { font-size: 1.18rem; font-weight: 800; gap: 12px; }
        .pos-card-title-text small { font-size: 0.85em; font-weight: 600; color: var(--text-secondary); }
        .pos-step-badge { width: 34px; height: 34px; font-size: 1.02rem; box-shadow: 0 2px 6px rgba(var(--primary-rgb),0.25); }
        .pos-card-title-icon { width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; background: rgba(var(--primary-rgb),0.08); color: var(--maroon); }
        .pos-card-title-icon i { color: var(--maroon) !important; font-size: 1.1rem; }
        .pos-card-subtitle { margin: 2px 0 14px 46px; font-size: 0.86rem; }
        .pos-card-header-row { margin-bottom: 14px; }
        .pos-card-header-row .pos-card-subtitle { margin: 2px 0 0 46px; }
        .pos-card-title-spaced { margin-bottom: 12px; }
        .pos-card-title-clear-btn { min-height: 42px; padding: 0 14px; font-size: 0.86rem; border-radius: 10px; gap: 7px; }
        .pos-card-title-clear-btn i { color: var(--gold-hover); font-size: 1rem; }
        .pos-field-box { min-height: 58px; border-radius: 10px; }
        .pos-row { margin-bottom: 12px; }
        .pos-textarea { min-height: 64px; border-radius: 10px; }

        /* Amount presets: big tiles, the chosen one outlined in the primary colour. */
        .pos-quick-amounts { grid-template-columns: repeat(auto-fit, minmax(96px, 1fr)); gap: 10px; }
        .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 58px; font-size: 1.12rem; font-weight: 800; border-radius: 10px; background: var(--shade); }
        .pos-quick-amount-btn.active, .pos-tier-quick-btn.active {
            background: rgba(var(--primary-rgb),0.07); border: 2px solid var(--maroon); color: var(--maroon); box-shadow: none;
        }
        .pos-amount-input-wrap { border-radius: 10px; min-height: 64px; }
        .pos-amount-input-wrap input { font-size: 1.3rem; font-weight: 700; }
        .pos-tier-pill { min-height: 46px; border-radius: 10px; }
        .pos-tier-pill.active { background: var(--gold); border-color: var(--gold); color: #fff; box-shadow: 0 2px 6px rgba(var(--accent-rgb),0.35); }

        /* Summary: the money first, then who / what / how. */
        .pos-side { gap: 14px; }
        .pos-summary-card { padding: 16px 20px 14px; border-radius: var(--radius-lg); }
        .pos-summary-label { font-size: 0.95rem; letter-spacing: 0; text-transform: none; font-weight: 800; }
        .pos-summary-label i { font-size: 1.1rem; }
        .pos-summary-total-center { margin: 8px 0 10px; }
        .pos-summary-total-value { font-size: clamp(2.1rem, 4.2vw, 2.9rem); letter-spacing: -0.02em; }
        .pos-summary-rows { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 5px 18px; margin: 12px 0 0; font-size: 0.95rem; }
        .pos-summary-rows dt { font-weight: 500; color: var(--text-secondary); }
        .pos-summary-rows dd { margin: 0; font-weight: 700; color: var(--text-primary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pos-summary-rows dd.is-empty { color: var(--text-secondary); font-weight: 500; font-style: italic; }

        /* Payment method: a 2 × 2 grid of wide tiles — icon, name, one-line hint. */
        .pos-method-card { padding: 16px 18px 18px; border-radius: var(--radius-lg); }
        .pos-method-card .pos-card-subtitle { margin-bottom: 12px; }
        .pos-method-row { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; gap: 10px; margin: 0; }
        .pos-method-row .pos-method-btn.pos-method-span { grid-column: 1 / -1; }
        .pos-method-btn {
            flex-direction: row; justify-content: flex-start; align-items: center; gap: 12px; text-align: left;
            min-height: 72px; padding: 10px 14px; border-radius: 12px; background: var(--white);
            border: 1.5px solid var(--border); color: var(--text-primary); font-size: 1rem;
        }
        .pos-method-btn:hover { border-color: rgba(var(--primary-rgb),0.45); }
        .pos-method-icon-badge { width: 40px; height: 40px; margin: 0; border-radius: 10px; border: none; background: var(--shade); flex-shrink: 0; }
        .pos-method-icon-badge i { font-size: 1.3rem; color: var(--maroon); }
        .pos-method-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
        .pos-method-name { font-weight: 800; font-size: 1.02rem; }
        .pos-method-sub { font-size: 0.76rem; font-weight: 500; color: var(--text-secondary); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pos-method-sub:empty { display: none; }
        .pos-method-btn.active { background: rgba(var(--primary-rgb),0.06); border: 2px solid var(--maroon); color: var(--maroon); box-shadow: 0 2px 10px rgba(var(--primary-rgb),0.12); padding: 9.5px 13.5px; }
        .pos-method-btn.active::after { display: none; }
        .pos-method-btn.active .pos-method-icon-badge { background: var(--maroon); }
        .pos-method-btn.active .pos-method-icon-badge i { color: #fff; }
        .pos-method-btn.active .pos-method-sub { color: rgba(var(--primary-rgb),0.75); }
        .pos-method-btn.disabled { opacity: 1; background: var(--shade); color: var(--text-secondary); }
        .pos-method-btn.disabled .pos-method-icon-badge { background: #fff; }
        .pos-method-btn.disabled .pos-method-icon-badge i { color: var(--text-secondary); }
        .pos-method-btn.pos-method-pledge:not(.active) { border-style: dashed; }

        /* What pressing the button will do. */
        .pos-method-note { display: flex; align-items: center; gap: 14px; padding: 12px 16px; border-radius: var(--radius-md); background: #F0FDF4; border: 1px solid #BBF7D0; color: #14532D; }
        .pos-method-note[hidden] { display: none; }
        .pos-method-note > i { font-size: 1.55rem; padding-right: 14px; border-right: 1px solid currentColor; border-right-color: rgba(0,0,0,0.12); }
        .pos-method-note strong { display: block; font-size: 1rem; font-weight: 800; }
        .pos-method-note span { display: block; font-size: 0.86rem; opacity: 0.9; }
        .pos-method-note[data-tone="wait"] { background: var(--banner-bg); border-color: var(--banner-border); color: var(--banner-text); }
        .pos-method-note[data-tone="info"] { background: #F5F3FF; border-color: #DDD6FE; color: #4C1D95; }

        /* The one big button. */
        .pos-save-btn {
            display: flex; align-items: center; justify-content: center; gap: 12px; flex-wrap: wrap;
            min-height: 78px; padding: 14px 20px; border-radius: var(--radius-lg); font-size: 1.32rem; font-weight: 800;
            background: linear-gradient(180deg, rgba(255,255,255,0.06), rgba(0,0,0,0.06)), var(--maroon);
            box-shadow: 0 6px 18px rgba(var(--primary-rgb),0.32);
        }
        .pos-save-btn i { font-size: 1.4rem; }
        .pos-save-btn-amount { font-size: 1rem; font-weight: 700; padding: 4px 10px; border-radius: 8px; background: rgba(255,255,255,0.16); font-variant-numeric: tabular-nums; }

        .pos-edit-banner { margin-bottom: 14px; }

        @media (max-width: 899px) {
            .pos-main { padding: 12px 12px 10px; }
            .pos-section { padding: 16px 16px 18px; }
            .pos-card-subtitle, .pos-card-header-row .pos-card-subtitle { margin-left: 0; }
            .pos-card-title-actions { margin-left: auto; }
        }
        @media (max-width: 420px) {
            .pos-quick-amounts { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
            .pos-method-btn { min-height: 64px; padding: 8px 10px; gap: 9px; }
            .pos-method-btn.active { padding: 7.5px 9.5px; }
            .pos-method-icon-badge { width: 34px; height: 34px; }
            .pos-method-name { font-size: 0.94rem; }
            .pos-save-btn { font-size: 1.12rem; min-height: 68px; }
            .pos-footer { padding: 8px 12px; }
        }

        .pos-narrow-only { display: none; }
        .pos-mobile-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 40; display: flex; align-items: center; gap: 12px; padding: 10px 14px; padding-bottom: calc(10px + env(safe-area-inset-bottom, 0px)); background: var(--white); border-top: 1px solid var(--border); box-shadow: 0 -6px 18px rgba(15,23,42,0.1); }
        .pos-mobile-bar[hidden] { display: none; }
        .pos-mobile-bar-total { display: flex; flex-direction: column; min-width: 0; flex: 1; line-height: 1.2; }
        .pos-mobile-bar-total strong { font-size: 1.3rem; font-weight: 800; color: var(--maroon); font-variant-numeric: tabular-nums; }
        .pos-mobile-bar-total span { font-size: 0.8rem; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pos-mobile-bar button { flex-shrink: 0; display: inline-flex; align-items: center; gap: 4px; height: 50px; padding: 0 20px; border: none; border-radius: 12px; background: var(--maroon); color: #fff; font-weight: 800; font-size: 1.02rem; }
        .pos-mobile-bar button i { font-size: 1.4rem; }
        body.has-mobile-bar .pos-footer-bar { padding-bottom: 76px; }
        @media (max-width: 420px) {
            .pos-nav-event { display: none; }
            .pos-nav .pos-narrow-only { display: list-item; list-style: none; }
            .pos-method-sub { display: none; }
            .pos-method-name { font-size: 0.95rem; }
        }

        /* Short laptop/tablet-landscape screens: tighter spacing so the main button stays
           on screen without scrolling. */
        @media (min-width: 900px) and (max-height: 860px) {
            .pos-main { padding-top: 12px; }
            .pos-card-subtitle { display: none; }
            .pos-card-header-row { margin-bottom: 12px; align-items: center; }
            .pos-card-title { margin-bottom: 12px; }
            .pos-card-header-row .pos-card-title { margin-bottom: 0; }
            .pos-section { padding: 14px 20px 16px; }
            .pos-side { gap: 10px; }
            .pos-summary-card { padding: 12px 18px; }
            .pos-summary-total-center { margin: 2px 0 6px; }
            .pos-summary-total-value { font-size: 2.2rem; }
            .pos-summary-rows { margin-top: 8px; gap: 2px 18px; font-size: 0.9rem; }
            .pos-method-card { padding: 12px 14px 14px; }
            .pos-method-btn { min-height: 60px; padding: 8px 12px; }
            .pos-method-btn.active { padding: 7.5px 11.5px; }
            .pos-method-note { padding: 9px 14px; }
            .pos-save-btn { min-height: 66px; }
            .pos-edit-banner { margin-bottom: 10px; padding: 9px 14px; }
        }

        /* ================================================================
           Register layout (desktop / tablet landscape): the screen splits edge to edge —
           entry on the left, a full-height checkout panel docked to the right with the big
           button pinned at its foot. Each side scrolls on its own; the page itself doesn't.
           ================================================================ */
        @media (min-width: 900px) {
            body[data-pos-view="entry"] { height: 100vh; height: 100dvh; min-height: 0; overflow: hidden; }
            body[data-pos-view="entry"] .pos-main { padding: 0; flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
            body[data-pos-view="entry"] #posEntryView { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
            body[data-pos-view="entry"] .pos-footer { padding: 6px 24px; }
            .pos-edit-banner { max-width: none; margin: 0 !important; border-radius: 0; border-width: 0 0 1px; padding: 10px 28px; }

            .pos-grid { max-width: none; flex: 1 1 auto; min-height: 0; gap: 0; align-items: stretch;
                grid-template-columns: minmax(0, 1fr) clamp(380px, 33vw, 560px) !important; }
            /* The entry panel fills its half edge to edge — no gutter, no rounded card. */
            .pos-col-left { overflow-y: auto; padding: 0; background: var(--white); }
            .pos-entry-card { min-height: 100%; display: flex; flex-direction: column; border: none; border-radius: 0; box-shadow: none; }
            .pos-section { padding-left: 28px; padding-right: 28px; }
            .pos-entry-card .pos-section[aria-label="Details"] { flex: 1 0 auto; display: flex; flex-direction: column; }
            .pos-entry-card .pos-section[aria-label="Details"] .pos-textarea { flex: 1 0 52px; resize: none; }

            .pos-side { position: static !important; top: auto; overflow-y: auto; gap: 16px;
                background: var(--white); border-left: 1px solid var(--border);
                box-shadow: -8px 0 28px rgba(15,23,42,0.06); padding: 20px 22px 22px; }
            .pos-side .pos-method-card { border: none; box-shadow: none; padding: 0; background: transparent; }
            .pos-side .pos-actions-row { margin-top: auto; }
            .pos-save-btn { min-height: 84px; font-size: 1.4rem; border-radius: 14px; }

            /* No helper sentences — the titles say enough on a till. */
            .pos-card-subtitle { display: none; }
            .pos-card-title { margin-bottom: 14px; }
            .pos-card-header-row { margin-bottom: 14px; align-items: center; }
            .pos-card-header-row .pos-card-title { margin-bottom: 0; }

            /* Big touch keys for the amount, like a register keypad. */
            .pos-quick-amounts { grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 12px; margin-bottom: 14px; }
            .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 80px; font-size: 1.55rem; border-radius: 14px; }
            .pos-amount-input-wrap { min-height: 80px; border-radius: 14px; }
            .pos-amount-input-wrap input { font-size: 1.8rem; font-weight: 800; }
            .pos-amount-prefix { font-size: 1.2rem; padding: 0 22px; }
            .pos-textarea { min-height: 52px; }
        }
        .pos-quick-amount-btn, .pos-tier-quick-btn { background: var(--white); border: 1.5px solid var(--border); box-shadow: 0 1px 2px rgba(15,23,42,0.05); }
        .pos-quick-amount-btn:hover, .pos-tier-quick-btn:hover { border-color: rgba(var(--primary-rgb),0.45); }
        @media (min-width: 900px) and (max-height: 860px) {
            .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 64px; font-size: 1.35rem; }
            .pos-amount-input-wrap { min-height: 66px; }
            .pos-save-btn { min-height: 70px; }
            .pos-side { padding: 14px 18px 16px; gap: 12px; }
        }
        /* ================================================================
           Pending payments — same edge-to-edge register look as New donation: one white
           panel filling the screen, filter chips with counts, and one clear row per donor
           with what kind of payment it is, how much is still owed and a "Take payment" cue.
           ================================================================ */
        .pos-pending-title h2 { font-size: 2rem; font-weight: 600; letter-spacing: -0.02em; color: var(--ink, #1F1F24); }
        .pos-pending-stats { display: flex; gap: 10px; }
        .pos-pending-stats[hidden] { display: none; }
        .pos-pending-stats > div { display: flex; flex-direction: column; padding: 8px 16px; border-radius: 12px; background: var(--summary-bg); border: 1px solid var(--summary-border); min-width: 110px; }
        .pos-pending-stats span { font-size: 0.74rem; font-weight: 700; color: var(--summary-label); text-transform: uppercase; letter-spacing: 0.04em; }
        .pos-pending-stats strong { font-size: 1.3rem; font-weight: 800; color: var(--maroon); font-variant-numeric: tabular-nums; line-height: 1.2; }
        .pos-pending-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .pos-pending-chips { display: flex; gap: 8px; flex-wrap: wrap; }
        .pos-chip { display: inline-flex; align-items: center; gap: 7px; min-height: 44px; padding: 0 16px; border-radius: 999px; border: 1.5px solid var(--border); background: var(--white); color: var(--text-primary); font-weight: 700; font-size: 0.9rem; }
        .pos-chip[hidden] { display: none; }
        .pos-chip i { color: var(--maroon); }
        .pos-chip b { min-width: 24px; padding: 1px 7px; border-radius: 999px; background: var(--shade); font-size: 0.78rem; text-align: center; }
        .pos-chip:hover { border-color: rgba(var(--primary-rgb),0.45); }
        .pos-chip.active { background: var(--maroon); border-color: var(--maroon); color: #fff; }
        .pos-chip.active i { color: #fff; }
        .pos-chip.active b { background: rgba(255,255,255,0.2); color: #fff; }

        /* Counter staff's read-only Transactions page (last N days). */
        .pos-recent-table { width: 100%; border-collapse: collapse; font-size: 0.95rem; }
        .pos-recent-table th { text-align: left; font-size: 0.74rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--summary-label); padding: 10px 12px; border-bottom: 1px solid var(--border); }
        .pos-recent-table td { padding: 12px; border-bottom: 1px solid var(--border); vertical-align: middle; }
        .pos-recent-table .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .pos-recent-scroll { overflow-x: auto; }
        .pos-recent-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.78rem; font-weight: 700; }
        .pos-recent-badge.paid { background: #E7F4EC; color: #1F6B3A; }
        .pos-recent-badge.owed { background: #FDF1DC; color: #8A5A0B; }
        .pos-recent-pay { font-weight: 700; color: var(--maroon); text-decoration: none; }
        .pos-recent-empty { padding: 40px 12px; text-align: center; color: var(--text-secondary, #6b6b73); }

        .pp-list { display: flex; flex-direction: column; gap: 10px; container-type: inline-size; }
        .pp-row {
            display: grid; grid-template-columns: 48px minmax(0, 1.4fr) minmax(0, 1fr) minmax(150px, auto) auto;
            align-items: center; gap: 16px; padding: 14px 18px; border-radius: 14px;
            border: 1.5px solid var(--border); background: var(--white);
        }
        .pp-row:hover { border-color: rgba(var(--primary-rgb),0.45); background: rgba(var(--primary-rgb),0.025); }
        .pp-avatar { width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(var(--primary-rgb),0.08); color: var(--maroon); font-weight: 800; font-size: 1.15rem; }
        .pp-who { display: flex; flex-direction: column; min-width: 0; }
        .pp-who strong { font-size: 1.05rem; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pp-who span { font-size: 0.82rem; color: var(--text-secondary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pp-kind { display: flex; flex-direction: column; align-items: flex-start; gap: 5px; min-width: 0; }
        .pp-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 0.78rem; font-weight: 700; white-space: nowrap; }
        .pp-badge-awaiting { background: var(--banner-bg); color: var(--banner-text); border: 1px solid var(--banner-border); }
        .pp-badge-pledge { background: #F5F3FF; color: #5B21B6; border: 1px solid #DDD6FE; }
        .pp-badge-part { background: #EFF6FF; color: #1E40AF; border: 1px solid #BFDBFE; }
        .pp-date { font-size: 0.78rem; color: var(--text-secondary); display: inline-flex; gap: 5px; align-items: center; }
        .pp-owed { display: flex; flex-direction: column; align-items: flex-end; text-align: right; }
        .pp-owed > span { font-size: 0.72rem; font-weight: 700; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.04em; }
        .pp-owed strong { font-size: 1.25rem; font-weight: 800; color: var(--maroon); font-variant-numeric: tabular-nums; white-space: nowrap; }
        .pp-progress { width: 140px; height: 6px; border-radius: 99px; background: var(--shade); overflow: hidden; margin-top: 5px; }
        .pp-progress span { display: block; height: 100%; background: #2563EB; border-radius: 99px; }
        .pp-progress-text { font-size: 0.72rem; color: var(--text-secondary); margin-top: 3px; white-space: nowrap; }
        .pp-go { display: inline-flex; align-items: center; gap: 8px; min-height: 48px; padding: 0 18px; border-radius: 12px; background: var(--maroon); color: #fff; font-weight: 800; font-size: 0.95rem; white-space: nowrap; }
        .pp-row:hover .pp-go { filter: brightness(1.1); }

        @container (max-width: 760px) {
            .pp-row { grid-template-columns: 44px minmax(0, 1fr) auto; grid-template-areas: "av who owed" "av kind owed" "go go go"; gap: 4px 12px; padding: 12px 14px; }
            .pp-avatar { grid-area: av; width: 44px; height: 44px; align-self: start; }
            .pp-who { grid-area: who; }
            .pp-kind { grid-area: kind; flex-direction: row; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
            .pp-owed { grid-area: owed; align-self: start; }
            .pp-progress { width: 100px; }
            .pp-go { grid-area: go; justify-content: center; margin-top: 8px; min-height: 46px; background: rgba(var(--primary-rgb),0.07); color: var(--maroon); }
        }

        .pp-date { white-space: nowrap; }
        @container (max-width: 460px) {
            .pp-row { grid-template-columns: 40px minmax(0, 1fr); grid-template-areas: "av who" "av kind" "av owed" "go go"; }
            .pp-avatar { width: 40px; height: 40px; font-size: 1rem; }
            .pp-owed { flex-direction: row; flex-wrap: wrap; align-items: baseline; gap: 2px 8px; text-align: left; margin-top: 4px; }
            .pp-owed strong { font-size: 1.15rem; }
            .pp-progress { width: 100%; }
        }
        @media (max-width: 480px) {
            .pos-pending-stats strong { font-size: 1.05rem; }
            .pos-pending-stats > div { padding: 6px 12px; min-width: 0; }
        }
        @media (min-width: 900px) {
            body[data-pos-view="pending"] .pos-main { padding: 0; display: flex; flex-direction: column; }
            body[data-pos-view="pending"] .pos-pending-view { max-width: none; flex: 1 0 auto; display: flex; flex-direction: column; }
            body[data-pos-view="pending"] .pos-pending-view .pos-panel { flex: 1 0 auto; border: none; border-radius: 0; box-shadow: none; padding: 22px 28px 28px; }
        }
        @media (max-width: 640px) {
            .pos-pending-stats { width: 100%; }
            .pos-pending-stats > div { flex: 1; }
            .pos-pending-chips { flex-wrap: nowrap; overflow-x: auto; width: 100%; padding-bottom: 2px; }
            .pos-chip { flex-shrink: 0; min-height: 40px; padding: 0 13px; font-size: 0.85rem; }
        }
        /* ================================================================
           Professional counter (Dec 2026): light top bar, a slim rail for New / Pending,
           a soft grey work area with white cards on the left, and a white checkout panel
           on the right — payment methods as a radio list, one full-width action button.
           ================================================================ */
        :root { --work-bg: #F4F4F6; --tile-bg: #F1F1F4; --ink: #1F1F24; --ink-2: #6B6B76; --line: #E6E6EA; }

        /* Top bar */
        .pos-nav { background: #fff; color: var(--ink); box-shadow: none; border-bottom: 1px solid var(--line); min-height: 76px; padding: 10px 24px; }
        .pos-brand-logo { background: transparent; padding: 0; border-radius: 0; width: 48px; height: 48px; }
        .pos-brand-rule { background: var(--line); }
        .pos-nav .pos-nav-rule { display: none; }
        .pos-brand-text h1 { color: var(--ink); font-weight: 700; font-size: 1.3rem; }
        .pos-brand-sub { color: var(--ink-2); font-size: 0.9rem; }
        .pos-nav-tools { gap: 4px; }
        .pos-nav-tool { border: none; background: transparent; color: var(--ink); font-weight: 500; font-size: 1rem; height: 48px; padding: 0 14px; border-radius: 10px; gap: 9px; }
        .pos-nav-tool i { font-size: 1.2rem; color: var(--ink); }
        .pos-nav-tool:hover, .pos-nav-tool[aria-expanded="true"] { background: var(--tile-bg); color: var(--ink); }
        .pos-nav-tool.active { background: rgba(var(--primary-rgb),0.08); color: var(--maroon); }
        .pos-nav-tool.active i { color: var(--maroon); }
        .pos-nav-tool.pos-topbar-btn-setup::after { top: 9px; right: 8px; border-color: #fff; background: #F59E0B; }
        .pos-nav-tool.dropdown-toggle::after { border-top-color: currentColor; }
        .pos-nav-tools > .dropdown:last-child { margin-left: 8px; padding-left: 12px; border-left: 1px solid var(--line); }
        .pos-avatar { width: 40px; height: 40px; border-radius: 50%; background: var(--tile-bg); color: var(--ink); display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.92rem; flex-shrink: 0; }

        /* Shell: rail + work area */
        .pos-shell { flex: 1 0 auto; display: flex; min-height: 0; }
        .pos-shell > .pos-main { flex: 1 1 auto; min-width: 0; }
        .pos-rail { flex: 0 0 116px; display: flex; flex-direction: column; gap: 10px; padding: 18px 14px; background: #fff; border-right: 1px solid var(--line); }
        .pos-rail-btn { position: relative; display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 16px 6px; border: none; border-radius: 14px; background: transparent; color: var(--ink); font-size: 0.95rem; font-weight: 500; }
        .pos-rail-btn i { font-size: 1.7rem; line-height: 1; }
        .pos-rail-btn:hover { background: var(--tile-bg); }
        .pos-rail-btn.active { background: rgba(var(--primary-rgb),0.08); color: var(--maroon); }
        .pos-rail-btn .pos-nav-badge { position: absolute; top: 8px; right: 18px; background: #F2B33D; color: #2B1A00; }

        /* Work area */
        .pos-page-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 4px 0 18px; }
        .pos-page-head h2 { font-family: inherit; font-size: 2rem; font-weight: 600; letter-spacing: -0.02em; color: var(--ink); margin: 0; }
        .pos-page-clear { display: inline-flex; align-items: center; gap: 8px; border: none; background: transparent; color: var(--ink); font-size: 1rem; padding: 8px 10px; border-radius: 10px; }
        .pos-page-clear i { font-size: 1.2rem; }
        .pos-page-clear:hover { background: rgba(0,0,0,0.05); }

        .pos-entry-card { background: transparent !important; border: none !important; box-shadow: none !important; padding: 0 !important; display: flex; flex-direction: column; gap: 16px; }
        .pos-entry-card .pos-section { background: #fff; border: 1px solid var(--line) !important; border-radius: 16px; padding: 22px 26px 24px; box-shadow: 0 1px 2px rgba(0,0,0,0.03); }
        .pos-card-title { font-size: 1.4rem; font-weight: 600; color: var(--ink); letter-spacing: -0.01em; margin-bottom: 18px; }
        .pos-card-subtitle { display: none; }
        .pos-card-header-row { align-items: center; margin-bottom: 18px; }
        .pos-card-header-row .pos-card-title { margin-bottom: 0; }

        /* Labels above plain inputs */
        .pos-field-box { display: block; border: none; padding: 0; min-height: 0; background: transparent; box-shadow: none !important; }
        .pos-field-icon { display: none; }
        .pos-field-stack { gap: 7px; }
        .pos-field-inline-label { font-size: 1rem; font-weight: 500; color: var(--ink); }
        .pos-field-inline-input { height: 54px; padding: 0 18px; border: 1px solid #D9D9DF; border-radius: 10px; background: #FBFBFC; font-weight: 500; font-size: 1.05rem; }
        .pos-field-inline-input:focus { border-color: var(--maroon); background: #fff; box-shadow: 0 0 0 3px rgba(var(--primary-rgb),0.12); }
        .pos-row { gap: 18px 28px; margin-bottom: 16px; }

        /* Anonymous switch */
        .pos-switch { gap: 14px; font-size: 1rem; font-weight: 500; color: var(--ink); }
        .pos-switch input { appearance: none; -webkit-appearance: none; width: 56px; height: 32px; border-radius: 99px; background: #E2E2E7; position: relative; cursor: pointer; transition: background .15s; margin: 0; }
        .pos-switch input::before { content: ''; position: absolute; top: 3px; left: 3px; width: 26px; height: 26px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.25); transition: transform .15s; }
        .pos-switch input:checked { background: var(--maroon); }
        .pos-switch input:checked::before { transform: translateX(24px); }
        .pos-anon-row { border-top: none; padding-top: 0; margin-top: 4px; }
        .pos-anon-row:not(:has(> :not([hidden]))) { display: none; }

        /* Amount tiles: 3 across, the chosen one filled */
        .pos-tier-pill { background: #fff; border: 1px solid #D9D9DF; color: var(--ink); font-weight: 500; }
        .pos-tier-pill.active { background: var(--maroon); border-color: var(--maroon); color: #fff; box-shadow: none; }
        .pos-quick-amounts { grid-template-columns: repeat(3, minmax(0, 1fr)) !important; gap: 12px; margin-bottom: 0; }
        .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 92px; border: none !important; border-radius: 12px; background: var(--tile-bg) !important; box-shadow: none !important; color: var(--ink); font-size: 1.8rem; font-weight: 600; }
        .pos-quick-amount-btn:hover, .pos-tier-quick-btn:hover { background: #E8E8EC !important; }
        .pos-quick-amount-btn.active, .pos-tier-quick-btn.active { background: var(--maroon) !important; color: #fff !important; border: none !important; }
        .pos-quick-custom { display: inline-flex; align-items: center; justify-content: center; gap: 12px; font-size: 1.35rem; font-weight: 500; }
        .pos-quick-custom i { font-size: 1.5rem; }
        #posSimpleAmountWrap > .pos-amount-input-wrap { display: none; margin-top: 12px; }
        #posSimpleAmountWrap.custom-open > .pos-amount-input-wrap { display: flex; }
        .pos-amount-input-wrap { border: 1px solid #D9D9DF; border-radius: 12px; }
        .pos-amount-input-wrap:focus-within { border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(var(--primary-rgb),0.12); }
        .pos-amount-prefix { background: var(--tile-bg); border-right: 1px solid #D9D9DF; color: var(--ink-2); }

        /* Add a note */
        .pos-entry-card .pos-note-section { padding: 0; }
        .pos-note-toggle { width: 100%; display: flex; align-items: center; gap: 16px; padding: 20px 26px; border: none; background: transparent; color: var(--ink); font-size: 1.1rem; font-weight: 500; text-align: left; border-radius: 16px; }
        .pos-note-toggle > i:first-child { font-size: 1.35rem; color: var(--ink-2); }
        .pos-note-plus { margin-left: auto; font-size: 1.3rem; transition: transform .15s; }
        .pos-note-section.open .pos-note-plus { transform: rotate(45deg); }
        .pos-note-section .pos-textarea { display: none; margin: 0 26px 22px; width: calc(100% - 52px); border: 1px solid #D9D9DF; border-radius: 10px; background: #FBFBFC; }
        .pos-note-section.open .pos-textarea { display: block; }
        .pos-note-section .pos-textarea:focus { border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(var(--primary-rgb),0.12); background: #fff; }

        /* Checkout panel */
        .pos-summary-card { background: transparent; border: none; box-shadow: none; padding: 6px 0 22px; border-bottom: 1px solid var(--line); border-radius: 0; }
        .pos-summary-label { font-size: 1.4rem; font-weight: 500; color: var(--ink); text-transform: none; letter-spacing: 0; }
        .pos-summary-total-center { text-align: left; margin: 10px 0 16px; }
        .pos-summary-total-value { font-size: clamp(2.6rem, 4.4vw, 4rem); font-weight: 700; color: var(--maroon); letter-spacing: -0.03em; }
        .pos-summary-total-value small { font-size: 0.4em; font-weight: 500; color: var(--ink-2); letter-spacing: 0; margin-left: 4px; }
        .pos-summary-rows { grid-template-columns: auto minmax(0, 1fr); gap: 12px 16px; font-size: 1.05rem; margin: 0; }
        .pos-summary-rows dt { color: var(--ink); font-weight: 400; }
        .pos-summary-rows dd { text-align: right; color: var(--ink); font-weight: 500; }
        .pos-summary-rows dd.is-empty { color: var(--ink-2); font-weight: 400; }

        .pos-side .pos-method-card .pos-card-title { font-size: 1.4rem; font-weight: 500; margin-bottom: 16px; }
        .pos-side .pos-method-card { border: none; box-shadow: none; padding: 0; background: transparent; }
        .pos-method-row { grid-template-columns: minmax(0, 1fr) !important; gap: 10px; }
        .pos-method-btn, .pos-method-btn.active { min-height: 64px; padding: 0 18px !important; gap: 16px; border-radius: 12px; border: 1px solid var(--line) !important; background: #fff; color: var(--ink); box-shadow: none !important; }
        .pos-method-btn .pos-method-icon-badge { width: auto; height: auto; background: transparent !important; }
        .pos-method-btn .pos-method-icon-badge i { font-size: 1.6rem; color: var(--ink) !important; font-weight: 400; }
        .pos-method-text { flex-direction: row; align-items: center; gap: 12px; }
        .pos-method-name { font-size: 1.15rem; font-weight: 500; }
        .pos-method-sub { display: none !important; }
        .pos-method-btn.disabled .pos-method-sub { display: inline-block !important; margin: 0; padding: 3px 10px; border-radius: 8px; background: #E6E6EA; color: var(--ink-2); font-size: 0.85rem; font-weight: 500; }
        .pos-method-btn.disabled { background: #F6F6F8 !important; color: #9A9AA3 !important; }
        .pos-method-btn.disabled .pos-method-icon-badge i { color: #A8A8B0 !important; }
        .pos-method-btn.pos-method-pledge:not(.active) { border-style: solid; }
        .pos-method-btn.active { background: rgba(var(--primary-rgb),0.07) !important; border-color: transparent !important; color: var(--maroon); }
        .pos-method-btn.active .pos-method-icon-badge i { color: var(--maroon) !important; }
        .pos-method-btn::after, .pos-method-btn.active::after {
            content: '' !important; display: block !important; position: static !important; margin-left: auto; flex-shrink: 0;
            width: 28px; height: 28px; border-radius: 50%; border: 2px solid #C9C9D0; background: #fff; transform: none !important;
        }
        .pos-method-btn.active::after {
            border-color: var(--maroon); background: var(--maroon) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='white'%3E%3Cpath d='M12.7 4.3a1 1 0 0 1 0 1.4l-5.5 5.5a1 1 0 0 1-1.4 0L3.3 8.7a1 1 0 1 1 1.4-1.4l1.8 1.8 4.8-4.8a1 1 0 0 1 1.4 0z'/%3E%3C/svg%3E") center / 16px no-repeat;
        }
        .pos-method-btn.disabled::after { background: transparent; }

        .pos-method-note { display: block; background: transparent !important; border: none !important; padding: 0 2px; color: var(--ink-2) !important; font-size: 1rem; }
        .pos-method-note[hidden] { display: none; }
        .pos-method-note > i { display: none; }
        .pos-method-note strong, .pos-method-note span { display: inline; font-size: 1rem; font-weight: 400; opacity: 1; }
        .pos-method-note strong { color: var(--ink); font-weight: 500; }
        .pos-method-note strong::after { content: '. '; }

        .pos-save-btn { justify-content: space-between; min-height: 72px; padding: 0 28px; border-radius: 12px; font-size: 1.35rem; font-weight: 500; background: var(--maroon); box-shadow: none; }
        .pos-save-btn > i { display: none; }
        .pos-save-btn::after { content: '\F138'; font-family: 'bootstrap-icons'; font-size: 1.5rem; }
        .pos-save-btn:hover { filter: brightness(1.08); }

        @media (min-width: 900px) {
            body[data-pos-view="entry"] .pos-footer-bar, body[data-pos-view="pending"] .pos-footer-bar { display: none; }
            body[data-pos-view="entry"] .pos-shell { flex: 1 1 auto; min-height: 0; }
            body[data-pos-view="pending"] .pos-pending-view .pos-panel { background: var(--work-bg); padding: 26px 34px 30px; }
            .pos-col-left { background: var(--work-bg); padding: 26px 34px 30px; }
            .pos-entry-card { min-height: 0; }
            .pos-side { padding: 30px 30px 26px; gap: 22px; box-shadow: none; }
            .pos-grid { grid-template-columns: minmax(0, 1fr) clamp(400px, 36vw, 580px) !important; }
        }
        @media (min-width: 900px) and (max-height: 860px) {
            .pos-page-head { margin-bottom: 12px; }
            .pos-page-head h2 { font-size: 1.6rem; }
            .pos-card-title { font-size: 1.2rem; margin-bottom: 12px; }
            .pos-entry-card { gap: 12px; }
            .pos-entry-card .pos-section { padding: 16px 20px 18px; }
            .pos-field-inline-input { height: 46px; }
            .pos-row { margin-bottom: 10px; gap: 12px 20px; }
            .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 66px; font-size: 1.45rem; }
            .pos-note-toggle { padding: 14px 20px; }
            .pos-entry-card .pos-note-section { padding: 0; }
            .pos-summary-total-value { font-size: 2.8rem; }
            .pos-summary-card { padding-bottom: 14px; }
            .pos-summary-total-center { margin: 4px 0 10px; }
            .pos-summary-rows { gap: 6px 16px; }
            .pos-side .pos-method-card .pos-card-title { margin-bottom: 10px; }
            .pos-method-btn, .pos-method-btn.active { min-height: 52px; }
            .pos-side { padding: 20px 24px; gap: 14px; }
            .pos-save-btn { min-height: 62px; }
        }

        /* Tablet portrait / phones: rail becomes a tab strip under the bar */
        @media (max-width: 899px) {
            .pos-shell { flex-direction: column; }
            .pos-rail { flex: 0 0 auto; flex-direction: row; padding: 8px 12px; gap: 8px; border-right: none; border-bottom: 1px solid var(--line); }
            .pos-rail-btn { flex: 1 1 0; flex-direction: row; justify-content: center; padding: 10px; gap: 8px; font-weight: 600; }
            .pos-rail-btn i { font-size: 1.2rem; }
            .pos-rail-btn .pos-nav-badge { position: static; }
            .pos-main { background: var(--work-bg); }
            .pos-page-head h2 { font-size: 1.5rem; }
            .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 70px; font-size: 1.4rem; }
            .pos-side { background: #fff; border-radius: 16px; border: 1px solid var(--line); padding: 18px; }
            .pos-nav { padding: 8px 12px; min-height: 0; }
            .pos-nav-tools > .dropdown:last-child { margin-left: 0; padding-left: 0; border-left: none; }
            .pos-nav-tool { width: auto; padding: 0 8px; }
        }
        @media (max-width: 480px) {
            .pos-entry-card .pos-section { padding: 16px; }
            .pos-note-toggle { padding: 16px; }
            .pos-note-section .pos-textarea { margin: 0 16px 16px; width: calc(100% - 32px); }
            .pos-entry-card .pos-note-section { padding: 0; }
            .pos-card-title { font-size: 1.2rem; }
            .pos-quick-amounts { gap: 8px; }
            .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 60px; font-size: 1.2rem; }
            .pos-quick-custom { font-size: 1.05rem; gap: 6px; }
            .pos-summary-total-value { font-size: 2.4rem; }
            .pos-save-btn { font-size: 1.15rem; min-height: 60px; padding: 0 20px; }
        }
        /* Total pledged: one compact row under the amount tiles, not a second big keypad field. */
        .pos-pledge-amount-wrap { display: flex; align-items: center; gap: 16px; margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--line); }
        .pos-pledge-amount-wrap[hidden] { display: none; }
        .pos-pledge-amount-label { flex: 1 1 auto; min-width: 0; margin: 0; display: flex; flex-direction: column; gap: 2px; }
        .pos-pledge-amount-title { display: inline-flex; align-items: center; gap: 8px; font-size: 1rem; font-weight: 500; color: var(--ink); }
        .pos-pledge-amount-title i { color: var(--ink-2); }
        .pos-pledge-amount-hint { font-size: 0.85rem; font-weight: 400; color: var(--ink-2); }
        .pos-amount-input-wrap.pos-pledge-input-wrap { flex: 0 0 220px; min-height: 48px !important; border-radius: 10px; }
        .pos-pledge-input-wrap .pos-amount-prefix { font-size: 0.95rem; padding: 0 12px; }
        .pos-pledge-input-wrap input { font-size: 1.2rem !important; font-weight: 600 !important; }
        .pos-summary-rows dd.pos-summary-pledge small { margin-left: 6px; font-size: 0.85em; font-weight: 400; color: var(--ink-2); }
        @media (max-width: 560px) {
            .pos-pledge-amount-wrap { flex-direction: column; align-items: stretch; gap: 8px; }
            .pos-amount-input-wrap.pos-pledge-input-wrap { flex-basis: auto; }
        }

        /* Short laptop screens (e.g. 1366×768, or 1536×864 at 125% scaling): one more step
           tighter so the whole entry — pledge row included — and the button fit without scrolling. */
        @media (min-width: 900px) and (max-height: 900px) {
            .pos-nav { min-height: 60px; padding: 6px 20px; }
            .pos-brand-logo { width: 40px; height: 40px; }
            .pos-nav-tool { height: 42px; }
            .pos-avatar { width: 34px; height: 34px; }
            .pos-rail { flex-basis: 96px; padding: 12px 10px; }
            .pos-rail-btn { padding: 10px 4px; }
            .pos-rail-btn i { font-size: 1.45rem; }
            .pos-col-left { padding: 14px 26px 18px; }
            .pos-page-head { margin: 0 0 10px; }
            .pos-page-head h2 { font-size: 1.4rem; }
            .pos-entry-card { gap: 10px; }
            .pos-entry-card .pos-section { padding: 12px 18px 14px; }
            .pos-card-title { font-size: 1.1rem; margin-bottom: 8px; }
            .pos-card-header-row { margin-bottom: 10px; }
            .pos-field-stack { gap: 4px; }
            .pos-field-inline-label { font-size: 0.92rem; }
            .pos-field-inline-input { height: 42px; font-size: 1rem; }
            .pos-row { margin-bottom: 8px; gap: 8px 18px; }
            .pos-switch input { width: 48px; height: 28px; }
            .pos-switch input::before { width: 22px; height: 22px; }
            .pos-switch input:checked::before { transform: translateX(20px); }
            .pos-quick-amounts { gap: 10px; }
            .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 54px; font-size: 1.3rem; }
            .pos-quick-custom { font-size: 1.1rem; }
            .pos-amount-input-wrap { min-height: 54px; }
            .pos-amount-input-wrap input { font-size: 1.4rem; }
            .pos-pledge-amount-wrap { margin-top: 10px; padding-top: 10px; }
            .pos-amount-input-wrap.pos-pledge-input-wrap { min-height: 42px !important; }
            .pos-note-toggle { padding: 11px 18px; font-size: 1rem; }
            .pos-side { padding: 14px 20px 16px; gap: 10px; }
            .pos-summary-label, .pos-side .pos-method-card .pos-card-title { font-size: 1.15rem; }
            .pos-summary-total-value { font-size: 2.3rem; }
            .pos-summary-total-center { margin: 2px 0 6px; }
            .pos-summary-card { padding-bottom: 10px; }
            .pos-summary-rows { gap: 3px 16px; font-size: 0.95rem; }
            .pos-side .pos-method-card .pos-card-title { margin-bottom: 8px; }
            .pos-method-row { gap: 7px; }
            .pos-method-btn, .pos-method-btn.active { min-height: 44px; }
            .pos-method-btn .pos-method-icon-badge i { font-size: 1.3rem; }
            .pos-method-name { font-size: 1.02rem; }
            .pos-method-btn::after, .pos-method-btn.active::after { width: 24px; height: 24px; }
            .pos-method-note, .pos-method-note strong, .pos-method-note span { font-size: 0.9rem; }
            .pos-save-btn { min-height: 56px; font-size: 1.2rem; }
        }
        /* Wide but short (1366×768-class laptops): name, mobile and email share one row,
           and the checkout list tightens a notch more. */
        @media (min-width: 1200px) and (max-height: 900px) {
            .pos-section[aria-label="Donor details"] { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); column-gap: 18px; }
            .pos-section[aria-label="Donor details"] > :not(.pos-row) { grid-column: 1 / -1; }
            .pos-section[aria-label="Donor details"] > .pos-row { margin-bottom: 4px; }
        }
        @media (min-width: 900px) and (max-height: 700px) {
            .pos-col-left { padding-top: 10px; padding-bottom: 12px; }
            .pos-page-head { margin-bottom: 6px; }
            .pos-page-head h2 { font-size: 1.25rem; }
            .pos-page-clear { padding: 4px 8px; }
            .pos-quick-amount-btn, .pos-tier-quick-btn { min-height: 50px; }
            .pos-summary-total-value { font-size: 2rem; }
            .pos-method-row { gap: 6px; }
            .pos-method-btn, .pos-method-btn.active { min-height: 40px; }
            .pos-side { gap: 8px; padding-top: 10px; }
            .pos-save-btn { min-height: 52px; }
            .pos-edit-banner { padding: 7px 24px; }
        }
        /* Rail foot: Till and the card terminal (with a ready / not-set-up dot). */
        .pos-rail-tools { margin-top: auto; display: flex; flex-direction: column; gap: 10px; padding-top: 12px; border-top: 1px solid var(--line); }
        .pos-rail-terminal-icon { position: relative; display: inline-flex; }
        .pos-rail-dot { position: absolute; top: -2px; right: -6px; width: 11px; height: 11px; border-radius: 50%; background: #22A06B; border: 2px solid #fff; }
        .pos-rail-terminal.pos-topbar-btn-setup .pos-rail-dot { background: #F59E0B; }
        .pos-rail-terminal.pos-topbar-btn-setup::after { display: none; }
        .pos-rail-terminal-name { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.74rem; color: var(--ink-2); margin-top: -3px; }
        .pos-rail-terminal.pos-topbar-btn-setup .pos-rail-terminal-name { color: #B45309; }
        .pos-menu-section { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.04em; }
        .pos-menu-current { display: flex; align-items: center; gap: 8px; font-weight: 600; color: var(--maroon); }
        .pos-phone-only { display: none; }
        .pos-nav .dropdown-menu { min-width: 240px; padding: 6px; border-radius: 12px; border-color: var(--line); box-shadow: 0 10px 30px rgba(15,23,42,0.12); }
        .pos-nav .dropdown-item, .pos-menu-current { display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-radius: 8px; }
        .pos-nav .dropdown-item i, .pos-menu-current i { width: 18px; text-align: center; font-size: 1.05rem; flex-shrink: 0; }
        @media (min-width: 900px) and (max-height: 900px) {
            .pos-rail-tools { gap: 6px; padding-top: 8px; }
        }
        @media (max-width: 899px) {
            .pos-rail-tools { display: none; }
            .pos-nav .pos-phone-only { display: list-item; list-style: none; }
        }
        /* ================================================================
           Frame colours: a deep brand top bar, a soft brand-tinted sidebar, the neutral grey
           work area and the white checkout — four clearly different planes.
           ================================================================ */
        :root { --rail-bg: #F5E9E7; --rail-line: #E8D5D2; --rail-hover: #EDDCD9; }
        body.pos-theme-navy { --rail-bg: #E9EFF8; --rail-line: #D3DDEC; --rail-hover: #DDE6F3; }

        .pos-nav { background: var(--nav-bg); color: #fff; border-bottom: none; box-shadow: 0 1px 0 rgba(0,0,0,0.12), 0 4px 14px rgba(15,23,42,0.10); position: relative; z-index: 30; }
        .pos-brand { gap: 14px; }
        .pos-brand-logo { width: 46px; height: 46px; padding: 4px; border-radius: 12px; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.18); }
        .pos-brand-text h1 { color: #fff; }
        .pos-brand-sub { color: rgba(255,255,255,0.72); }
        .pos-nav .pos-nav-tool { color: #fff; }
        .pos-nav .pos-nav-tool i { color: #fff; }
        .pos-nav .pos-nav-tool:hover, .pos-nav .pos-nav-tool[aria-expanded="true"] { background: rgba(255,255,255,0.12); color: #fff; }
        .pos-nav-tools > .dropdown:last-child { border-left: none; padding-left: 0; margin-left: 0; }
        .pos-nav .pos-avatar { background: rgba(255,255,255,0.16); color: #fff; box-shadow: inset 0 0 0 1px rgba(255,255,255,0.25); }
        .pos-nav .dropdown-menu { color: var(--ink); }

        .pos-rail { background: var(--rail-bg); border-right: 1px solid var(--rail-line); }
        .pos-rail-btn { color: var(--ink); }
        .pos-rail-btn:hover { background: var(--rail-hover); }
        .pos-rail-btn.active, .pos-rail-btn.active:hover { background: var(--maroon); color: #fff; box-shadow: 0 4px 12px rgba(var(--primary-rgb),0.28); }
        .pos-rail-btn.active i { color: #fff; }
        .pos-rail-tools { border-top-color: var(--rail-line); }
        .pos-rail-dot { border-color: var(--rail-bg); }
        .pos-rail-btn.active .pos-rail-terminal-name { color: rgba(255,255,255,0.8); }

        /* The frame always stays put (desktop / tablet landscape): top bar, sidebar and footer
           are fixed in place on every view; only the work area scrolls. */
        @media (min-width: 900px) {
            body { height: 100vh; height: 100dvh; min-height: 0; overflow: hidden; }
            .pos-shell { flex: 1 1 auto !important; min-height: 0; }
            .pos-rail { overflow-y: auto; }
            .pos-shell > .pos-main { min-height: 0; overflow-y: auto; }
            body[data-pos-view="entry"] .pos-shell > .pos-main { overflow: hidden; }
            body[data-pos-view="entry"] .pos-footer-bar, body[data-pos-view="pending"] .pos-footer-bar { display: block; }
            .pos-footer-bar { flex-shrink: 0; box-shadow: none; border-top: 1px solid var(--line); }
            .pos-footer, body[data-pos-view="entry"] .pos-footer { padding: 6px 24px; min-height: 34px; }
            .pos-footer-powered-sub { display: none; }
            .pos-footer-right { display: flex; align-items: baseline; gap: 10px; }
            .pos-footer-date { font-size: 0.8rem; }
        }
        /* Phones / tablet portrait: the New / Pending strip sticks under the top of the screen. */
        @media (max-width: 899px) {
            .pos-rail { position: sticky; top: 0; z-index: 25; }
        }
        /* ================================================================
           Frame v2: a dark neutral sidebar carrying the temple logo, and a slim white top
           bar — so the brand colour is left to the buttons and selections alone.
           ================================================================ */
        :root { --rail-dark: #221B1D; --rail-ink: rgba(255,255,255,0.72); --rail-sel: rgba(255,255,255,0.10); --rail-mark: #E9C46A; }
        body.pos-theme-navy { --rail-dark: #0F1F3D; --rail-mark: #93C5FD; }

        .pos-nav { background: #fff; color: var(--ink); min-height: 56px; padding: 6px 22px; border-bottom: 1px solid var(--line); box-shadow: none; }
        .pos-brand-text { flex-direction: row; align-items: baseline; gap: 10px; }
        .pos-brand-text h1 { color: var(--ink); font-size: 1.1rem; font-weight: 700; }
        .pos-brand-sub { color: var(--ink-2); font-size: 0.85rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pos-brand-sub::before { content: '·'; margin-right: 10px; color: #B9B9C2; }
        .pos-nav .pos-nav-tool { color: var(--ink); height: 42px; }
        .pos-nav .pos-nav-tool i { color: var(--ink); }
        .pos-nav .pos-nav-tool:hover, .pos-nav .pos-nav-tool[aria-expanded="true"] { background: var(--tile-bg); color: var(--ink); }
        .pos-nav .pos-avatar { width: 34px; height: 34px; background: rgba(var(--primary-rgb),0.10); color: var(--maroon); box-shadow: none; font-size: 0.82rem; }

        .pos-rail { background: var(--rail-dark); border-right: none; }
        .pos-rail-btn { color: var(--rail-ink); }
        .pos-rail-btn i { color: inherit; }
        .pos-rail-btn:hover { background: rgba(255,255,255,0.06); color: #fff; }
        .pos-rail-btn.active, .pos-rail-btn.active:hover { background: var(--rail-sel); color: #fff; box-shadow: inset 3px 0 0 var(--rail-mark); }
        .pos-rail-tools { border-top-color: rgba(255,255,255,0.10); }
        .pos-rail-dot { border-color: var(--rail-dark); }
        .pos-rail-terminal-name { color: rgba(255,255,255,0.55); }
        .pos-rail-terminal.pos-topbar-btn-setup .pos-rail-terminal-name { color: #FBBF24; }
        .pos-rail-btn .pos-nav-badge { box-shadow: 0 0 0 2px var(--rail-dark); }

        /* The sidebar's dark column runs up through the top bar; the logo sits in that corner. */
        @media (min-width: 900px) {
            .pos-nav { --rail-w: 116px; padding-left: 0; border-bottom: none; box-shadow: none;
                background: linear-gradient(90deg, var(--rail-dark) 0 var(--rail-w), transparent var(--rail-w)), linear-gradient(0deg, var(--line) 0 1px, #fff 1px); }
            .pos-brand { gap: 20px; }
            .pos-nav .pos-brand-logo { width: 44px; height: 44px; margin: 0 calc((var(--rail-w) - 44px) / 2); padding: 4px; border-radius: 11px; background: #fff; box-shadow: none; }
            .pos-rail { padding-top: 14px; }
        }
        @media (min-width: 900px) and (max-height: 900px) {
            .pos-nav { --rail-w: 96px; min-height: 50px; padding-top: 3px; padding-bottom: 3px; }
            .pos-nav .pos-brand-logo { width: 40px; height: 40px; margin: 0 calc((var(--rail-w) - 40px) / 2); }
        }
        @media (max-width: 899px) {
            .pos-nav .pos-brand-logo { width: 38px; height: 38px; padding: 3px; border-radius: 10px; background: #fff; box-shadow: 0 0 0 1px var(--line); }
            .pos-brand-text { flex-direction: column; align-items: flex-start; gap: 0; }
            .pos-brand-sub::before { display: none; }
            .pos-rail-btn.active, .pos-rail-btn.active:hover { box-shadow: inset 0 -3px 0 var(--rail-mark); }
        }
        /* ================================================================
           Frame v3: soft maroon (or soft blue) sidebar with the selected item filled in the
           brand colour, a collapsible icons-only mode, and a proper user badge.
           ================================================================ */
        :root { --rail-dark: #F5E9E7; }
        body.pos-theme-navy { --rail-dark: #E9EFF8; }
        .pos-rail { background: var(--rail-dark); border-right: 1px solid var(--rail-line); transition: flex-basis .18s ease; }
        .pos-rail-btn { color: var(--ink); }
        .pos-rail-btn:hover { background: var(--rail-hover); color: var(--ink); }
        .pos-rail-btn.active, .pos-rail-btn.active:hover { background: var(--maroon); color: #fff; box-shadow: 0 4px 12px rgba(var(--primary-rgb),0.25); }
        .pos-rail-tools { border-top-color: var(--rail-line); }
        .pos-rail-terminal-name { color: var(--ink-2); }
        .pos-rail-terminal.pos-topbar-btn-setup .pos-rail-terminal-name { color: #B45309; }
        .pos-rail-btn.active .pos-rail-terminal-name { color: rgba(255,255,255,0.8); }
        .pos-rail-btn .pos-nav-badge { box-shadow: 0 0 0 2px var(--rail-dark); }

        .pos-rail-collapse { display: flex; align-items: center; justify-content: center; gap: 8px; height: 38px; border: none; border-radius: 10px; background: transparent; color: var(--ink-2); font-size: 0.82rem; font-weight: 500; }
        .pos-rail-collapse:hover { background: var(--rail-hover); color: var(--ink); }
        .pos-rail-collapse i { font-size: 1rem; transition: transform .18s ease; }

        @media (min-width: 900px) {
            .pos-nav { background: linear-gradient(90deg, var(--rail-dark) 0 calc(var(--rail-w) - 1px), var(--rail-line) calc(var(--rail-w) - 1px) var(--rail-w), transparent var(--rail-w)), linear-gradient(0deg, var(--line) 0 1px, #fff 1px); }
            /* Icons only */
            body.pos-rail-collapsed .pos-nav { --rail-w: 72px; }
            body.pos-rail-collapsed .pos-nav .pos-brand-logo { width: 40px; height: 40px; margin: 0 16px; }
            body.pos-rail-collapsed .pos-rail { flex-basis: 72px; padding-left: 8px; padding-right: 8px; }
            body.pos-rail-collapsed .pos-rail-btn { padding: 12px 0; }
            body.pos-rail-collapsed .pos-rail-btn > span:not(.pos-nav-badge):not(.pos-rail-terminal-icon),
            body.pos-rail-collapsed .pos-rail-terminal-name,
            body.pos-rail-collapsed .pos-rail-collapse span { display: none; }
            body.pos-rail-collapsed .pos-rail-btn .pos-nav-badge { top: 4px; right: 6px; }
            body.pos-rail-collapsed .pos-rail-collapse i { transform: rotate(180deg); }
        }
        @media (max-width: 899px) {
            .pos-rail-collapse { display: none; }
            .pos-rail-btn.active, .pos-rail-btn.active:hover { box-shadow: none; }
        }

        /* User badge: initials, full name and role, chevron */
        .pos-nav .pos-user-btn { height: auto; min-height: 44px; padding: 4px 10px 4px 5px; gap: 10px; border-radius: 12px; }
        .pos-nav .pos-user-btn::after { display: none; }
        .pos-nav .pos-user-btn .pos-avatar { width: 36px; height: 36px; background: var(--maroon); color: #fff; font-size: 0.8rem; font-weight: 600; letter-spacing: 0.02em; }
        .pos-user-text { display: flex; flex-direction: column; align-items: flex-start; line-height: 1.2; min-width: 0; }
        .pos-user-name { font-size: 0.92rem; font-weight: 600; color: var(--ink); white-space: nowrap; max-width: 200px; overflow: hidden; text-overflow: ellipsis; }
        .pos-user-role { font-size: 0.75rem; color: var(--ink-2); font-weight: 400; }
        .pos-nav .pos-user-btn .pos-user-caret { font-size: 0.8rem; color: var(--ink-2); margin-left: 2px; }
        @media (max-width: 899px) {
            .pos-user-text, .pos-nav .pos-user-btn .pos-user-caret { display: none; }
            .pos-nav .pos-user-btn { padding: 4px; }
        }
        /* ================================================================
           Frame v4 — temple palette: a sandalwood sidebar running the full height of the
           screen (logo at its top), a warm off-white work area, and kumkum maroon for the
           buttons and the selected item. Slim (icons only) by default.
           ================================================================ */
        :root { --rail-dark: #F6EFE3; --rail-line: #E6DAC6; --rail-hover: #EEE3D0; --rail-icon: #5C4A3D; --work-bg: #F7F5F1; }
        body.pos-theme-navy { --rail-dark: #EEF2F7; --rail-line: #DAE2ED; --rail-hover: #E2E8F1; --rail-icon: #334155; --work-bg: #F4F5F8; }
        .pos-rail { background: var(--rail-dark); border-right: 1px solid var(--rail-line); }
        .pos-rail-btn { color: var(--rail-icon); }
        .pos-rail-btn:hover { background: var(--rail-hover); color: var(--ink); }
        .pos-rail-btn.active, .pos-rail-btn.active:hover { background: var(--maroon); color: #fff; box-shadow: 0 3px 10px rgba(var(--primary-rgb),0.22); }
        .pos-rail-collapse { color: var(--rail-icon); }
        .pos-rail-logo { display: none; }

        @media (min-width: 900px) {
            body { --rail-w: 116px; padding-left: var(--rail-w); }
            body.pos-rail-collapsed { --rail-w: 72px; }
            .pos-rail, body.pos-rail-collapsed .pos-rail {
                position: fixed; top: 0; bottom: 0; left: 0; z-index: 35; width: var(--rail-w); flex: none;
                overflow-x: hidden; overflow-y: auto; padding: 0 10px 12px;
            }
            body.pos-rail-collapsed .pos-rail { padding-left: 8px; padding-right: 8px; }
            #ssvk-test-banner ~ .pos-shell .pos-rail { top: 28px; }
            .pos-rail-logo { display: flex; align-items: center; justify-content: center; height: 56px; flex-shrink: 0; margin: 0 -10px 8px; border-bottom: 1px solid var(--rail-line); }
            body.pos-rail-collapsed .pos-rail-logo { margin: 0 -8px 8px; }
            .pos-rail-logo img { height: 44px; width: auto; max-width: 100%; object-fit: contain; filter: drop-shadow(0 1px 1px rgba(92,74,61,0.18)); }

            /* Top bar: plain white now that the sidebar carries the logo. */
            .pos-nav { background: #fff !important; padding-left: 24px; box-shadow: inset 0 -1px 0 var(--line); }
            .pos-nav .pos-brand-logo { display: none; }

            /* Footer sits beside the sidebar, aligned with the work area. */
            .pos-footer-bar { background: #fff; border-top: 1px solid var(--line); }
            .pos-footer, body[data-pos-view="entry"] .pos-footer { padding: 5px 24px; min-height: 30px; }
            .pos-footer-powered-top { font-size: 0.72rem; }
            .pos-footer-powered-top img { height: 14px; }
            .pos-footer-date { font-size: 0.76rem; font-weight: 600; }
            .pos-footer-time { font-size: 0.74rem; }
        }
        @media (min-width: 900px) and (max-height: 900px) {
            body { --rail-w: 96px; }
            body.pos-rail-collapsed { --rail-w: 72px; }
            .pos-rail-logo { height: 50px; }
            .pos-rail-logo img { height: 38px; }
        }
        /* ================================================================
           Frame v5: fewer lines — the sidebar, footer and work area meet without borders,
           the sidebar is a deeper sandalwood, and corners are tighter throughout.
           ================================================================ */
        :root { --rail-dark: #EBDDC5; --rail-hover: #E2D1B4; --rail-icon: #4A3828; }
        body.pos-theme-navy { --rail-dark: #E1E8F1; --rail-hover: #D5DEEA; --rail-icon: #273449; }
        .pos-rail, body.pos-rail-collapsed .pos-rail { border-right: none; }
        .pos-rail-tools { border-top: none; }
        @media (min-width: 900px) {
            .pos-rail-logo, body.pos-rail-collapsed .pos-rail-logo { border-bottom: none; }
            .pos-nav { box-shadow: 0 1px 0 rgba(31,31,36,0.05); }
            .pos-footer-bar { background: var(--work-bg); border-top: none; }
            .pos-side { border-left: none; }
        }

        /* Tighter corners */
        .pos-entry-card .pos-section, .pos-note-toggle { border-radius: 10px; }
        .pos-quick-amount-btn, .pos-tier-quick-btn, .pos-amount-input-wrap,
        .pos-method-btn, .pos-method-btn.active, .pos-save-btn, .pos-rail-btn, .pos-rail-collapse,
        .pp-row, .pos-pending-stats > div { border-radius: 8px; }
        .pos-field-inline-input, .pos-note-section .pos-textarea, .pos-search input, .pos-icon-btn,
        .pos-amount-input-wrap.pos-pledge-input-wrap { border-radius: 6px; }
        .pos-chip { border-radius: 8px; }
        .pos-chip b { border-radius: 6px; }
        @media (max-width: 899px) { .pos-side { border-radius: 10px; } }
        /* ================================================================
           Amount and payment method side by side in the entry column; the checkout panel
           is just the summary and the button.
           ================================================================ */
        .pos-pay-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(330px, 1fr)); gap: 16px; align-items: stretch; }
        .pos-pay-row > .pos-section { min-width: 0; }
        .pos-entry-card .pos-method-section { display: flex; flex-direction: column; }
        .pos-method-section .pos-card-title { font-size: 1.4rem; font-weight: 600; }
        .pos-method-section .pos-method-btn, .pos-method-section .pos-method-btn.active { min-height: 50px; }
        .pos-method-section .pos-method-row { gap: 8px; }
        .pos-method-section .pos-method-note { margin-top: 12px; font-size: 0.92rem; }
        .pos-method-section .pos-method-note strong, .pos-method-section .pos-method-note span { font-size: 0.92rem; }
        /* Total pledged: title and input on one line, the hint underneath. */
        .pos-pay-row .pos-pledge-amount-wrap:not([hidden]) { display: grid; grid-template-columns: minmax(0, 1fr) minmax(120px, 160px); grid-template-areas: "title input" "hint hint"; align-items: center; gap: 4px 12px; }
        .pos-pay-row .pos-pledge-amount-label { display: contents; }
        .pos-pay-row .pos-pledge-amount-title { grid-area: title; }
        .pos-pay-row .pos-pledge-amount-hint { grid-area: hint; }
        .pos-pay-row .pos-amount-input-wrap.pos-pledge-input-wrap { grid-area: input; flex: none; width: 100%; min-height: 44px !important; }
        .pos-pay-row .pos-quick-amount-btn, .pos-pay-row .pos-tier-quick-btn { min-height: 72px; font-size: 1.5rem; }
        .pos-pay-row .pos-quick-amount-btn.pos-quick-custom { font-size: 1.05rem; gap: 6px; }
        .pos-side .pos-summary-card { border-bottom: none; }
        @media (min-width: 900px) {
            .pos-summary-rows { gap: 14px 16px; }
        }
        @media (min-width: 900px) and (max-height: 900px) {
            .pos-pay-row { gap: 10px; }
            .pos-method-section .pos-card-title { font-size: 1.1rem; }
            .pos-method-section .pos-method-btn, .pos-method-section .pos-method-btn.active { min-height: 40px; }
            .pos-method-section .pos-method-row { gap: 6px; }
            .pos-method-section .pos-method-note { margin-top: 8px; }
            .pos-pay-row .pos-quick-amount-btn, .pos-pay-row .pos-tier-quick-btn { min-height: 50px; font-size: 1.25rem; }
            .pos-pay-row .pos-quick-amount-btn.pos-quick-custom { font-size: 0.98rem; gap: 6px; }
            .pos-pay-row .pos-quick-custom i { font-size: 1.05rem; }
            .pos-summary-rows { gap: 6px 16px; }
        }
        @media (min-width: 900px) and (max-height: 700px) {
            .pos-method-section .pos-method-btn, .pos-method-section .pos-method-btn.active { min-height: 36px; }
            .pos-method-section .pos-method-row { gap: 5px; }
            .pos-method-section .pos-card-title, .pos-pay-row .pos-card-title { margin-bottom: 8px; }
            .pos-method-section .pos-method-note, .pos-method-section .pos-method-note strong, .pos-method-section .pos-method-note span { font-size: 0.84rem; }
            .pos-note-toggle { padding: 9px 18px; }
        }
        @media (max-width: 480px) {
            .pos-pay-row { grid-template-columns: minmax(0, 1fr); gap: 12px; }
            .pos-method-section .pos-card-title { font-size: 1.2rem; }
        }
        /* ================================================================
           Till and Card terminal as pages of the counter, in the same style as Pending.
           ================================================================ */
        .pos-view-title h2 { margin: 0; font-size: 2rem; font-weight: 600; letter-spacing: -0.02em; color: var(--ink); font-family: inherit; }
        .pos-view-title p { margin: 4px 0 0; color: var(--ink-2); font-size: 0.95rem; }
        .pos-view-header { margin-bottom: 18px; }
        .pos-terminal-view[hidden] { display: none; }
        .pos-terminal-view { display: flex; flex-direction: column; width: 100%; max-width: 1400px; margin: 0 auto; }
        .pos-terminal-frame { width: 100%; height: 75vh; border: 0; border-radius: 10px; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,0.04); }
        @media (min-width: 900px) {
            .pos-view-back-btn { display: none; }
            body[data-pos-view="till"] .pos-shell > .pos-main,
            body[data-pos-view="terminal"] .pos-shell > .pos-main { padding: 26px 34px 24px; background: var(--work-bg); }
            body[data-pos-view="terminal"] .pos-shell > .pos-main { overflow: hidden; display: flex; flex-direction: column; }
            body[data-pos-view="terminal"] .pos-terminal-view:not([hidden]) { flex: 1 1 auto; min-height: 0; }
            body[data-pos-view="terminal"] .pos-terminal-frame { flex: 1 1 auto; height: auto; min-height: 0; }
        }
        @media (min-width: 900px) and (max-height: 900px) {
            .pos-view-title h2 { font-size: 1.4rem; }
            .pos-view-title p { font-size: 0.85rem; }
            .pos-view-header { margin-bottom: 10px; }
            body[data-pos-view="till"] .pos-shell > .pos-main,
            body[data-pos-view="terminal"] .pos-shell > .pos-main { padding: 14px 26px 14px; }
        }
        @media (max-width: 899px) {
            .pos-view-title h2 { font-size: 1.5rem; }
        }
        /* Till and Card terminal fill the work area (left-aligned with the header), not a
           centred 1400px column. */
        @media (min-width: 900px) {
            .pos-view-header, .pos-settle-view #posSettleTillBody, .pos-terminal-view { max-width: none; margin-left: 0; margin-right: 0; }
            .pos-view-header { margin-bottom: 18px; }
        }
        @media (min-width: 900px) and (max-height: 900px) {
            .pos-view-header { margin-bottom: 10px; }
        }
        /* ================================================================
           Frame v6: sandalwood top bar, and the portal's dark navy for the sidebar (same
           gradient as the event portal), selected item in the brand colour.
           ================================================================ */
        :root { --bar-sand: #EBDDC5; --bar-sand-line: #DCCAAB; --rail-dark: #0b1b36; --rail-hover: rgba(255,255,255,0.08); --rail-icon: rgba(255,255,255,0.72); }
        body.pos-theme-navy { --bar-sand: #E1E8F1; --bar-sand-line: #CDD7E4; --rail-dark: #0b1b36; --rail-hover: rgba(255,255,255,0.08); --rail-icon: rgba(255,255,255,0.72); }
        .pos-rail { background: linear-gradient(180deg, #0b1b36 0%, #0f2447 100%); }
        .pos-rail-btn { color: var(--rail-icon); }
        .pos-rail-btn:hover { background: var(--rail-hover); color: #fff; }
        .pos-rail-btn.active, .pos-rail-btn.active:hover { background: var(--maroon); color: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.25); }
        .pos-rail-collapse { color: rgba(255,255,255,0.6); }
        .pos-rail-collapse:hover { background: var(--rail-hover); color: #fff; }
        .pos-rail-terminal-name { color: rgba(255,255,255,0.55); }
        .pos-rail-terminal.pos-topbar-btn-setup .pos-rail-terminal-name { color: #FBBF24; }
        .pos-rail-dot { border-color: #0b1b36; }
        .pos-rail-btn .pos-nav-badge { box-shadow: 0 0 0 2px #0b1b36; }
        .pos-rail-logo img { filter: drop-shadow(0 1px 2px rgba(0,0,0,0.35)); }

        .pos-nav { background: var(--bar-sand) !important; }
        @media (min-width: 900px) { .pos-nav { box-shadow: inset 0 -1px 0 var(--bar-sand-line); } }
        .pos-nav .pos-nav-tool:hover, .pos-nav .pos-nav-tool[aria-expanded="true"] { background: rgba(0,0,0,0.05); }
        .pos-brand-sub { color: #6B5A48; }
        body.pos-theme-navy .pos-brand-sub { color: var(--ink-2); }
        @media (max-width: 899px) {
            .pos-nav .pos-brand-logo { background: transparent; box-shadow: none; }
        }
        /* Payment method on the left, amount on the right (side by side only). */
        @media (min-width: 481px) {
            .pos-pay-row > .pos-method-section { order: -1; }
        }
        /* Total pledged input wide enough for its "Same as amount" placeholder. */
        .pos-pay-row .pos-pledge-amount-wrap:not([hidden]) { grid-template-columns: minmax(0, 1fr) minmax(175px, 200px); }
        .pos-pledge-input-wrap input::placeholder { font-size: 0.95rem; font-weight: 500; }
        .pos-pay-row .pos-pledge-amount-title { white-space: nowrap; }
        /* Pledge reads "Pledge  pay later", same wording as the portal's New transaction. */
        .pos-method-btn.pos-method-pledge .pos-method-sub { display: inline !important; margin-left: 2px; padding: 0; background: none; font-size: 0.85rem; font-weight: 400; color: var(--ink-2); }
        .pos-method-btn.pos-method-pledge.active .pos-method-sub { color: inherit; opacity: 0.8; }
        .pos-method-btn.pos-method-pledge { border-style: dashed !important; }
        .pos-method-btn.pos-method-pledge.active { border-style: solid !important; }
        /* Touch tablets (body.pos-touch, set when there's no mouse): a narrower summary panel
           so the entry column is wider, and the donor row favours Full name and Email over
           Mobile, so names and email addresses can be typed in full. */
        @media (min-width: 900px) {
            body.pos-touch .pos-grid { grid-template-columns: minmax(0, 1fr) clamp(330px, 27vw, 420px) !important; }
            body.pos-touch .pos-side { padding-left: 20px; padding-right: 20px; }
            body.pos-touch .pos-summary-total-value { font-size: 2.2rem; }
            body.pos-touch .pos-save-btn { font-size: 1.1rem; padding: 0 20px; }
        }
        @media (min-width: 1200px) and (max-height: 900px) {
            body.pos-touch .pos-section[aria-label="Donor details"] { grid-template-columns: minmax(0, 1.25fr) minmax(0, 2fr); }
            body.pos-touch .pos-section[aria-label="Donor details"] .pos-row.two-col { grid-template-columns: minmax(0, 1.38fr) minmax(0, 0.62fr); }
        }
        /* Card terminal: summary row, and the chooser */
        .pos-summary-rows dd.pos-summary-terminal { display: flex; align-items: center; justify-content: flex-end; gap: 10px; }
        .pos-summary-rows dd.pos-summary-terminal[hidden], .pos-summary-rows dt.pos-summary-terminal[hidden] { display: none; }
        .pos-term-current { display: inline-flex; align-items: center; gap: 7px; min-width: 0; }
        .pos-term-current b { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pos-term-dot { width: 9px; height: 9px; border-radius: 50%; background: #9CA3AF; flex-shrink: 0; display: inline-block; }
        .pos-term-dot.is-online { background: #22A06B; }
        .pos-term-dot.is-offline { background: #DC2626; }
        .pos-term-change { border: 1px solid var(--line); background: #fff; color: var(--maroon); font-size: 0.85rem; font-weight: 600; padding: 3px 10px; border-radius: 6px; flex-shrink: 0; }
        .pos-term-change:hover { background: rgba(var(--primary-rgb),0.06); }
        .pos-term-change[hidden] { display: none; }
        .pos-term-modal { border: 0; border-radius: 12px; }
        .pos-term-modal .modal-header { align-items: flex-start; }
        .pos-term-modal .modal-title { font-weight: 700; color: var(--ink); }
        .pos-term-modal .modal-header p { margin: 4px 0 0; font-size: 0.9rem; color: var(--ink-2); }
        .pos-term-list { display: flex; flex-direction: column; gap: 8px; }
        .pos-term-option { display: flex; align-items: center; gap: 14px; width: 100%; min-height: 60px; padding: 10px 16px; border: 1px solid var(--line); border-radius: 8px; background: #fff; text-align: left; color: var(--ink); }
        .pos-term-option > i { font-size: 1.4rem; color: var(--ink-2); }
        .pos-term-option::after { content: ''; margin-left: auto; width: 22px; height: 22px; border-radius: 50%; border: 2px solid #C9C9D0; flex-shrink: 0; }
        .pos-term-option.active { border-color: var(--maroon); background: rgba(var(--primary-rgb),0.06); }
        .pos-term-option.active > i { color: var(--maroon); }
        .pos-term-option.active::after { border: 7px solid var(--maroon); }
        .pos-term-option-text { display: flex; flex-direction: column; gap: 2px; }
        .pos-term-option-text b { font-size: 1.02rem; font-weight: 600; }
        .pos-term-option-text small { display: inline-flex; align-items: center; gap: 6px; color: var(--ink-2); font-size: 0.82rem; }
        /* Card terminal chip in the top bar */
        .pos-term-chip { display: inline-flex; align-items: center; gap: 8px; max-width: 420px; height: 40px; padding: 0 14px; margin-right: 10px; border: 1px solid rgba(0,0,0,0.10); border-radius: 999px; background: rgba(255,255,255,0.65); color: var(--ink); font-size: 0.92rem; }
        .pos-term-chip[hidden] { display: none; }
        .pos-term-chip:hover { background: #fff; }
        .pos-term-chip > i:first-child { font-size: 1.1rem; color: var(--ink-2); }
        .pos-term-chip-label { color: var(--ink-2); white-space: nowrap; }
        .pos-term-chip-name { font-weight: 700; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pos-term-chip-caret { font-size: 0.75rem; color: var(--ink-2); }
        .pos-term-chip { max-width: min(620px, 48vw); }
        /* Give the terminal name room: the temple name steps aside on narrower screens. */
        @media (max-width: 1500px) { body:has(.pos-term-chip:not([hidden])) .pos-brand-sub { display: none; } }
        @media (max-width: 1180px) { .pos-term-chip-label { display: none; } }
        @media (max-width: 899px) { .pos-term-chip { display: none !important; } }
        /* Summary: a long terminal name wraps instead of being cut off. */
        .pos-term-current { align-items: flex-start; }
        .pos-term-current .pos-term-dot { margin-top: 0.45em; }
        .pos-term-current b { white-space: normal; overflow: visible; text-align: left; overflow-wrap: anywhere; }
        /* Its own full-width line under Payment: "Terminal", then the name, then Change. */
        .pos-summary-rows dt.pos-summary-terminal { display: none !important; }
        .pos-summary-rows dd.pos-summary-terminal:not([hidden]) { grid-column: 1 / -1; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 4px 10px; margin-top: 4px; padding: 10px 12px; border-radius: 8px; background: var(--work-bg); text-align: left; }
        .pos-summary-rows dd.pos-summary-terminal::before { content: 'Card terminal'; grid-row: 1; grid-column: 1; color: var(--ink-2); font-weight: 400; font-size: 0.88em; }
        .pos-summary-rows dd.pos-summary-terminal .pos-term-change { grid-row: 1; grid-column: 2; }
        .pos-summary-rows dd.pos-summary-terminal .pos-term-current { grid-row: 2; grid-column: 1 / -1; font-size: 1.05em; }
        .pos-term-names { display: flex; flex-direction: column; min-width: 0; }
        .pos-term-tid { font-size: 0.82em; color: var(--ink-2); font-weight: 400; font-variant-numeric: tabular-nums; }
        .pos-term-tid[hidden] { display: none; }
        /* Rail links to the other counter (donations <-> tickets) look like the rail's buttons. */
        a.pos-rail-btn { text-decoration: none; }
    </style>
