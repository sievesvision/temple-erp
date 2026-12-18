{{-- The counter's Cash & Settlement screen (Ticket POS → Till). Rendered by
     cash-settlement-pane.blade.php for context 'pos' + scope 'tickets', both on page load
     and by the pane endpoint every time the Till view opens, so it is self-contained:
     its own styles and script, nothing global that would pile up on refresh.

     One screen, no tabs: totals across the top, the session's transactions on the left,
     the cash drawer on the right with Cash out (a banking entry) and Close & settle, and
     the last few settlements as a read-only summary underneath.

     Figures: TillWorkspace::build() — the cash lines are CashSettlementService::preview()
     unchanged; expected = CashSettlementService::expectedInTill(), the same figure
     runSettlement() checks the count against. Close & settle posts till_count /
     amount_banked / variance_note plus based_on_settlement, so a second submit (or a stale
     screen) can't settle an already-closed session. Cash out posts to
     admin.cash-settlement.recordBanking with from_drawer=1.
     Expects (from the pane): $canViewCashHistory, $temple. --}}
@php
    $w = \App\Services\TillWorkspace::build((bool) ($canViewCashHistory ?? false));
    $currency = $temple['currency'] ?? '';
    $sym = in_array(strtoupper(trim($currency)), ['', 'AUD', 'A$', '$'], true) ? '$' : trim($currency) . ' ';
    $money = fn ($n) => number_format((float) $n, 2);
    $rows = $w['rows'];
    $cash = $w['cash'];
    $sum = $w['summary'];
    $term = $w['terminals'];
    $cashOuts = $w['cashOuts'];
    $register = request()->attributes->get('register');
    $today = now()->toDateString();
    $statusLabels = ['successful' => 'Successful', 'pending' => 'Pending', 'failed' => 'Failed', 'refunded' => 'Refunded', 'voided' => 'Voided'];
    $issues = $rows->where('status', '!=', 'successful')->count();
    $lastSettled = $w['since'];
    $sessionStart = $w['sessionStart'];
    $defaultFloat = min($cash['opening'], max($cash['expected'], 0));
    $groupTotal = max($sum['cash'] + $sum['eftpos'] + $sum['other'], 0.01);
    $pct = fn ($n) => round(100 * $n / $groupTotal, 1);
    $termOk = !$term['has_card'] || abs((float) $term['difference']) < 0.01;
    $twId = 'tw' . substr(md5((string) microtime(true)), 0, 6);
    $jsRows = $rows->map(fn ($r) => [
        'key' => $r['key'], 'ref' => $r['type'] === 'order' ? $r['ref'] : 'Card attempt', 'txn' => $r['txn_ref'], 'at' => $r['at']->format('Y-m-d H:i'),
        'customer' => $r['customer'], 'contact' => $r['contact'], 'method' => $r['method_label'], 'terminal' => $r['terminal'], 'operator' => $r['operator'],
        'status' => $r['status_note'] ?? $statusLabels[$r['status']], 'items' => $r['items'], 'tickets' => $r['tickets'], 'amount' => $r['amount'],
    ])->values();
    $jsReport = [
        'currency' => $currency, 'register' => $register->name ?? 'Front counter', 'operator' => auth()->user()->name ?? '',
        'since' => $sessionStart?->format('j M Y, g:i a'), 'printed' => now()->format('j M Y, g:i a'),
        'summary' => $sum, 'cash' => $cash, 'terminals' => $term,
    ];
@endphp

