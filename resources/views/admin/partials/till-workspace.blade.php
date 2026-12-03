{{-- The counter's Cash & Settlement workspace (Ticket POS → Till). Rendered by
     cash-settlement-pane.blade.php for context 'pos' + scope 'tickets', both on page load
     and by the pane endpoint every time the Till view opens, so it is self-contained:
     its own styles and script, nothing global that would pile up on refresh.

     Figures: TillWorkspace::build() — the cash lines are CashSettlementService::preview()
     unchanged, and Close & settle posts the same till_count / amount_banked /
     variance_note to admin.cash-settlement.run as before, plus based_on_settlement so a
     second submit (or a stale screen) can't settle an already-closed session.
     Expects (from the pane): $canViewCashHistory, $temple. --}}
@php
    $w = \App\Services\TillWorkspace::build((bool) ($canViewCashHistory ?? false));
    $currency = $temple['currency'] ?? '';
    $money = fn ($n) => number_format((float) $n, 2);
    $rows = $w['rows'];
    $cash = $w['cash'];
    $sum = $w['summary'];
    $term = $w['terminals'];
    $register = request()->attributes->get('register');
    $today = now()->toDateString();
    $statusLabels = ['successful' => 'Successful', 'pending' => 'Pending', 'failed' => 'Failed', 'refunded' => 'Refunded', 'voided' => 'Voided'];
    $operators = $rows->pluck('operator')->filter()->unique()->sort()->values();
    $ticketNames = $rows->pluck('tickets')->flatten()->filter()->unique()->sort()->values();
    $terminalNames = $rows->pluck('terminal')->filter()->unique()->sort()->values();
    $channels = $rows->pluck('channel')->filter()->unique()->sort()->values();
    $methods = $rows->pluck('method_label')->filter()->unique()->sort()->values();
    $lastSettled = $w['since'];
    $defaultFloat = min($cash['opening'], $cash['expected']);
    $twId = 'tw' . substr(md5((string) microtime(true)), 0, 6);
    $jsRows = $rows->map(fn ($r) => [
        'key' => $r['key'], 'ref' => $r['type'] === 'order' ? $r['ref'] : 'Card attempt', 'txn' => $r['txn_ref'], 'at' => $r['at']->format('Y-m-d H:i'),
        'customer' => $r['customer'], 'contact' => $r['contact'], 'method' => $r['method_label'], 'terminal' => $r['terminal'], 'operator' => $r['operator'],
        'status' => $r['status_note'] ?? $statusLabels[$r['status']], 'items' => $r['items'], 'tickets' => $r['tickets'], 'amount' => $r['amount'],
    ])->values();
    $jsReport = [
        'currency' => $currency, 'register' => $register->name ?? 'Front counter', 'operator' => auth()->user()->name ?? '',
        'since' => $w['sessionStart']?->format('j M Y, g:i a'), 'printed' => now()->format('j M Y, g:i a'),
        'summary' => $sum, 'cash' => $cash, 'terminals' => $term,
    ];
@endphp