<div class="tw" id="{{ $twId }}" data-tw>
<style>
    .tw { --tw-green: #173F33; --tw-green-2: #1F5143; --tw-line: #E3E7E5; --tw-soft: #F6F8F7; --tw-muted: #6B7770; --tw-ink: #15201B;
          --tw-ok: #15803D; --tw-ok-bg: #EEF8F1; --tw-bad: #B42318; --tw-bad-bg: #FDF1EF; --tw-warn: #B45309; --tw-warn-bg: #FEF6E7;
          flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 14px; padding: 16px 20px; background: #F2F4F3; color: var(--tw-ink);
          font-variant-numeric: tabular-nums; overflow: hidden; }
    .tw *, .tw *::before, .tw *::after { box-sizing: border-box; }
    .tw :where(button, input, select, textarea) { font-family: inherit; }

    /* Header */
    .tw-head { flex: none; display: flex; align-items: center; gap: 14px; }
    .tw-head h2 { margin: 0; font-size: 19px; font-weight: 800; letter-spacing: -0.01em; }
    .tw-head p { margin: 1px 0 0; font-size: 12.5px; color: var(--tw-muted); }
    .tw-head-right { margin-left: auto; display: flex; align-items: center; gap: 8px; }
    .tw-open { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: var(--tw-green); background: #E3EFE9; padding: 5px 10px; border-radius: 99px; white-space: nowrap; }
    .tw-open::before { content: ''; width: 7px; height: 7px; border-radius: 99px; background: #22A05B; }
    .tw-icon-btn { width: 38px; height: 38px; border-radius: 10px; border: 1px solid var(--tw-line); background: #fff; color: #44514A; cursor: pointer; font-size: 16px; display: inline-flex; align-items: center; justify-content: center; }
    .tw-icon-btn:hover { background: var(--tw-soft); }

    /* Totals */
    .tw-cards { flex: none; display: grid; grid-template-columns: 1.25fr 1fr 1fr 1fr; gap: 12px; }
    .tw-kpi { background: #fff; border: 1px solid var(--tw-line); border-radius: 14px; padding: 12px 16px; min-width: 0; }
    .tw-kpi-label { font-size: 12.5px; color: var(--tw-muted); display: flex; justify-content: space-between; gap: 8px; }
    .tw-kpi-value { font-size: 24px; font-weight: 800; letter-spacing: -0.02em; margin-top: 2px; white-space: nowrap; }
    .tw-kpi-sub { font-size: 12px; color: var(--tw-muted); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .tw-kpi--net { background: var(--tw-green); border-color: var(--tw-green); color: #fff; }
    .tw-kpi--net .tw-kpi-label, .tw-kpi--net .tw-kpi-sub { color: rgba(255,255,255,.72); }
    .tw-kpi--net .tw-kpi-value { font-size: 26px; }
    .tw-mix { display: flex; height: 5px; border-radius: 99px; overflow: hidden; background: rgba(255,255,255,.15); margin-top: 8px; }
    .tw-mix i { display: block; height: 100%; }
    .tw-kpi-sub .is-warn { color: var(--tw-warn); font-weight: 600; }
    .tw-kpi-sub .is-ok { color: var(--tw-ok); }

    /* Main split */
    .tw-split { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0, 65fr) minmax(340px, 35fr); gap: 14px; }
    .tw-card { background: #fff; border: 1px solid var(--tw-line); border-radius: 14px; display: flex; flex-direction: column; min-height: 0; overflow: hidden; }
    .tw-card-head { flex: none; display: flex; align-items: center; gap: 10px; padding: 14px 16px 10px; }
    .tw-card-head h3 { margin: 0; font-size: 15px; font-weight: 750; }
    .tw-count { margin-left: auto; font-size: 12.5px; color: var(--tw-muted); }

    .tw-tools { flex: none; display: flex; align-items: center; gap: 8px; padding: 0 16px 12px; }
    .tw-search { position: relative; flex: 1; min-width: 0; }
    .tw-search i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #9AA59F; font-size: 14px; }
    .tw-search input { width: 100%; height: 38px; border: 1px solid transparent; border-radius: 9px; padding: 0 10px 0 33px; font-size: 13.5px; background: var(--tw-soft); }
    .tw-search input:focus { outline: none; background: #fff; border-color: var(--tw-green-2); }
    .tw-chips { display: flex; gap: 4px; flex: none; }
    .tw-chip { height: 38px; padding: 0 13px; border-radius: 9px; border: 1px solid var(--tw-line); background: #fff; color: #44514A; font-size: 13px; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .tw-chip[aria-pressed="true"] { background: #E3EFE9; border-color: #C5DDD1; color: var(--tw-green); }
    .tw-chip b { font-weight: 700; color: var(--tw-warn); margin-left: 3px; }

    .tw-scroll { flex: 1; min-height: 0; overflow: auto; }
    .tw-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    .tw-table th { position: sticky; top: 0; z-index: 1; background: var(--tw-soft); text-align: left; font-size: 12px; font-weight: 600; color: var(--tw-muted); padding: 8px 16px; white-space: nowrap; }
    .tw-table td { padding: 9px 16px; border-bottom: 1px solid #EEF1EF; vertical-align: middle; }
    .tw-table .num { text-align: right; white-space: nowrap; }
    .tw-table tr.tw-row { cursor: pointer; }
    .tw-table tr.tw-row:hover td { background: #FAFBFA; }
    .tw-table tr.tw-row.is-attempt { cursor: default; }
    .tw-table tr.tw-row.is-muted td { color: #9AA59F; }
    .tw-table tr.tw-row.is-muted .tw-amt { text-decoration: line-through; }
    .tw-time { white-space: nowrap; color: #44514A; }
    .tw-sub { display: block; font-size: 12px; color: var(--tw-muted); margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 280px; }
    .tw-amt { font-weight: 700; }
    .tw-status { display: inline-block; font-size: 11.5px; font-weight: 650; padding: 1px 7px; border-radius: 99px; margin-left: 6px; white-space: nowrap; }
    .tw-status--pending { color: var(--tw-warn); background: var(--tw-warn-bg); }
    .tw-status--failed { color: var(--tw-bad); background: var(--tw-bad-bg); }
    .tw-status--refunded { color: #6D28D9; background: #F3EEFE; }
    .tw-status--voided { color: #6B7280; background: #F1F3F2; }
    .tw-empty { padding: 48px 20px; text-align: center; color: var(--tw-muted); font-size: 14px; }

    /* Right column */
    .tw-side { min-height: 0; overflow: auto; display: flex; flex-direction: column; gap: 14px; }
    .tw-side .tw-card { flex: none; overflow: visible; }
    .tw-recon { padding: 0 16px 16px; display: flex; flex-direction: column; }
    .tw-line { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; padding: 5px 0; font-size: 13.5px; color: #44514A; }
    .tw-line span:last-child { font-weight: 600; color: var(--tw-ink); white-space: nowrap; }
    .tw-line--sub { padding: 0 0 4px 12px; font-size: 12px; color: var(--tw-muted); }
    .tw-line--sub span:last-child { font-weight: 500; color: var(--tw-muted); }
    .tw-line--total { margin-top: 6px; padding-top: 10px; border-top: 1px solid var(--tw-line); font-weight: 700; color: var(--tw-ink); font-size: 14.5px; }
    .tw-line--total span:last-child { font-size: 22px; font-weight: 800; letter-spacing: -0.02em; }
    .tw-field-label { display: flex; justify-content: space-between; align-items: center; margin: 12px 0 6px; font-size: 12.5px; font-weight: 600; color: #44514A; }
    .tw-link { border: 0; background: none; color: var(--tw-green-2); font-weight: 650; font-size: 12.5px; padding: 0; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; }
    .tw-money { display: flex; align-items: center; height: 48px; border: 1px solid #CFD6D2; border-radius: 10px; background: var(--tw-soft); overflow: hidden; }
    .tw-money:focus-within { border-color: var(--tw-green-2); background: #fff; box-shadow: 0 0 0 3px rgba(31,81,67,.12); }
    .tw-money span { padding: 0 4px 0 14px; color: var(--tw-muted); font-weight: 600; font-size: 16px; }
    .tw-money input { flex: 1; min-width: 0; border: 0; outline: none; height: 100%; padding: 0 14px 0 4px; font-size: 20px; font-weight: 700; text-align: right; font-variant-numeric: tabular-nums; background: transparent; -moz-appearance: textfield; }
    .tw-money input::-webkit-outer-spin-button, .tw-money input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .tw-money--sm { height: 42px; }
    .tw-money--sm input { font-size: 16px; }
    .tw-variance { display: flex; justify-content: space-between; align-items: baseline; padding: 10px 0 2px; font-size: 13.5px; font-weight: 600; color: var(--tw-muted); }
    .tw-variance b { font-size: 18px; font-weight: 800; }
    .tw-variance.is-ok { color: var(--tw-ok); }
    .tw-variance.is-short { color: var(--tw-bad); }
    .tw-variance.is-over { color: var(--tw-warn); }
    .tw-note { width: 100%; margin-top: 8px; border: 1px solid #CFD6D2; border-radius: 10px; padding: 8px 10px; font-size: 13.5px; resize: vertical; min-height: 54px; }
    .tw-note:focus { outline: none; border-color: var(--tw-green-2); }
    .tw-error { color: var(--tw-bad); font-size: 12.5px; margin-top: 6px; }
    .tw-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 42px; padding: 0 14px; border-radius: 10px; border: 1px solid var(--tw-line); background: #fff; color: #2C3832; font-weight: 650; font-size: 13.5px; cursor: pointer; white-space: nowrap; text-decoration: none; }
    .tw-btn:hover { background: var(--tw-soft); color: #2C3832; }
    .tw-btn-primary { background: var(--tw-green); border-color: var(--tw-green); color: #fff; }
    .tw-btn-primary:hover { background: var(--tw-green-2); color: #fff; }
    .tw-btn:disabled { background: #D5DBD8; border-color: #D5DBD8; color: #fff; cursor: not-allowed; }
    .tw-recon-actions { display: grid; grid-template-columns: 1fr; gap: 8px; margin-top: 14px; }
    .tw-settle { height: 50px; font-size: 15.5px; }

    .tw-hist { padding: 0 16px 10px; }
    .tw-hist-row { display: grid; grid-template-columns: 1fr auto auto; align-items: center; gap: 12px; padding: 8px 0; border-top: 1px solid #EEF1EF; font-size: 13px; }
    .tw-hist-row small { display: block; font-size: 11.5px; color: var(--tw-muted); }
    .tw-pill { display: inline-block; font-size: 11.5px; font-weight: 650; padding: 2px 8px; border-radius: 99px; white-space: nowrap; }
    .tw-pill--ok { background: var(--tw-ok-bg); color: var(--tw-ok); }
    .tw-pill--short { background: var(--tw-bad-bg); color: var(--tw-bad); }
    .tw-pill--over { background: var(--tw-warn-bg); color: var(--tw-warn); }
    .tw-diff--ok { color: var(--tw-ok); font-weight: 650; }
    .tw-diff--short { color: var(--tw-bad); font-weight: 700; }
    .tw-diff--over { color: var(--tw-warn); font-weight: 700; }

    /* Sheets: count drawer, dialogs. Under the EFT modal (1000). */
    .tw-scrim { position: fixed; inset: 0; background: rgba(16,24,20,.42); z-index: 985; display: none; }
    .tw-scrim.is-open { display: block; }
    .tw-drawer { position: fixed; top: 0; right: 0; bottom: 0; width: min(420px, 100vw); background: #fff; z-index: 990; display: flex; flex-direction: column; transform: translateX(100%); transition: transform .2s ease; box-shadow: -8px 0 30px rgba(16,24,20,.12); }
    .tw-drawer.is-open { transform: none; }
    .tw-dialog { position: fixed; left: 50%; top: 50%; transform: translate(-50%, -50%); width: min(460px, calc(100vw - 24px)); max-height: calc(100vh - 24px); background: #fff; border-radius: 16px; z-index: 990; display: none; flex-direction: column; overflow: hidden; box-shadow: 0 20px 50px rgba(16,24,20,.25); }
    .tw-dialog.is-open { display: flex; }
    .tw-dialog--wide { width: min(860px, calc(100vw - 24px)); height: min(680px, calc(100vh - 24px)); }
    .tw-sheet-head { flex: none; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 18px; border-bottom: 1px solid var(--tw-line); }
    .tw-sheet-head h3 { margin: 0; font-size: 16px; font-weight: 750; }
    .tw-x { width: 36px; height: 36px; border-radius: 9px; border: 1px solid var(--tw-line); background: #fff; color: #44514A; cursor: pointer; font-size: 18px; line-height: 1; }
    .tw-sheet-body { flex: 1; min-height: 0; overflow: auto; padding: 8px 18px 14px; }
    .tw-sheet-foot { flex: none; padding: 14px 18px; border-top: 1px solid var(--tw-line); display: flex; gap: 10px; align-items: center; }
    .tw-sheet-foot .tw-btn { flex: 1; height: 48px; }
    .tw-den { display: grid; grid-template-columns: 70px 1fr 90px; align-items: center; gap: 10px; padding: 6px 0; border-bottom: 1px solid #EEF1EF; }
    .tw-den-label { font-weight: 700; font-size: 15px; }
    .tw-stepper { display: flex; align-items: center; border: 1px solid #CFD6D2; border-radius: 10px; overflow: hidden; width: fit-content; }
    .tw-stepper button { width: 42px; height: 42px; border: 0; background: var(--tw-soft); font-size: 18px; cursor: pointer; color: var(--tw-ink); }
    .tw-stepper input { width: 52px; height: 42px; border: 0; text-align: center; font-weight: 700; font-size: 15px; outline: none; -moz-appearance: textfield; }
    .tw-stepper input::-webkit-outer-spin-button, .tw-stepper input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .tw-den-sub { text-align: right; font-weight: 600; color: #44514A; }
    .tw-den-group { font-size: 11.5px; font-weight: 700; color: var(--tw-muted); text-transform: uppercase; letter-spacing: .05em; margin: 12px 0 2px; }
    .tw-den-total { flex: 1.2 !important; font-size: 13px; color: var(--tw-muted); }
    .tw-den-total b { display: block; font-size: 22px; color: var(--tw-ink); }
    .tw-confirm-row { display: flex; justify-content: space-between; gap: 10px; padding: 9px 0; border-bottom: 1px solid #EEF1EF; font-size: 14px; }
    .tw-confirm-row span:last-child { font-weight: 700; }
    .tw-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .tw-pair > * { min-width: 0; }
    .tw-input { width: 100%; height: 42px; border: 1px solid #CFD6D2; border-radius: 10px; padding: 0 12px; font-size: 14px; }
    .tw-input:focus { outline: none; border-color: var(--tw-green-2); }
    .tw-help { font-size: 12px; color: var(--tw-muted); margin-top: 10px; }
    .tw-receipt { flex: 1; min-height: 0; display: grid; grid-template-columns: 1fr 340px; }
    .tw-receipt-detail { padding: 14px 18px; overflow: auto; }
    .tw-receipt-frame { background: #EEF1EF; border-left: 1px solid var(--tw-line); }
    .tw-receipt-frame iframe { width: 100%; height: 100%; border: 0; display: block; }

    @media (max-width: 1200px) {
        .tw-kpi-value { font-size: 20px; }
        .tw-kpi--net .tw-kpi-value { font-size: 22px; }
        .tw-split { grid-template-columns: minmax(0, 60fr) minmax(320px, 40fr); }
        .tw-chip { padding: 0 10px; }
    }
    @media (max-width: 899px) {
        .tw { overflow: auto; }
        .tw-cards { grid-template-columns: repeat(2, 1fr); }
        .tw-kpi--net { grid-column: 1 / -1; }
        .tw-split { flex: none; grid-template-columns: 1fr; }
        .tw-split > .tw-card .tw-scroll { max-height: 60vh; }
        .tw-side { overflow: visible; }
        .tw-tools { flex-wrap: wrap; }
        .tw-search { flex-basis: 100%; }
        .tw-receipt { grid-template-columns: 1fr; }
        .tw-receipt-frame { min-height: 360px; border-left: 0; border-top: 1px solid var(--tw-line); }
    }
    @media (max-width: 640px) { .tw { padding: 12px; } }
</style>

<header class="tw-head">
    <div>
        <h2>Cash &amp; Settlement</h2>
        <p>{{ $register->name ?? 'Front counter' }} · Current session{{ $sessionStart ? ' since ' . $sessionStart->format($sessionStart->isToday() ? 'g:i a' : 'j M, g:i a') : '' }} · {{ auth()->user()->name ?? '' }}</p>
    </div>
    <div class="tw-head-right">
        <span class="tw-count" style="margin:0">Last settled: {{ $lastSettled ? $lastSettled->format('j M, g:i a') : 'never' }}</span>
        <span class="tw-open">Session open</span>
        <button type="button" class="tw-icon-btn" data-act="print" title="Print till report" aria-label="Print till report"><i class="bi bi-printer"></i></button>
        <button type="button" class="tw-icon-btn" data-act="export" title="Export transactions (CSV)" aria-label="Export transactions"><i class="bi bi-download"></i></button>
    </div>
</header>

<section class="tw-cards" aria-label="Session totals">
    <div class="tw-kpi tw-kpi--net">
        <div class="tw-kpi-label"><span>Net collections</span><span>{{ $sum['net_count'] }} sales</span></div>
        <div class="tw-kpi-value">{{ $sym }}{{ $money($sum['net']) }}</div>
        <div class="tw-mix" aria-hidden="true">
            <i style="width:{{ $pct($sum['cash']) }}%;background:#7BD3A4"></i><i style="width:{{ $pct($sum['eftpos']) }}%;background:#8FB4F2"></i><i style="width:{{ $pct($sum['other']) }}%;background:#F0C36D"></i>
        </div>
        <div class="tw-kpi-sub" style="margin-top:6px">Refunds: {{ $sym }}{{ $money($sum['refunds']) }}{{ $sum['refunds_count'] ? ' (' . $sum['refunds_count'] . ')' : '' }}</div>
    </div>
    <div class="tw-kpi">
        <div class="tw-kpi-label"><span>Cash</span><i class="bi bi-cash"></i></div>
        <div class="tw-kpi-value">{{ $sym }}{{ $money($sum['cash']) }}</div>
        <div class="tw-kpi-sub">{{ $sum['cash_count'] }} {{ \Illuminate\Support\Str::plural('sale', $sum['cash_count']) }}</div>
    </div>
    <div class="tw-kpi">
        <div class="tw-kpi-label"><span>EFTPOS</span><i class="bi bi-credit-card"></i></div>
        <div class="tw-kpi-value">{{ $sym }}{{ $money($sum['eftpos']) }}</div>
        <div class="tw-kpi-sub" data-terminal-check>{{ $sum['eftpos_count'] }} {{ \Illuminate\Support\Str::plural('sale', $sum['eftpos_count']) }}
            @if($term['has_card'])
                · @if($termOk)<span class="is-ok">terminal matches</span>@else<span class="is-warn" title="Approvals the terminal sent back differ from the sales recorded here">terminal differs {{ $term['difference'] > 0 ? '+' : '−' }}{{ $money(abs($term['difference'])) }}</span>@endif
            @endif
        </div>
    </div>
    <div class="tw-kpi">
        <div class="tw-kpi-label"><span>Other</span><i class="bi bi-bank"></i></div>
        <div class="tw-kpi-value">{{ $sym }}{{ $money($sum['other']) }}</div>
        <div class="tw-kpi-sub">{{ $sum['other_count'] }} {{ \Illuminate\Support\Str::plural('sale', $sum['other_count']) }}</div>
    </div>
</section>

<div class="tw-split">
    <section class="tw-card" aria-label="Transactions">
        <div class="tw-card-head"><h3>Transactions</h3><span class="tw-count" data-count>{{ $rows->count() }} transactions</span></div>
        <div class="tw-tools">
            <div class="tw-search"><i class="bi bi-search"></i><input type="search" data-q placeholder="Search receipt, reference or customer…" aria-label="Search transactions"></div>
            <div class="tw-chips" role="group" aria-label="Payment type">
                <button type="button" class="tw-chip" data-chip="" aria-pressed="true">All</button>
                <button type="button" class="tw-chip" data-chip="cash" aria-pressed="false">Cash</button>
                <button type="button" class="tw-chip" data-chip="eftpos" aria-pressed="false">EFTPOS</button>
                <button type="button" class="tw-chip" data-chip="other" aria-pressed="false">Other</button>
                @if($issues)<button type="button" class="tw-chip" data-chip="issues" aria-pressed="false" title="Declined, pending, refunded or voided">Issues<b>{{ $issues }}</b></button>@endif
            </div>
        </div>
        <div class="tw-scroll">
            @if($rows->isEmpty())
                <div class="tw-empty">No transactions in this session yet.</div>
            @else
            <table class="tw-table" data-table>
                <thead><tr><th>Time</th><th>Reference</th><th>Payment</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    @php
                        $search = strtolower(implode(' ', array_filter([$r['ref'], $r['txn_ref'], $r['customer'], $r['contact'], implode(' ', $r['tickets'])])));
                        $muted = in_array($r['status'], ['failed', 'voided', 'refunded'], true);
                        $isOrder = $r['type'] === 'order';
                    @endphp
                    <tr class="tw-row{{ $isOrder ? '' : ' is-attempt' }}{{ $muted ? ' is-muted' : '' }}"
                        data-key="{{ $r['key'] }}" data-search="{{ $search }}" data-group="{{ $r['method_group'] }}" data-status="{{ $r['status'] }}"
                        @if($isOrder) data-receipt="{{ route('admin.tickets.print', $r['id']) }}" @endif>
                        <td class="tw-time">{{ $r['at']->format('g:i a') }}@if($r['at']->toDateString() !== $today)<span class="tw-sub">{{ $r['at']->format('j M') }}</span>@endif</td>
                        <td>{{ $isOrder ? $r['ref'] : 'Card attempt' }}<span class="tw-sub">{{ $isOrder ? collect([$r['customer'], $r['tickets'] ? implode(', ', $r['tickets']) : null])->filter()->implode(' · ') : $r['ref'] }}</span></td>
                        <td>{{ $r['method_label'] }}@if($r['status'] !== 'successful')<span class="tw-status tw-status--{{ $r['status'] }}" data-status-badge>{{ $r['status_note'] ?? $statusLabels[$r['status']] }}</span>@endif
                            @if($r['terminal'])<span class="tw-sub">{{ $r['terminal'] }}</span>@endif</td>
                        <td class="num"><span class="tw-amt">{{ $sym }}{{ $money($r['amount']) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="tw-empty" data-nomatch hidden>No transactions match.</div>
            @endif
        </div>
    </section>

    <div class="tw-side">
        <section class="tw-card" aria-label="Cash reconciliation">
            <div class="tw-card-head"><h3>Cash reconciliation</h3></div>
            <form class="tw-recon" method="POST" action="{{ route('admin.cash-settlement.run') }}" data-settle-form>
                @csrf
                <input type="hidden" name="scope" value="tickets">
                <input type="hidden" name="based_on_settlement" value="{{ $w['latestSettlementId'] }}">
                <input type="hidden" name="amount_banked" data-banked-field>

                <div class="tw-line"><span>Opening float</span><span>{{ $sym }}{{ $money($cash['opening']) }}</span></div>
                <div class="tw-line"><span>Net cash collections</span><span>+{{ $sym }}{{ $money($cash['sales']) }}</span></div>
                <div class="tw-line"><span>Cash out (banked)</span><span>−{{ $sym }}{{ $money($cash['removed']) }}</span></div>
                @foreach($cashOuts as $o)
                    <div class="tw-line tw-line--sub"><span>{{ $o->created_at->format('g:i a') }}{{ $o->reference ? ' · ' . $o->reference : '' }}{{ $o->recordedBy ? ' · ' . $o->recordedBy->name : '' }}</span><span>{{ $money($o->amount) }}</span></div>
                @endforeach
                <div class="tw-line tw-line--total"><span>Expected cash</span><span>{{ $sym }}{{ $money($cash['expected']) }}</span></div>

                <div class="tw-field-label"><label for="{{ $twId }}Count">Actual cash counted</label><button type="button" class="tw-link" data-act="count"><i class="bi bi-calculator"></i>Count notes &amp; coins</button></div>
                <div class="tw-money"><span>{{ $sym }}</span><input id="{{ $twId }}Count" type="number" name="till_count" step="0.01" min="0" inputmode="decimal" placeholder="0.00" data-counted value="{{ old('till_count') }}" required></div>
                <div class="tw-variance" data-variance><span>Difference</span><b>—</b></div>

                <div data-note-wrap hidden>
                    <textarea id="{{ $twId }}Note" name="variance_note" class="tw-note" maxlength="1000" placeholder="Reason for the difference (required)" aria-label="Reason for the difference" data-note>{{ old('variance_note') }}</textarea>
                </div>
                @if(isset($errors))
                    @foreach(['variance_note', 'till_count', 'amount_banked', 'amount'] as $f)
                        @error($f)<div class="tw-error">{{ $message }}</div>@enderror
                    @endforeach
                @endif

                <div class="tw-recon-actions">
                    <button type="button" class="tw-btn" data-act="cashout"><i class="bi bi-box-arrow-up-right"></i>Cash out to bank</button>
                    <button type="button" class="tw-btn tw-btn-primary tw-settle" data-act="settle" disabled><i class="bi bi-lock"></i>Close &amp; settle</button>
                </div>
            </form>
        </section>

        @if(($canViewCashHistory ?? false))
        <section class="tw-card" aria-label="Recent settlements" data-recent>
            <div class="tw-card-head"><h3>Recent settlements</h3></div>
            <div class="tw-hist">
                @forelse($w['settlements'] as $s)
                    @php
                        $v = (float) ($s->variance ?? 0);
                        $vc = abs($v) < 0.01 ? 'ok' : ($v < 0 ? 'short' : 'over');
                    @endphp
                    <div class="tw-hist-row">
                        <div>{{ $s->created_at->format('j M, g:i a') }}<small>{{ $s->performedBy->name ?? '—' }} · float kept {{ $money($s->closing_balance) }}</small></div>
                        <div class="num">{{ $sym }}{{ $s->till_count !== null ? $money($s->till_count) : '—' }}</div>
                        <span class="tw-pill tw-pill--{{ $vc }}">{{ $vc === 'ok' ? 'Balanced' : ($v < 0 ? 'Short ' : 'Over ') . $money(abs($v)) }}</span>
                    </div>
                @empty
                    <div class="tw-hist-row" style="grid-template-columns:1fr;color:var(--tw-muted)">No settlements yet.</div>
                @endforelse
            </div>
        </section>
        @endif
    </div>
</div>

{{-- ── Sheets ──────────────────────────────────────────────────────────── --}}
<div class="tw-scrim" data-scrim></div>

<aside class="tw-drawer" data-sheet="count" aria-label="Count cash" aria-hidden="true">
    <div class="tw-sheet-head"><h3>Count notes &amp; coins</h3><button type="button" class="tw-x" data-close aria-label="Close">×</button></div>
    <div class="tw-sheet-body" data-dens></div>
    <div class="tw-sheet-foot">
        <div class="tw-den-total">Total counted<b data-den-total>0.00</b></div>
        <button type="button" class="tw-btn" data-act="den-reset">Reset</button>
        <button type="button" class="tw-btn tw-btn-primary" data-act="den-use">Use total</button>
    </div>
</aside>

<div class="tw-dialog" data-sheet="cashout" role="dialog" aria-modal="true" aria-label="Cash out to bank">
    <form method="POST" action="{{ route('admin.cash-settlement.recordBanking') }}" data-cashout-form style="display:flex;flex-direction:column;min-height:0">
        @csrf
        <input type="hidden" name="scope" value="tickets">
        <input type="hidden" name="from_drawer" value="1">
        <input type="hidden" name="banked_date" value="{{ $today }}">
        <div class="tw-sheet-head"><h3>Cash out to bank</h3><button type="button" class="tw-x" data-close aria-label="Close">×</button></div>
        <div class="tw-sheet-body">
            <div class="tw-field-label"><label for="{{ $twId }}OutAmt">Amount taken from the drawer</label><span>In drawer: {{ $sym }}{{ $money($cash['expected']) }}</span></div>
            <div class="tw-money"><span>{{ $sym }}</span><input id="{{ $twId }}OutAmt" type="number" name="amount" step="0.01" min="0.01" max="{{ number_format(max($cash['expected'], 0), 2, '.', '') }}" inputmode="decimal" placeholder="0.00" required></div>
            <div class="tw-field-label"><label for="{{ $twId }}OutRef">Deposit bag / reference</label></div>
            <input id="{{ $twId }}OutRef" class="tw-input" type="text" name="reference" maxlength="255" placeholder="Optional">
            <div class="tw-field-label"><label for="{{ $twId }}OutNote">Note</label></div>
            <input id="{{ $twId }}OutNote" class="tw-input" type="text" name="note" maxlength="1000" placeholder="Optional">
            <p class="tw-help">Recorded as a banking entry and taken off the expected cash for this session.</p>
        </div>
        <div class="tw-sheet-foot">
            <button type="button" class="tw-btn" data-close>Cancel</button>
            <button type="submit" class="tw-btn tw-btn-primary" data-cashout-submit>Record cash out</button>
        </div>
    </form>
</div>

<div class="tw-dialog" data-sheet="confirm" role="dialog" aria-modal="true" aria-label="Confirm settlement">
    <div class="tw-sheet-head"><h3>Close and settle this session?</h3><button type="button" class="tw-x" data-close aria-label="Close">×</button></div>
    <div class="tw-sheet-body">
        <div class="tw-confirm-row"><span>Expected cash</span><span>{{ $sym }}{{ $money($cash['expected']) }}</span></div>
        <div class="tw-confirm-row"><span>Cash counted</span><span data-c="counted"></span></div>
        <div class="tw-confirm-row"><span>Cash difference</span><span data-c="variance"></span></div>
        <div class="tw-confirm-row"><span>EFTPOS vs terminal</span><span>
            @if(!$term['has_card'])No card payments
            @elseif($termOk)<span class="tw-diff--ok">Matched</span>
            @else<span class="tw-diff--over">{{ $term['difference'] > 0 ? '+' : '−' }}{{ $sym }}{{ $money(abs($term['difference'])) }}</span>@endif
        </span></div>
        <div class="tw-pair">
            <div>
                <div class="tw-field-label"><label for="{{ $twId }}Float">Keep as float</label></div>
                <div class="tw-money tw-money--sm"><span>{{ $sym }}</span><input id="{{ $twId }}Float" type="number" step="0.01" min="0" inputmode="decimal" data-float value="{{ number_format($defaultFloat, 2, '.', '') }}"></div>
            </div>
            <div>
                <div class="tw-field-label"><label for="{{ $twId }}Remove">Bank now</label></div>
                <div class="tw-money tw-money--sm"><span>{{ $sym }}</span><input id="{{ $twId }}Remove" type="number" step="0.01" min="0" inputmode="decimal" data-remove value="0.00"></div>
            </div>
        </div>
        <p class="tw-help">Settling locks these figures. The next session opens with the float you keep.</p>
    </div>
    <div class="tw-sheet-foot">
        <button type="button" class="tw-btn" data-close>Go back</button>
        <button type="button" class="tw-btn tw-btn-primary" data-act="confirm"><i class="bi bi-lock"></i>Settle now</button>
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
    const CUR = @json($sym);
    const EXPECTED = {{ json_encode((float) $cash['expected']) }};
    const rows = JSON.parse($('[data-tw-rows]').textContent || '[]');
    const report = JSON.parse($('[data-tw-report]').textContent || '{}');
    const byKey = Object.fromEntries(rows.map(r => [r.key, r]));
    const money = n => (Math.round(n * 100) / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = v => { const n = parseFloat(v); return isNaN(n) ? null : Math.round(n * 100) / 100; };
    const markReturn = () => { try { sessionStorage.setItem('posReturnView', 'till'); } catch (e) {} };

    /* Search + payment chips */
    const table = $('[data-table]');
    const q = $('[data-q]');
    let chip = '';
    function applyFilters() {
        if (!table) { return; }
        const term = q.value.trim().toLowerCase();
        let shown = 0;
        $$('tr.tw-row', table).forEach(tr => {
            const d = tr.dataset;
            const ok = (!term || d.search.includes(term))
                && (!chip || (chip === 'issues' ? d.status !== 'successful' : d.group === chip));
            tr.hidden = !ok;
            if (ok) { shown++; }
        });
        $('[data-count]').textContent = shown === rows.length ? rows.length + ' transactions' : shown + ' of ' + rows.length;
        $('[data-nomatch]').hidden = shown > 0;
    }
    q.addEventListener('input', applyFilters);
    $$('[data-chip]').forEach(b => b.addEventListener('click', () => {
        chip = b.dataset.chip;
        $$('[data-chip]').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
        applyFilters();
    }));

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
            [['Time', r.at], ['Customer', (r.customer || '—') + (r.contact ? ' · ' + r.contact : '')], ['Payment', r.method + (r.terminal ? ' · ' + r.terminal : '')],
             ['Reference', r.txn || '—'], ['Operator', r.operator || '—'], ['Status', r.status]]
                .map(([k, v]) => '<div class="tw-confirm-row"><span style="color:#6B7770">' + k + '</span><span>' + esc(v) + '</span></div>').join('')
            + '<div class="tw-den-group">Items</div>'
            + r.items.map(i => '<div class="tw-confirm-row"><span>' + esc(i.name) + ' <span style="color:#9AA59F">×' + i.qty + '</span></span><span>' + money(i.total) + '</span></div>').join('')
            + '<div class="tw-confirm-row" style="border:0;font-size:17px"><span>Total</span><span>' + esc(CUR) + money(r.amount) + '</span></div>';
        $('[data-r="frame"]').src = tr.dataset.receipt;
        open('receipt');
    });

    /* Cash drawer maths */
    const counted = $('[data-counted]'), floatEl = $('[data-float]'), removeEl = $('[data-remove]');
    const banked = $('[data-banked-field]'), note = $('[data-note]'), noteWrap = $('[data-note-wrap]');
    const varianceEl = $('[data-variance]'), settleBtn = $('[data-act="settle"]');
    const defaultFloat = num(floatEl.value) || 0;

    function split(source) {
        const c = num(counted.value) || 0;
        // Keep float + bank now = counted; whichever box was typed in wins.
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
    }
    function refresh() {
        const c = num(counted.value);
        if (c === null) {
            varianceEl.className = 'tw-variance';
            varianceEl.innerHTML = '<span>Difference</span><b>—</b>';
            noteWrap.hidden = true; note.required = false;
            settleBtn.disabled = true;
            return;
        }
        const v = Math.round((c - EXPECTED) * 100) / 100;
        const off = Math.abs(v) >= 0.01;
        varianceEl.className = 'tw-variance ' + (!off ? 'is-ok' : (v < 0 ? 'is-short' : 'is-over'));
        varianceEl.innerHTML = !off ? '<span><i class="bi bi-check-circle-fill me-1"></i>Balanced</span><b>' + esc(CUR) + '0.00</b>'
            : '<span>' + (v < 0 ? 'Cash shortage' : 'Cash over') + '</span><b>' + (v < 0 ? '−' : '+') + esc(CUR) + money(Math.abs(v)) + '</b>';
        noteWrap.hidden = !off; note.required = off;
        settleBtn.disabled = off && !note.value.trim();
    }
    counted.addEventListener('input', refresh);
    note.addEventListener('input', refresh);
    floatEl.addEventListener('input', () => split('float'));
    removeEl.addEventListener('input', () => split('remove'));
    $$('.tw-money input').forEach(el => el.addEventListener('blur', () => { const n = num(el.value); if (n !== null) { el.value = n.toFixed(2); } }));
    refresh();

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
        $('[data-den-total]').textContent = CUR + money(t);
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
    $('[data-act="den-use"]').addEventListener('click', () => { counted.value = denTotal().toFixed(2); close(); refresh(); });
    denTotal();
    $('[data-act="count"]').addEventListener('click', () => open('count'));

    /* Cash out = a banking entry; one submit only */
    $('[data-act="cashout"]').addEventListener('click', () => { open('cashout'); setTimeout(() => $('[data-cashout-form] [name="amount"]').focus(), 50); });
    $('[data-cashout-form]').addEventListener('submit', function (e) {
        if (this.dataset.sent) { e.preventDefault(); return; }
        this.dataset.sent = '1';
        $('[data-cashout-submit]').disabled = true;
        markReturn();
    });

    /* Close & settle: summary first, one submit only */
    const form = $('[data-settle-form]');
    settleBtn.addEventListener('click', () => {
        if (!form.reportValidity()) { return; }
        const c = num(counted.value), v = Math.round((c - EXPECTED) * 100) / 100;
        $('[data-c="counted"]').textContent = CUR + money(c);
        $('[data-c="variance"]').innerHTML = Math.abs(v) < 0.01 ? '<span class="tw-diff--ok">Balanced</span>'
            : '<span class="' + (v < 0 ? 'tw-diff--short' : 'tw-diff--over') + '">' + (v < 0 ? 'Short ' : 'Over ') + esc(CUR) + money(Math.abs(v)) + '</span>';
        split('counted');
        open('confirm');
    });
    $('[data-act="confirm"]').addEventListener('click', function () {
        if (form.dataset.sent) { return; }
        split(document.activeElement === removeEl ? 'remove' : 'float');
        form.dataset.sent = '1';
        this.disabled = true;
        settleBtn.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Settling…';
        markReturn();
        form.submit();
    });

    /* Export / print */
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
            + 'body{font-family:Inter,system-ui,sans-serif;color:#15201b;margin:24px;font-size:13px}h1{font-size:18px;margin:0 0 4px}p{margin:0 0 14px;color:#6b7770}'
            + 'h2{font-size:13px;margin:18px 0 6px;text-transform:uppercase;letter-spacing:.05em;color:#44514a}table{width:100%;max-width:520px;border-collapse:collapse}'
            + 'td{padding:5px 0;border-bottom:1px solid #e3e7e5}.r{text-align:right;font-variant-numeric:tabular-nums}.b td{font-weight:700}</style></head><body>'
            + '<h1>Till report — ' + esc(report.register) + '</h1><p>Session since ' + esc(report.since || '—') + ' · printed ' + esc(report.printed) + ' by ' + esc(report.operator) + '</p>'
            + '<h2>Collections (' + cur + ')</h2><table>' + line('Cash (' + s.cash_count + ')', money(s.cash)) + line('EFTPOS (' + s.eftpos_count + ')', money(s.eftpos))
            + line('Other (' + s.other_count + ')', money(s.other)) + line('Refunds (' + s.refunds_count + ')', money(s.refunds)) + line('Net collections', money(s.net), true) + '</table>'
            + '<h2>Cash drawer (' + cur + ')</h2><table>' + line('Opening float', money(c.opening)) + line('Cash collections', money(c.sales))
            + line('Cash out (banked)', money(c.removed)) + line('Expected cash', money(c.expected), true)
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