<div class="tw" id="{{ $twId }}" data-tw>
<style>
    .tw { --tw-navy: #0F1F3D; --tw-blue: #2563EB; --tw-line: #E2E8F0; --tw-soft: #F8FAFC; --tw-muted: #64748B; --tw-ink: #0F172A;
          --tw-ok: #15803D; --tw-ok-bg: #F0FDF4; --tw-bad: #B91C1C; --tw-bad-bg: #FEF2F2; --tw-warn: #B45309; --tw-warn-bg: #FFFBEB;
          flex: 1; min-height: 0; display: flex; flex-direction: column; background: #F1F5F9; color: var(--tw-ink); font-variant-numeric: tabular-nums; }
    .tw *, .tw *::before, .tw *::after { box-sizing: border-box; }
    .tw :where(button, input, select, textarea) { font-family: inherit; }

    /* Header: who/where/session on the left, tabs in the middle, actions on the right */
    .tw-head { flex: none; display: flex; align-items: center; gap: 16px; padding: 12px 20px; background: #fff; border-bottom: 1px solid var(--tw-line); flex-wrap: wrap; }
    .tw-id { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .tw-id h2 { margin: 0; font-size: 17px; font-weight: 800; letter-spacing: -0.01em; }
    .tw-meta { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 12.5px; color: var(--tw-muted); }
    .tw-meta b { color: #334155; font-weight: 600; }
    .tw-dot { width: 7px; height: 7px; border-radius: 99px; background: #22C55E; display: inline-block; margin-right: 5px; }
    .tw-tabs { display: flex; gap: 2px; padding: 3px; background: #F1F5F9; border-radius: 10px; margin: 0 auto; }
    .tw-tab { border: 0; background: transparent; color: #475569; font-weight: 600; font-size: 13px; padding: 8px 12px; border-radius: 8px; cursor: pointer; white-space: nowrap; min-height: 36px; }
    .tw-tab[aria-selected="true"] { background: #fff; color: var(--tw-ink); box-shadow: 0 1px 2px rgba(15,23,42,.08); }
    .tw-actions { display: flex; gap: 6px; }
    .tw-btn { display: inline-flex; align-items: center; gap: 6px; height: 38px; padding: 0 12px; border-radius: 9px; border: 1px solid var(--tw-line); background: #fff; color: #334155; font-weight: 600; font-size: 13px; cursor: pointer; white-space: nowrap; }
    .tw-btn:hover { background: var(--tw-soft); }
    .tw-btn i { font-size: 15px; color: var(--tw-muted); }
    .tw-btn-primary { background: var(--tw-navy); border-color: var(--tw-navy); color: #fff; }
    .tw-btn-primary:hover { background: #1E3A8A; }
    .tw-btn-primary i { color: #fff; }

    /* Summary strip: one row, figures first */
    .tw-strip { flex: none; display: grid; grid-template-columns: 1.3fr repeat(4, 1fr); margin: 14px 20px 0; background: #fff; border: 1px solid var(--tw-line); border-radius: 14px; overflow: hidden; }
    .tw-fig { padding: 12px 16px; border-left: 1px solid var(--tw-line); min-width: 0; }
    .tw-fig:first-child { border-left: 0; }
    .tw-fig-label { font-size: 12px; font-weight: 600; color: var(--tw-muted); display: flex; justify-content: space-between; gap: 8px; }
    .tw-fig-label span:last-child { font-weight: 500; }
    .tw-fig-value { font-size: 22px; font-weight: 750; letter-spacing: -0.02em; margin-top: 2px; white-space: nowrap; }
    .tw-fig-value small { font-size: 12px; font-weight: 600; color: var(--tw-muted); margin-right: 3px; letter-spacing: 0; }
    .tw-fig--net .tw-fig-value { font-size: 26px; }
    

    .tw-panel-wrap { flex: 1; min-height: 0; display: flex; flex-direction: column; padding: 14px 20px 16px; }
    .tw-tabpanel { flex: 1; min-height: 0; display: none; }
    .tw-tabpanel.is-active { display: flex; }

    /* Current session: 65:35 */
    .tw-split { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0, 65fr) minmax(340px, 35fr); gap: 14px; }
    .tw-card { background: #fff; border: 1px solid var(--tw-line); border-radius: 14px; min-height: 0; display: flex; flex-direction: column; overflow: hidden; }
    .tw-card-head { flex: none; display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-bottom: 1px solid var(--tw-line); flex-wrap: wrap; }
    .tw-card-head h3 { margin: 0; font-size: 14.5px; font-weight: 750; }
    .tw-count { font-size: 12.5px; color: var(--tw-muted); margin-left: auto; }

    .tw-filters { flex: none; display: flex; flex-direction: column; gap: 8px; padding: 10px 14px; border-bottom: 1px solid var(--tw-line); background: var(--tw-soft); }
    .tw-filter-row { display: flex; align-items: center; gap: 6px; min-width: 0; }
    .tw-filter-row--chips { overflow-x: auto; scrollbar-width: none; }
    .tw-filter-row--chips::-webkit-scrollbar { display: none; }
    .tw-filter-row--chips .tw-select { flex: none; }
    .tw-search { position: relative; flex: 1 1 auto; min-width: 0; max-width: 420px; }
    .tw-search i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: #94A3B8; font-size: 14px; }
    .tw-search input { width: 100%; height: 36px; border: 1px solid var(--tw-line); border-radius: 8px; padding: 0 10px 0 32px; font-size: 13px; background: #fff; }
    .tw-search input:focus, .tw-select:focus { outline: none; border-color: var(--tw-blue); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
    .tw-select { height: 36px; border: 1px solid var(--tw-line); border-radius: 8px; padding: 0 24px 0 10px; font-size: 13px; color: #334155; background-color: #fff; max-width: 140px; }
    .tw-select.is-set { border-color: var(--tw-blue); color: var(--tw-blue); font-weight: 600; }
    .tw-clear { border: 0; background: none; color: var(--tw-blue); font-size: 13px; font-weight: 600; padding: 0 6px; cursor: pointer; display: none; }
    .tw-clear.is-on { display: inline; }

    .tw-scroll { flex: 1; min-height: 0; overflow: auto; }
    .tw-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    .tw-table th { position: sticky; top: 0; z-index: 1; background: #fff; text-align: left; font-size: 11.5px; font-weight: 600; color: var(--tw-muted); padding: 8px 12px; border-bottom: 1px solid var(--tw-line); white-space: nowrap; }
    .tw-table td { padding: 7px 12px; border-bottom: 1px solid #F1F5F9; vertical-align: middle; }
    .tw-table td:first-child { white-space: nowrap; }
    .tw-table .num { text-align: right; white-space: nowrap; }
    .tw-table tr.tw-row { cursor: pointer; }
    .tw-table tr.tw-row:hover td { background: var(--tw-soft); }
    .tw-table tr.tw-row.is-attempt { cursor: default; }
    .tw-table tr.tw-row.is-muted td { color: #94A3B8; }
    .tw-table tr.tw-row.is-muted .tw-amt { text-decoration: line-through; }
    .tw-sub { display: block; font-size: 12px; color: var(--tw-muted); margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 260px; }
    .tw-amt { font-weight: 700; }
    .tw-status { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; white-space: nowrap; }
    .tw-status::before { content: ''; width: 7px; height: 7px; border-radius: 99px; background: currentColor; }
    .tw-status--successful { color: var(--tw-ok); }
    .tw-status--pending { color: var(--tw-warn); }
    .tw-status--failed { color: var(--tw-bad); }
    .tw-status--refunded { color: #7C3AED; }
    .tw-status--voided { color: #94A3B8; }
    .tw-empty { padding: 48px 20px; text-align: center; color: var(--tw-muted); font-size: 14px; }

    /* Cash drawer reconciliation */
    .tw-recon { overflow: auto; }
    .tw-recon-body { padding: 6px 16px 16px; display: flex; flex-direction: column; }
    .tw-line { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; padding: 6px 0; font-size: 14px; color: #334155; border-bottom: 1px solid #F1F5F9; }
    .tw-line span:last-child { font-weight: 600; white-space: nowrap; }
    .tw-line small { color: var(--tw-muted); font-size: 12px; margin-left: 4px; }
    .tw-line--total { border-bottom: 0; padding: 8px 0 2px; font-size: 15px; color: var(--tw-ink); }
    .tw-line--total span { font-weight: 750 !important; }
    .tw-line--total span:last-child { font-size: 22px; letter-spacing: -0.02em; }
    .tw-field { margin-top: 10px; }
    .tw-field label { display: flex; justify-content: space-between; align-items: center; font-size: 12.5px; font-weight: 600; color: #475569; margin-bottom: 6px; }
    .tw-money { display: flex; align-items: center; height: 50px; border: 1px solid #CBD5E1; border-radius: 10px; background: #fff; overflow: hidden; }
    .tw-money:focus-within { border-color: var(--tw-blue); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
    .tw-money span { padding: 0 12px; color: var(--tw-muted); font-weight: 600; font-size: 14px; border-right: 1px solid var(--tw-line); height: 100%; display: flex; align-items: center; background: var(--tw-soft); }
    .tw-money input { flex: 1; min-width: 0; border: 0; outline: none; height: 100%; padding: 0 12px; font-size: 22px; font-weight: 700; text-align: right; font-variant-numeric: tabular-nums; background: transparent; }
    .tw-money--sm { height: 44px; }
    .tw-money--sm input { font-size: 17px; }
    .tw-link { border: 0; background: none; color: var(--tw-blue); font-weight: 600; font-size: 12.5px; padding: 0; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; }
    .tw-variance { margin-top: 10px; display: flex; justify-content: space-between; align-items: center; padding: 10px 12px; border-radius: 10px; background: var(--tw-soft); font-size: 14px; font-weight: 600; color: var(--tw-muted); }
    .tw-variance b { font-size: 17px; }
    .tw-variance.is-ok { background: var(--tw-ok-bg); color: var(--tw-ok); }
    .tw-variance.is-short { background: var(--tw-bad-bg); color: var(--tw-bad); }
    .tw-variance.is-over { background: var(--tw-warn-bg); color: var(--tw-warn); }
    .tw-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .tw-pair > * { min-width: 0; }
    .tw-note { width: 100%; margin-top: 6px; border: 1px solid #CBD5E1; border-radius: 10px; padding: 8px 10px; font-size: 13.5px; resize: vertical; min-height: 58px; }
    .tw-note:focus { outline: none; border-color: var(--tw-blue); }
    .tw-error { color: var(--tw-bad); font-size: 12.5px; margin-top: 6px; }
    .tw-settle { margin-top: 12px; height: 52px; width: 100%; border: 0; border-radius: 12px; background: var(--tw-navy); color: #fff; font-weight: 750; font-size: 16px; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; }
    .tw-settle:disabled { background: #CBD5E1; cursor: not-allowed; }
    .tw-foot { margin-top: 10px; font-size: 12px; color: var(--tw-muted); text-align: center; }

    /* Other tabs */
    .tw-full { flex: 1; min-height: 0; }
    .tw-note-bar { padding: 10px 14px; font-size: 12.5px; color: var(--tw-muted); border-top: 1px solid var(--tw-line); background: var(--tw-soft); }
    .tw-pill { display: inline-block; font-size: 12px; font-weight: 600; padding: 2px 8px; border-radius: 99px; background: #F1F5F9; color: #475569; white-space: nowrap; }
    .tw-pill--ok { background: var(--tw-ok-bg); color: var(--tw-ok); }
    .tw-pill--warn { background: var(--tw-warn-bg); color: var(--tw-warn); }
    .tw-pill--bad { background: var(--tw-bad-bg); color: var(--tw-bad); }
    .tw-diff--short { color: var(--tw-bad); font-weight: 700; }
    .tw-diff--over { color: var(--tw-warn); font-weight: 700; }
    .tw-diff--ok { color: var(--tw-ok); font-weight: 600; }

    /* Sheets: denomination drawer, settle confirmation, receipt. Under the EFT modal (1000). */
    .tw-scrim { position: fixed; inset: 0; background: rgba(15,23,42,.42); z-index: 985; display: none; }
    .tw-scrim.is-open { display: block; }
    .tw-drawer { position: fixed; top: 0; right: 0; bottom: 0; width: min(420px, 100vw); background: #fff; z-index: 990; display: flex; flex-direction: column; transform: translateX(100%); transition: transform .2s ease; box-shadow: -8px 0 30px rgba(15,23,42,.12); }
    .tw-drawer.is-open { transform: none; }
    .tw-dialog { position: fixed; left: 50%; top: 50%; transform: translate(-50%, -50%); width: min(480px, calc(100vw - 24px)); max-height: calc(100vh - 24px); background: #fff; border-radius: 16px; z-index: 990; display: none; flex-direction: column; overflow: hidden; box-shadow: 0 20px 50px rgba(15,23,42,.25); }
    .tw-dialog.is-open { display: flex; }
    .tw-dialog--wide { width: min(860px, calc(100vw - 24px)); height: min(680px, calc(100vh - 24px)); }
    .tw-sheet-head { flex: none; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 18px; border-bottom: 1px solid var(--tw-line); }
    .tw-sheet-head h3 { margin: 0; font-size: 16px; font-weight: 750; }
    .tw-x { width: 36px; height: 36px; border-radius: 9px; border: 1px solid var(--tw-line); background: #fff; color: #475569; cursor: pointer; font-size: 18px; line-height: 1; }
    .tw-sheet-body { flex: 1; min-height: 0; overflow: auto; padding: 8px 18px; }
    .tw-sheet-foot { flex: none; padding: 14px 18px; border-top: 1px solid var(--tw-line); display: flex; gap: 10px; align-items: center; }
    .tw-den { display: grid; grid-template-columns: 70px 1fr 90px; align-items: center; gap: 10px; padding: 6px 0; border-bottom: 1px solid #F1F5F9; }
    .tw-den-label { font-weight: 700; font-size: 15px; }
    .tw-den-label small { display: block; font-size: 11px; font-weight: 500; color: var(--tw-muted); }
    .tw-stepper { display: flex; align-items: center; border: 1px solid #CBD5E1; border-radius: 10px; overflow: hidden; width: fit-content; }
    .tw-stepper button { width: 42px; height: 42px; border: 0; background: var(--tw-soft); font-size: 18px; cursor: pointer; color: var(--tw-ink); }
    .tw-stepper input { width: 52px; height: 42px; border: 0; text-align: center; font-weight: 700; font-size: 15px; outline: none; -moz-appearance: textfield; }
    .tw-stepper input::-webkit-outer-spin-button, .tw-stepper input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .tw-den-sub { text-align: right; font-weight: 600; color: #334155; }
    .tw-den-group { font-size: 11.5px; font-weight: 700; color: var(--tw-muted); text-transform: uppercase; letter-spacing: .05em; margin: 12px 0 2px; }
    .tw-den-total { flex: 1; font-size: 13px; color: var(--tw-muted); }
    .tw-den-total b { display: block; font-size: 22px; color: var(--tw-ink); }
    .tw-confirm-row { display: flex; justify-content: space-between; gap: 10px; padding: 10px 0; border-bottom: 1px solid #F1F5F9; font-size: 14.5px; }
    .tw-confirm-row span:last-child { font-weight: 700; }
    .tw-receipt { flex: 1; min-height: 0; display: grid; grid-template-columns: 1fr 340px; }
    .tw-receipt-detail { padding: 14px 18px; overflow: auto; }
    .tw-receipt-frame { background: #EEF2F7; border-left: 1px solid var(--tw-line); position: relative; }
    .tw-receipt-frame iframe { width: 100%; height: 100%; border: 0; display: block; }

    @media (max-width: 1340px) { .tw-btn span { display: none; } .tw-btn { width: 40px; justify-content: center; padding: 0; } }
    @media (max-width: 1200px) {
        .tw-tabs { order: 3; margin: 0; width: 100%; overflow-x: auto; }
        .tw-actions { margin-left: auto; }
        .tw-table .tw-col-op { display: none; }
        .tw-fig-value { font-size: 19px; }
        .tw-fig--net .tw-fig-value { font-size: 22px; }
        .tw-split { grid-template-columns: minmax(0, 62fr) minmax(320px, 38fr); }
    }
    @media (max-width: 899px) {
        .tw { overflow: auto; }
        .tw-strip { grid-template-columns: repeat(2, 1fr); }
        .tw-fig { border-left: 0; border-top: 1px solid var(--tw-line); }
        .tw-fig:nth-child(odd):not(:first-child) { border-left: 0; }
        .tw-fig:nth-child(even) { border-left: 1px solid var(--tw-line); }
        .tw-fig--net { grid-column: 1 / -1; border-top: 0; }
        .tw-fig--net + .tw-fig { border-left: 0; }
        .tw-panel-wrap { flex: none; }
        .tw-split { grid-template-columns: 1fr; }
        .tw-txns .tw-scroll { max-height: 60vh; }
        .tw-receipt { grid-template-columns: 1fr; }
        .tw-receipt-frame { min-height: 360px; border-left: 0; border-top: 1px solid var(--tw-line); }
    }
    @media (max-width: 640px) {
        .tw-head, .tw-panel-wrap { padding-left: 12px; padding-right: 12px; }
        .tw-strip { margin: 12px 12px 0; }
        .tw-table .tw-col-ref { display: none; }
    }
</style>

<header class="tw-head">
    <div class="tw-id">
        <h2>Cash &amp; settlement</h2>
        <div class="tw-meta">
            <span><i class="bi bi-shop me-1"></i><b>{{ $register->name ?? 'Front counter' }}</b></span>
            <span>·</span>
            <span><i class="bi bi-person me-1"></i>{{ auth()->user()->name ?? '' }}</span>
            <span>·</span>
            <span><span class="tw-dot"></span>Session open</span>
            <span>·</span>
            <span>Last settled: {{ $lastSettled ? $lastSettled->format('j M, g:i a') : 'never' }}</span>
        </div>
    </div>
    <div class="tw-tabs" role="tablist" aria-label="Till">
        <button type="button" class="tw-tab" role="tab" data-tab="session" aria-selected="true">Current session</button>
        <button type="button" class="tw-tab" role="tab" data-tab="history" aria-selected="false">Settlement history</button>
        <button type="button" class="tw-tab" role="tab" data-tab="movements" aria-selected="false">Cash movements</button>
        <button type="button" class="tw-tab" role="tab" data-tab="terminals" aria-selected="false">Terminal reconciliation</button>
    </div>
    <div class="tw-actions">
        <button type="button" class="tw-btn" data-act="print"><i class="bi bi-printer"></i><span>Print report</span></button>
        <button type="button" class="tw-btn" data-act="export"><i class="bi bi-download"></i><span>Export</span></button>
    </div>
</header>

<section class="tw-strip" aria-label="Session totals">
    <div class="tw-fig tw-fig--net">
        <div class="tw-fig-label"><span>Net collections</span><span>{{ $sum['net_count'] }} sales</span></div>
        <div class="tw-fig-value"><small>{{ $currency }}</small>{{ $money($sum['net']) }}</div>
    </div>
    <div class="tw-fig">
        <div class="tw-fig-label"><span>Cash</span><span>{{ $sum['cash_count'] }}</span></div>
        <div class="tw-fig-value"><small>{{ $currency }}</small>{{ $money($sum['cash']) }}</div>
    </div>
    <div class="tw-fig">
        <div class="tw-fig-label"><span>EFTPOS</span><span>{{ $sum['eftpos_count'] }}</span></div>
        <div class="tw-fig-value"><small>{{ $currency }}</small>{{ $money($sum['eftpos']) }}</div>
    </div>
    <div class="tw-fig">
        <div class="tw-fig-label"><span>Other</span><span>{{ $sum['other_count'] }}</span></div>
        <div class="tw-fig-value"><small>{{ $currency }}</small>{{ $money($sum['other']) }}</div>
    </div>
    <div class="tw-fig tw-fig--refund">
        <div class="tw-fig-label"><span>Refunds</span><span>{{ $sum['refunds_count'] }}</span></div>
        <div class="tw-fig-value"><small>{{ $currency }}</small>{{ $money($sum['refunds']) }}</div>
    </div>
</section>

<div class="tw-panel-wrap">

    {{-- ── Current session ─────────────────────────────────────────────── --}}
    <div class="tw-tabpanel is-active" data-panel="session">
        <div class="tw-split">
            <section class="tw-card tw-txns" aria-label="Transactions">
                <div class="tw-filters">
                    <div class="tw-filter-row">
                        <div class="tw-search"><i class="bi bi-search"></i><input type="search" data-f="q" placeholder="Search receipt no., reference, customer…" aria-label="Search transactions"></div>
                        <button type="button" class="tw-clear" data-act="clear">Clear filters</button>
                        <span class="tw-count" data-count>{{ $rows->count() }} transactions</span>
                    </div>
                    <div class="tw-filter-row tw-filter-row--chips">
                        <select class="tw-select" data-f="method" aria-label="Payment method"><option value="">All methods</option>@foreach($methods as $m)<option>{{ $m }}</option>@endforeach</select>
                        <select class="tw-select" data-f="status" aria-label="Status"><option value="">All statuses</option>@foreach($statusLabels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        @if($ticketNames->count() > 1)<select class="tw-select" data-f="ticket" aria-label="Ticket"><option value="">All tickets</option>@foreach($ticketNames as $t)<option>{{ $t }}</option>@endforeach</select>@endif
                        @if($operators->count() > 1)<select class="tw-select" data-f="operator" aria-label="Operator"><option value="">All operators</option>@foreach($operators as $o)<option>{{ $o }}</option>@endforeach</select>@endif
                        @if($terminalNames->count() > 1)<select class="tw-select" data-f="terminal" aria-label="Terminal"><option value="">All terminals</option>@foreach($terminalNames as $t)<option>{{ $t }}</option>@endforeach</select>@endif
                        @if($channels->count() > 1)<select class="tw-select" data-f="channel" aria-label="Register"><option value="">All registers</option>@foreach($channels as $c)<option>{{ $c }}</option>@endforeach</select>@endif
                    </div>
                </div>
                <div class="tw-scroll">
                    @if($rows->isEmpty())
                        <div class="tw-empty">No transactions in this session yet.</div>
                    @else
                    <table class="tw-table" data-table>
                        <thead><tr>
                            <th>Time</th><th class="tw-col-ref">Receipt</th><th>Items</th><th>Method</th><th class="tw-col-op">Operator</th><th>Status</th><th class="num">Amount</th>
                        </tr></thead>
                        <tbody>
                        @foreach($rows as $r)
                            @php
                                $search = strtolower(implode(' ', array_filter([$r['ref'], $r['txn_ref'], $r['customer'], $r['contact'], implode(' ', $r['tickets'])])));
                                $muted = in_array($r['status'], ['failed', 'voided', 'refunded'], true);
                            @endphp
                            <tr class="tw-row{{ $r['type'] === 'attempt' ? ' is-attempt' : '' }}{{ $muted ? ' is-muted' : '' }}"
                                data-key="{{ $r['key'] }}" data-search="{{ $search }}" data-method="{{ $r['method_label'] }}" data-status="{{ $r['status'] }}"
                                data-ticket="{{ implode('|', $r['tickets']) }}" data-operator="{{ $r['operator'] }}" data-terminal="{{ $r['terminal'] }}" data-channel="{{ $r['channel'] }}"
                                @if($r['type'] === 'order') data-receipt="{{ route('admin.tickets.print', $r['id']) }}" @endif>
                                <td>{{ $r['at']->format('g:i a') }}@if($r['at']->toDateString() !== $today)<span class="tw-sub">{{ $r['at']->format('j M') }}</span>@endif</td>
                                <td class="tw-col-ref">{{ $r['type'] === 'order' ? $r['ref'] : 'Card attempt' }}@if($r['txn_ref'] && $r['type'] === 'order')<span class="tw-sub">{{ $r['txn_ref'] }}</span>@elseif($r['type'] !== 'order')<span class="tw-sub">{{ $r['ref'] }}</span>@endif</td>
                                <td>{{ $r['tickets'] ? implode(', ', $r['tickets']) : '—' }}<span class="tw-sub">{{ $r['customer'] }}</span></td>
                                <td>{{ $r['method_label'] }}@if($r['terminal'])<span class="tw-sub">{{ $r['terminal'] }}</span>@endif</td>
                                <td class="tw-col-op">{{ $r['operator'] ?: '—' }}</td>
                                <td><span class="tw-status tw-status--{{ $r['status'] }}">{{ $r['status_note'] ?? $statusLabels[$r['status']] }}</span></td>
                                <td class="num"><span class="tw-amt">{{ $money($r['amount']) }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="tw-empty" data-nomatch hidden>No transactions match these filters.</div>
                    @endif
                </div>
            </section>

            <section class="tw-card tw-recon" aria-label="Cash reconciliation">
                <div class="tw-card-head"><h3>Cash drawer</h3><span class="tw-count">{{ $currency }}</span></div>
                <form class="tw-recon-body" method="POST" action="{{ route('admin.cash-settlement.run') }}" data-settle-form>
                    @csrf
                    <input type="hidden" name="scope" value="tickets">
                    <input type="hidden" name="based_on_settlement" value="{{ $w['latestSettlementId'] }}">
                    <input type="hidden" name="amount_banked" data-banked-field>

                    <div class="tw-line"><span>Opening float</span><span>{{ $money($cash['opening']) }}</span></div>
                    <div class="tw-line"><span>Cash sales <small>{{ $sum['cash_count'] }}</small></span><span>+ {{ $money($cash['sales']) }}</span></div>
                    <div class="tw-line"><span>Cash refunds</span><span>− {{ $money($cash['refunds']) }}</span></div>
                    <div class="tw-line"><span>Cash added</span><span>+ {{ $money($cash['added']) }}</span></div>
                    <div class="tw-line"><span>Cash removed</span><span>− {{ $money($cash['removed']) }}</span></div>
                    <div class="tw-line tw-line--total"><span>Expected in drawer</span><span>{{ $money($cash['expected']) }}</span></div>

                    <div class="tw-field">
                        <label for="{{ $twId }}Count">Cash counted <button type="button" class="tw-link" data-act="count"><i class="bi bi-calculator"></i>Count by note &amp; coin</button></label>
                        <div class="tw-money"><span>{{ $currency ?: '$' }}</span><input id="{{ $twId }}Count" type="number" name="till_count" step="0.01" min="0" inputmode="decimal" placeholder="0.00" data-counted value="{{ old('till_count') }}" required></div>
                    </div>
                    <div class="tw-variance" data-variance><span>Difference</span><b>—</b></div>

                    <div class="tw-pair">
                        <div class="tw-field">
                            <label for="{{ $twId }}Float">Closing float</label>
                            <div class="tw-money tw-money--sm"><span>{{ $currency ?: '$' }}</span><input id="{{ $twId }}Float" type="number" step="0.01" min="0" inputmode="decimal" data-float value="{{ number_format($defaultFloat, 2, '.', '') }}"></div>
                        </div>
                        <div class="tw-field">
                            <label for="{{ $twId }}Remove">Cash to remove</label>
                            <div class="tw-money tw-money--sm"><span>{{ $currency ?: '$' }}</span><input id="{{ $twId }}Remove" type="number" step="0.01" min="0" inputmode="decimal" data-remove value="0.00"></div>
                        </div>
                    </div>

                    <div class="tw-field" data-note-wrap hidden>
                        <label for="{{ $twId }}Note">Reason for the difference</label>
                        <textarea id="{{ $twId }}Note" name="variance_note" class="tw-note" maxlength="1000" placeholder="e.g. change given short on one sale" data-note>{{ old('variance_note') }}</textarea>
                    </div>
                    @if(isset($errors))
                        @foreach(['variance_note', 'till_count', 'amount_banked'] as $f)
                            @error($f)<div class="tw-error">{{ $message }}</div>@enderror
                        @endforeach
                    @endif

                    <button type="button" class="tw-settle" data-act="settle" disabled><i class="bi bi-lock"></i>Close &amp; settle</button>
                    <div class="tw-foot">Settling locks these figures and starts a new session with the closing float.</div>
                </form>
            </section>
        </div>
    </div>

    {{-- ── Settlement history ─────────────────────────────────────────── --}}
    <div class="tw-tabpanel" data-panel="history">
        <section class="tw-card tw-full">
            <div class="tw-card-head"><h3>Settlement history</h3><span class="tw-count">{{ $w['settlements']->count() }} settlements</span></div>
            <div class="tw-scroll">
                @if(!($canViewCashHistory ?? false))
                    <div class="tw-empty">Past settlements aren't shown for your role. Last settled: {{ $lastSettled ? $lastSettled->format('j M Y, g:i a') : 'never' }}.</div>
                @elseif($w['settlements']->isEmpty())
                    <div class="tw-empty">No settlements yet — the first one starts from a float of {{ $currency }} 0.00.</div>
                @else
                <table class="tw-table">
                    <thead><tr><th>Settled</th><th>By</th><th class="num">Opening float</th><th class="num">Cash sales</th><th class="num">Expected</th><th class="num">Counted</th><th class="num">Difference</th><th class="num">Removed</th><th class="num">Float kept</th><th>Note</th></tr></thead>
                    <tbody>
                    @foreach($w['settlements'] as $s)
                        @php
                            $exp = (float) $s->opening_balance + (float) $s->cash_received;
                            $v = (float) ($s->variance ?? 0);
                            $vc = abs($v) < 0.01 ? 'tw-diff--ok' : ($v < 0 ? 'tw-diff--short' : 'tw-diff--over');
                        @endphp
                        <tr>
                            <td>{{ $s->created_at->format('j M Y') }}<span class="tw-sub">{{ $s->created_at->format('g:i a') }}</span></td>
                            <td>{{ $s->performedBy->name ?? '—' }}</td>
                            <td class="num">{{ $money($s->opening_balance) }}</td>
                            <td class="num">{{ $money($s->cash_received) }}</td>
                            <td class="num">{{ $money($exp) }}</td>
                            <td class="num">{{ $s->till_count !== null ? $money($s->till_count) : '—' }}</td>
                            <td class="num {{ $vc }}">{{ abs($v) < 0.01 ? 'Balanced' : ($v < 0 ? 'Short ' : 'Over ') . $money(abs($v)) }}</td>
                            <td class="num">{{ $money($s->amount_banked) }}</td>
                            <td class="num">{{ $money($s->closing_balance) }}</td>
                            <td><span class="tw-sub" style="max-width:220px" title="{{ $s->variance_note }}">{{ $s->variance_note ?: '' }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
            <div class="tw-note-bar">Read-only here. Settled figures can only be corrected from the Ticket console, and only on the most recent settlement.</div>
        </section>
    </div>

    {{-- ── Cash movements ─────────────────────────────────────────────── --}}
    <div class="tw-tabpanel" data-panel="movements">
        <section class="tw-card tw-full">
            <div class="tw-card-head"><h3>Cash movements</h3><span class="tw-count">{{ $w['movements']->count() }} entries</span></div>
            <div class="tw-scroll">
                @if(!($canViewCashHistory ?? false))
                    <div class="tw-empty">Cash movements aren't shown for your role.</div>
                @elseif($w['movements']->isEmpty())
                    <div class="tw-empty">No cash has been removed from this drawer yet.</div>
                @else
                <table class="tw-table">
                    <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Note</th><th>By</th><th class="num">Amount</th></tr></thead>
                    <tbody>
                    @foreach($w['movements'] as $m)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($m->banked_date)->format('j M Y') }}<span class="tw-sub">{{ $m->created_at->format('g:i a') }}</span></td>
                            <td><span class="tw-pill">Cash out · banked</span></td>
                            <td>{{ $m->reference ?: '—' }}</td>
                            <td>{{ $m->note ?: '—' }}</td>
                            <td>{{ $m->recordedBy->name ?? '—' }}</td>
                            <td class="num tw-amt">− {{ $money($m->amount) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
            <div class="tw-note-bar">Cash leaves the drawer when the till is settled. Recording cash in or out in the middle of a session isn't available at the counter yet.</div>
        </section>
    </div>

    {{-- ── Terminal reconciliation ────────────────────────────────────── --}}
    <div class="tw-tabpanel" data-panel="terminals">
        <section class="tw-card tw-full">
            <div class="tw-card-head"><h3>Terminal reconciliation</h3>
                @if($term['has_card'])
                    <span class="tw-count">{!! abs($term['difference']) < 0.01 ? '<span class="tw-pill tw-pill--ok">POS and terminal approvals match</span>' : '<span class="tw-pill tw-pill--warn">Difference ' . e($currency) . ' ' . $money($term['difference']) . '</span>' !!}</span>
                @endif
            </div>
            <div class="tw-scroll">
                @if(!$term['has_card'])
                    <div class="tw-empty">No card payments in this session.</div>
                @else
                <table class="tw-table">
                    <thead><tr><th>Terminal</th><th class="num">POS recorded</th><th class="num">Terminal approved</th><th class="num">Difference</th><th>Declined</th><th>Terminal settlement total</th></tr></thead>
                    <tbody>
                    @foreach($term['lines'] as $t)
                        <tr>
                            <td><b>{{ $t['terminal'] }}</b></td>
                            <td class="num">{{ $money($t['pos_total']) }}<span class="tw-sub">{{ $t['pos_count'] }} sales</span></td>
                            <td class="num">{{ $t['difference'] === null ? '—' : $money($t['approved_total']) }}<span class="tw-sub">{{ $t['approved_count'] }} approved{{ $t['refund_count'] ? ' · ' . $t['refund_count'] . ' refunded' : '' }}</span></td>
                            <td class="num">
                                @if($t['difference'] === null)<span class="tw-pill">Keyed in — nothing to match</span>
                                @elseif(abs($t['difference']) < 0.01)<span class="tw-pill tw-pill--ok">Matched</span>
                                @else<span class="tw-pill tw-pill--warn">{{ $t['difference'] > 0 ? '+' : '−' }}{{ $money(abs($t['difference'])) }}</span>@endif
                            </td>
                            <td>{{ $t['declined_count'] ?: '—' }}</td>
                            <td><span class="tw-pill">Not reported by terminal</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
            <div class="tw-note-bar">“Terminal approved” is every approval the terminal sent back to sievesPOS. The terminals don't send their own end-of-day settlement totals, so check those on the terminal's settlement printout.</div>
        </section>
    </div>
</div>

{{-- ── Sheets ──────────────────────────────────────────────────────────── --}}
<div class="tw-scrim" data-scrim></div>

<aside class="tw-drawer" data-sheet="count" aria-label="Count cash" aria-hidden="true">
    <div class="tw-sheet-head"><h3>Count cash</h3><button type="button" class="tw-x" data-close aria-label="Close">×</button></div>
    <div class="tw-sheet-body" data-dens></div>
    <div class="tw-sheet-foot">
        <div class="tw-den-total">Total counted<b data-den-total>0.00</b></div>
        <button type="button" class="tw-btn" data-act="den-reset">Reset</button>
        <button type="button" class="tw-btn tw-btn-primary" data-act="den-use">Use this total</button>
    </div>
</aside>

<div class="tw-dialog" data-sheet="confirm" role="dialog" aria-modal="true" aria-label="Confirm settlement">
    <div class="tw-sheet-head"><h3>Close and settle this session?</h3><button type="button" class="tw-x" data-close aria-label="Close">×</button></div>
    <div class="tw-sheet-body">
        <div class="tw-confirm-row"><span>Expected in drawer</span><span>{{ $currency }} {{ $money($cash['expected']) }}</span></div>
        <div class="tw-confirm-row"><span>Cash counted</span><span data-c="counted"></span></div>
        <div class="tw-confirm-row"><span>Cash variance</span><span data-c="variance"></span></div>
        <div class="tw-confirm-row"><span>Terminal variance</span><span>
            @if(!$term['has_card'])No card payments
            @elseif(abs($term['difference']) < 0.01)<span class="tw-diff--ok">Matched</span>
            @else<span class="tw-diff--over">{{ $currency }} {{ $money($term['difference']) }}</span>@endif
        </span></div>
        <div class="tw-confirm-row"><span>Float kept in drawer</span><span data-c="float"></span></div>
        <div class="tw-confirm-row" style="border-bottom:0"><span>Cash removed to bank</span><span data-c="remove"></span></div>
        <p class="tw-foot" style="text-align:left">Once settled, these figures are locked and the next session opens with the float above.</p>
    </div>
    <div class="tw-sheet-foot">
        <button type="button" class="tw-btn" data-close style="flex:1;justify-content:center;height:48px">Go back</button>
        <button type="button" class="tw-btn tw-btn-primary" data-act="confirm" style="flex:1.4;justify-content:center;height:48px"><i class="bi bi-lock"></i>Settle now</button>
    </div>
</div>

<div class="tw-dialog tw-dialog--wide" data-sheet="receipt" role="dialog" aria-modal="true" aria-label="Order">
    <div class="tw-sheet-head"><h3 data-r="title">Order</h3><div style="display:flex;gap:8px"><a class="tw-btn" data-r="print" target="_blank" href="#"><i class="bi bi-printer"></i>Print receipt</a><button type="button" class="tw-x" data-close aria-label="Close">×</button></div></div>
    <div class="tw-receipt">
        <div class="tw-receipt-detail" data-r="detail"></div>
        <div class="tw-receipt-frame"><iframe title="Receipt" src="about:blank" data-r="frame"></iframe></div>
    </div>
</div>

<script type="application/json" data-tw-rows>{!! json_encode($jsRows, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script type="application/json" data-tw-report>{!! json_encode($jsReport, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</div>

<script>
(function () {
    const root = document.getElementById(@json($twId));
    if (!root) { return; }
    const $ = (s, el) => (el || root).querySelector(s);
    const $$ = (s, el) => Array.from((el || root).querySelectorAll(s));
    const CUR = @json($currency);
    const EXPECTED = {{ json_encode((float) $cash['expected']) }};
    const rows = JSON.parse($('[data-tw-rows]').textContent || '[]');
    const report = JSON.parse($('[data-tw-report]').textContent || '{}');
    const byKey = Object.fromEntries(rows.map(r => [r.key, r]));
    const money = n => (Math.round(n * 100) / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = v => { const n = parseFloat(v); return isNaN(n) ? null : Math.round(n * 100) / 100; };

    /* Tabs — remembered across the refresh the Till view does each time it opens. */
    function showTab(name) {
        $$('.tw-tab').forEach(t => t.setAttribute('aria-selected', String(t.dataset.tab === name)));
        $$('.tw-tabpanel').forEach(p => p.classList.toggle('is-active', p.dataset.panel === name));
        window.__tillTab = name;
    }
    $$('.tw-tab').forEach(t => t.addEventListener('click', () => showTab(t.dataset.tab)));
    if (window.__tillTab) { showTab(window.__tillTab); }

    /* Filters */
    const table = $('[data-table]');
    const filters = $$('[data-f]');
    function applyFilters() {
        if (!table) { return; }
        const f = {};
        filters.forEach(el => { f[el.dataset.f] = el.value.trim(); el.classList.toggle('is-set', el.tagName === 'SELECT' && !!el.value); });
        const q = (f.q || '').toLowerCase();
        let shown = 0;
        $$('tr.tw-row', table).forEach(tr => {
            const d = tr.dataset;
            const ok = (!q || d.search.includes(q))
                && (!f.method || d.method === f.method)
                && (!f.status || d.status === f.status)
                && (!f.ticket || d.ticket.split('|').includes(f.ticket))
                && (!f.operator || d.operator === f.operator)
                && (!f.terminal || d.terminal === f.terminal)
                && (!f.channel || d.channel === f.channel);
            tr.hidden = !ok;
            if (ok) { shown++; }
        });
        const total = rows.length;
        $('[data-count]').textContent = shown === total ? total + ' transactions' : shown + ' of ' + total;
        $('[data-nomatch]').hidden = shown > 0;
        $('[data-act="clear"]').classList.toggle('is-on', filters.some(el => el.value));
    }
    filters.forEach(el => el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', applyFilters));
    $('[data-act="clear"]')?.addEventListener('click', () => { filters.forEach(el => { el.value = ''; }); applyFilters(); });

    /* Sheets */
    const scrim = $('[data-scrim]');
    let openSheet = null;
    function open(name) {
        close();
        openSheet = $('[data-sheet="' + name + '"]');
        openSheet.classList.add('is-open');
        openSheet.setAttribute('aria-hidden', 'false');
        scrim.classList.add('is-open');
    }
    function close() {
        if (!openSheet) { return; }
        openSheet.classList.remove('is-open');
        openSheet.setAttribute('aria-hidden', 'true');
        if (openSheet.dataset.sheet === 'receipt') { $('[data-r="frame"]').src = 'about:blank'; }
        openSheet = null;
        scrim.classList.remove('is-open');
    }
    scrim.addEventListener('click', close);
    $$('[data-close]').forEach(b => b.addEventListener('click', close));
    root.addEventListener('keydown', e => { if (e.key === 'Escape') { close(); } });

    /* Receipt: click an order row */
    table?.addEventListener('click', e => {
        const tr = e.target.closest('tr.tw-row');
        if (!tr || !tr.dataset.receipt) { return; }
        const r = byKey[tr.dataset.key];
        $('[data-r="title"]').textContent = 'Order ' + r.ref;
        $('[data-r="print"]').href = tr.dataset.receipt;
        $('[data-r="detail"]').innerHTML =
            [['Time', r.at], ['Customer', r.customer + (r.contact ? ' · ' + r.contact : '')], ['Method', r.method + (r.terminal ? ' · ' + r.terminal : '')],
             ['Reference', r.txn || '—'], ['Operator', r.operator || '—'], ['Status', r.status]]
                .map(([k, v]) => '<div class="tw-confirm-row"><span style="color:#64748B">' + k + '</span><span>' + esc(v) + '</span></div>').join('')
            + '<div class="tw-den-group">Items</div>'
            + r.items.map(i => '<div class="tw-confirm-row"><span>' + esc(i.name) + ' <span style="color:#94A3B8">×' + i.qty + '</span></span><span>' + money(i.total) + '</span></div>').join('')
            + '<div class="tw-confirm-row" style="border:0;font-size:17px"><span>Total</span><span>' + esc(CUR) + ' ' + money(r.amount) + '</span></div>';
        $('[data-r="frame"]').src = tr.dataset.receipt;
        open('receipt');
    });

    /* Cash drawer maths */
    const counted = $('[data-counted]'), floatEl = $('[data-float]'), removeEl = $('[data-remove]');
    const banked = $('[data-banked-field]'), note = $('[data-note]'), noteWrap = $('[data-note-wrap]');
    const varianceEl = $('[data-variance]'), settleBtn = $('[data-act="settle"]');
    const defaultFloat = num(floatEl.value) || 0;

    function refresh(source) {
        const c = num(counted.value);
        if (c === null) {
            varianceEl.className = 'tw-variance';
            varianceEl.innerHTML = '<span>Difference</span><b>—</b>';
            noteWrap.hidden = true; note.required = false;
            settleBtn.disabled = true;
            return;
        }
        // Keep float + removed = counted; whichever box was typed in wins.
        if (source === 'remove') {
            const r = Math.min(Math.max(num(removeEl.value) || 0, 0), c);
            floatEl.value = (c - r).toFixed(2);
        } else {
            let fl = source === 'float' ? (num(floatEl.value) || 0) : Math.min(defaultFloat, c);
            fl = Math.min(Math.max(fl, 0), c);
            if (source !== 'float') { floatEl.value = fl.toFixed(2); }
            removeEl.value = (c - fl).toFixed(2);
        }
        banked.value = (num(removeEl.value) || 0).toFixed(2);

        const v = Math.round((c - EXPECTED) * 100) / 100;
        const off = Math.abs(v) >= 0.01;
        varianceEl.className = 'tw-variance ' + (!off ? 'is-ok' : (v < 0 ? 'is-short' : 'is-over'));
        varianceEl.innerHTML = !off ? '<span><i class="bi bi-check-circle-fill me-1"></i>Balanced</span><b>0.00</b>'
            : '<span>' + (v < 0 ? 'Short' : 'Over') + '</span><b>' + (v < 0 ? '−' : '+') + money(Math.abs(v)) + '</b>';
        noteWrap.hidden = !off; note.required = off;
        settleBtn.disabled = off && !note.value.trim();
    }
    counted.addEventListener('input', () => refresh('counted'));
    [counted, floatEl, removeEl].forEach(el => el.addEventListener('blur', () => { const n = num(el.value); if (n !== null) { el.value = n.toFixed(2); } }));
    floatEl.addEventListener('input', () => refresh('float'));
    removeEl.addEventListener('input', () => refresh('remove'));
    note.addEventListener('input', () => refresh('note'));
    refresh('counted');

    /* Denomination counter (Australian notes and coins) */
    const DENS = [['Notes', [100, 50, 20, 10, 5]], ['Coins', [2, 1, 0.5, 0.2, 0.1, 0.05]]];
    const denLabel = d => d >= 1 ? '$' + d : (d * 100) + 'c';
    $('[data-dens]').innerHTML = DENS.map(([g, list]) => '<div class="tw-den-group">' + g + '</div>' + list.map(d =>
        '<div class="tw-den" data-den="' + d + '"><div class="tw-den-label">' + denLabel(d) + '</div>'
        + '<div class="tw-stepper"><button type="button" data-step="-1" aria-label="One less ' + denLabel(d) + '">−</button>'
        + '<input type="number" min="0" inputmode="numeric" value="0" aria-label="Number of ' + denLabel(d) + '">'
        + '<button type="button" data-step="1" aria-label="One more ' + denLabel(d) + '">+</button></div>'
        + '<div class="tw-den-sub">0.00</div></div>').join('')).join('');
    function denTotal() {
        let t = 0;
        $$('.tw-den').forEach(r => {
            const n = Math.max(parseInt($('input', r).value, 10) || 0, 0);
            const sub = Math.round(n * parseFloat(r.dataset.den) * 100) / 100;
            $('.tw-den-sub', r).textContent = money(sub);
            t += sub;
        });
        $('[data-den-total]').textContent = esc(CUR) + ' ' + money(t);
        return Math.round(t * 100) / 100;
    }
    $('[data-dens]').addEventListener('click', e => {
        const b = e.target.closest('[data-step]');
        if (!b) { return; }
        const input = $('input', b.closest('.tw-den'));
        input.value = Math.max((parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10), 0);
        denTotal();
    });
    $('[data-dens]').addEventListener('input', denTotal);
    $('[data-act="den-reset"]').addEventListener('click', () => { $$('.tw-den input').forEach(i => { i.value = 0; }); denTotal(); });
    $('[data-act="den-use"]').addEventListener('click', () => {
        counted.value = denTotal().toFixed(2);
        close();
        showTab('session');
        refresh('counted');
    });
    denTotal();

    /* Close & settle: summary first, one submit only */
    const form = $('[data-settle-form]');
    settleBtn.addEventListener('click', () => {
        if (!form.reportValidity()) { return; }
        const c = num(counted.value), v = Math.round((c - EXPECTED) * 100) / 100;
        $('[data-c="counted"]').textContent = CUR + ' ' + money(c);
        $('[data-c="variance"]').innerHTML = Math.abs(v) < 0.01 ? '<span class="tw-diff--ok">Balanced</span>'
            : '<span class="' + (v < 0 ? 'tw-diff--short' : 'tw-diff--over') + '">' + (v < 0 ? 'Short ' : 'Over ') + esc(CUR) + ' ' + money(Math.abs(v)) + '</span>';
        $('[data-c="float"]').textContent = CUR + ' ' + money(num(floatEl.value) || 0);
        $('[data-c="remove"]').textContent = CUR + ' ' + money(num(removeEl.value) || 0);
        open('confirm');
    });
    $('[data-act="confirm"]').addEventListener('click', function () {
        if (form.dataset.sent) { return; }
        form.dataset.sent = '1';
        this.disabled = true;
        settleBtn.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Settling…';
        try { sessionStorage.setItem('posReturnView', 'till'); } catch (e) {}
        form.submit();
    });

    /* Actions */
    $$('[data-act="count"]').forEach(b => b.addEventListener('click', () => open('count')));

    $('[data-act="export"]').addEventListener('click', () => {
        const visible = new Set($$('tr.tw-row', table || root).filter(tr => !tr.hidden).map(tr => tr.dataset.key));
        const cell = v => '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
        const lines = [['Time', 'Receipt', 'Reference', 'Customer', 'Contact', 'Tickets', 'Method', 'Terminal', 'Operator', 'Status', 'Amount'].map(cell).join(',')];
        rows.filter(r => visible.has(r.key)).forEach(r => lines.push([r.at, r.ref, r.txn, r.customer, r.contact, r.tickets.join('; '), r.method, r.terminal, r.operator, r.status, r.amount.toFixed(2)].map(cell).join(',')));
        const blob = new Blob([lines.join('\r\n')], { type: 'text/csv' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'till-session-' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    });

    $('[data-act="print"]').addEventListener('click', () => {
        const s = report.summary, c = report.cash, cur = esc(report.currency);
        const counts = num(counted.value);
        const line = (k, v, b) => '<tr' + (b ? ' class="b"' : '') + '><td>' + k + '</td><td class="r">' + v + '</td></tr>';
        const term = report.terminals.lines.map(t => line(esc(t.terminal), money(t.pos_total) + ' / ' + (t.difference === null ? '—' : money(t.approved_total)))).join('');
        const html = '<!doctype html><html><head><meta charset="utf-8"><title>Till report</title><style>'
            + 'body{font-family:Inter,system-ui,sans-serif;color:#0f172a;margin:24px;font-size:13px}h1{font-size:18px;margin:0 0 4px}p{margin:0 0 14px;color:#64748b}'
            + 'h2{font-size:13px;margin:18px 0 6px;text-transform:uppercase;letter-spacing:.05em;color:#475569}table{width:100%;max-width:520px;border-collapse:collapse}'
            + 'td{padding:5px 0;border-bottom:1px solid #e2e8f0}.r{text-align:right;font-variant-numeric:tabular-nums}.b td{font-weight:700}</style></head><body>'
            + '<h1>Till report — ' + esc(report.register) + '</h1><p>Session since ' + esc(report.since || '—') + ' · printed ' + esc(report.printed) + ' by ' + esc(report.operator) + '</p>'
            + '<h2>Collections (' + cur + ')</h2><table>' + line('Cash (' + s.cash_count + ')', money(s.cash)) + line('EFTPOS (' + s.eftpos_count + ')', money(s.eftpos))
            + line('Other (' + s.other_count + ')', money(s.other)) + line('Refunds (' + s.refunds_count + ')', money(s.refunds)) + line('Net collections', money(s.net), true) + '</table>'
            + '<h2>Cash drawer (' + cur + ')</h2><table>' + line('Opening float', money(c.opening)) + line('Cash sales', money(c.sales)) + line('Cash refunds', money(c.refunds))
            + line('Cash added', money(c.added)) + line('Cash removed', money(c.removed)) + line('Expected in drawer', money(c.expected), true)
            + (counts === null ? '' : line('Counted', money(counts)) + line('Difference', money(counts - c.expected), true)) + '</table>'
            + (term ? '<h2>Card terminals — POS / terminal approved (' + cur + ')</h2><table>' + term + '</table>' : '')
            + '<script>window.onload=function(){window.print();}<\/script></body></html>';
        const win = window.open('', '_blank');
        if (!win) { return; }
        win.document.open(); win.document.write(html); win.document.close();
    });

    applyFilters();
})();
</script>
