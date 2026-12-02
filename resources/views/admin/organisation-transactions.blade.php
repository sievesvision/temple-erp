@extends('admin.layouts.app')

@section('title', 'Transactions')

@push('admin-ui')
<link href="{{ asset('css/admin-ui.css') }}?v={{ @filemtime(public_path('css/admin-ui.css')) }}" rel="stylesheet">
@endpush

@section('page-css')
<style>
    .tx-filters { display: flex; flex-direction: column; gap: 12px; }
    .tx-filters__row { display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; }
    .tx-filters__label { font-size: 11px; font-weight: 700; color: var(--dash-muted); text-transform: uppercase; letter-spacing: .06em; min-width: 52px; }
    .tx-more { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 8px; }
    .tx-more .form-select, .tx-more .form-control { border-radius: 10px; font-size: 13.5px; border-color: var(--dash-border); }
    .tx-related { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: 12.5px; margin-top: 6px; }
    .tx-related a { color: var(--dash-accent); font-weight: 600; }
    .tx-related a:hover { text-decoration: underline; }
    .tx-pane { display: none; flex-direction: column; gap: 16px; }
    .tx-pane.is-active { display: flex; }
    .chart-box canvas { max-height: 280px; }

    .channel-pill { display: inline-flex; align-items: center; gap: 6px; padding: 2px 9px; border-radius: 99px; font-size: 11.5px; font-weight: 700; background: #fbf0dc; color: #8a5d1c; white-space: nowrap; }
    .channel-pill.channel-unknown { background: #ece7e1; color: #78716c; }

    /* DataTables inside dash cards */
    .dash-card .dataTables_wrapper .row:first-child { margin-bottom: 6px; }
    .dataTables_wrapper .dataTables_filter input { border-radius: 10px; border: 1px solid var(--dash-border); padding: 6px 12px; margin-left: 8px; }
    .dataTables_wrapper .dataTables_length select { border-radius: 10px; border: 1px solid var(--dash-border); margin: 0 6px; min-width: 70px; padding: 6px 26px 6px 10px; }
    .dataTables_wrapper .dataTables_paginate .paginate_button { border-radius: 8px !important; }
    .dataTables_wrapper .dataTables_paginate .paginate_button.current { background: #a8742a !important; border-color: #a8742a !important; color: #fff !important; }
    .dataTables_wrapper .dataTables_info { color: var(--dash-muted); font-size: 12.5px; }
    .dash-table.dataTable { margin: 0 !important; }
    .report-period a { color: inherit; font-weight: 600; }
    .report-period a:hover { color: var(--dash-accent); text-decoration: underline; }
</style>
@endsection

@section('content')
@php
    $cur = $temple['currency'] ?? 'AUD';
    $money = fn ($v, $dp = 2) => ($cur === 'AUD' ? '$' : $cur . ' ') . number_format((float) $v, $dp);

    // The current filters as query params — every link on the page keeps them, changing
    // only what it is about (period, type, grain, tab).
    $current = array_filter($filters + ['provider' => $providerFilter], fn ($v) => $v !== null && $v !== '');
    $url = fn (array $changes = [], array $drop = []) => route('admin.transactions.index',
        array_filter(array_diff_key(array_merge($current, ['tab' => $tab, 'grain' => $grain], $changes), array_flip($drop)), fn ($v) => $v !== null && $v !== ''));
    $exportQuery = array_merge($current, ['grain' => $grain]);

    // "Type" shortcuts: each one is a combination of the Source / Channel filters.
    $types = [
        'all' => ['Everything', ['event_id' => null, 'channel' => null]],
        'events' => ['Event donations', ['event_id' => 'events', 'channel' => null]],
        'general' => ['General donations', ['event_id' => 'general', 'channel' => null]],
        'tickets' => ['Tickets', ['event_id' => 'tickets', 'channel' => null]],
        'pos' => ['POS counter', ['event_id' => null, 'channel' => 'pos']],
        'kiosk' => ['Kiosk', ['event_id' => null, 'channel' => 'kiosk']],
        'public' => ['Online (public)', ['event_id' => null, 'channel' => 'public']],
        'portal' => ['Portal entry', ['event_id' => null, 'channel' => 'portal']],
    ];
    $activeType = collect($types)->search(fn ($t) => (string) ($filters['event_id'] ?? '') === (string) ($t[1]['event_id'] ?? '') && (string) ($filters['channel'] ?? '') === (string) ($t[1]['channel'] ?? ''));

    $rangeText = ($filters['date_from'] || $filters['date_to'])
        ? (($filters['date_from'] ? \Carbon\Carbon::parse($filters['date_from'])->format('j M Y') : 'the beginning') . ' – ' . ($filters['date_to'] ? \Carbon\Carbon::parse($filters['date_to'])->format('j M Y') : 'today'))
        : 'all time';
    $delta = $stats['change_pct'];
    $grainNames = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];
@endphp

<div class="dash">
    <section class="dash-hero">
        <div>
            <p class="dash-hero__eyebrow"><i class="bi bi-graph-up-arrow"></i> Finance</p>
            <h1 class="dash-hero__title">Transactions &amp; reports</h1>
            <p class="dash-hero__sub">Every donation, pledge and ticket order in one place — showing <strong>{{ $activePreset ? \App\Services\TransactionReport::PRESETS[$activePreset] : $rangeText }}</strong>@if($activeType && $activeType !== 'all') · {{ $types[$activeType][0] }}@endif.</p>
            <div class="tx-related">
                <span class="text-muted">Related:</span>
                <a href="{{ route('admin.donations.index') }}">Donations</a>
                <a href="{{ route('admin.tickets.index') }}">Ticket orders</a>
                <a href="{{ route('admin.reports.index') }}">System reports</a>
                <a href="{{ route('admin.logs.index') }}">Audit log</a>
            </div>
        </div>
        <div class="dash-filters">
            <a href="{{ route('admin.transactions.export.excel', $exportQuery) }}" class="dash-btn"><i class="bi bi-file-earmark-excel"></i> Excel</a>
            <a href="{{ route('admin.transactions.export.pdf', $exportQuery) }}" class="dash-btn"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
        </div>
    </section>

    {{-- ── Filters ───────────────────────────────────────── --}}
    <form class="dash-card tx-filters" method="GET" action="{{ route('admin.transactions.index') }}" id="txFilters">
        <input type="hidden" name="tab" value="{{ $tab }}" data-tab-input>
        <input type="hidden" name="grain" value="{{ $grain }}">
        <div class="tx-filters__row">
            <span class="tx-filters__label">Period</span>
            <nav class="dash-seg" id="quickRange" aria-label="Period">
                @foreach(\App\Services\TransactionReport::PRESETS as $key => $label)
                    <a href="{{ $url(['preset' => $key], ['date_from', 'date_to']) }}" class="{{ $activePreset === $key ? 'is-active' : '' }}">{{ $label }}</a>
                @endforeach
                <a href="{{ $url([], ['date_from', 'date_to']) }}" class="{{ !$filters['date_from'] && !$filters['date_to'] ? 'is-active' : '' }}">All time</a>
            </nav>
        </div>
        <div class="tx-filters__row">
            <span class="tx-filters__label">Type</span>
            <nav class="dash-seg" aria-label="Transaction type">
                @foreach($types as $key => [$label, $set])
                    <a href="{{ $url($set) }}" class="{{ $activeType === $key ? 'is-active' : '' }}">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        <div class="tx-more">
            <select name="event_id" class="form-select" aria-label="Source">
                <option value="">All sources</option>
                <option value="events" @selected($filters['event_id'] === 'events')>All events</option>
                <option value="general" @selected($filters['event_id'] === 'general')>General donations (no event)</option>
                <option value="tickets" @selected($filters['event_id'] === 'tickets')>Pooja Portal (Tickets)</option>
                @foreach($events as $e)
                    <option value="{{ $e->event_id }}" @selected((string) $filters['event_id'] === (string) $e->event_id)>{{ $e->event_name }}</option>
                @endforeach
            </select>
            <select name="channel" class="form-select" aria-label="Channel">
                <option value="">Any channel</option>
                @foreach($channels as $c)
                    <option value="{{ $c }}" @selected($filters['channel'] === $c)>{{ \App\Services\TransactionChannel::label($c) }}</option>
                @endforeach
                <option value="unknown" @selected($filters['channel'] === 'unknown')>Unknown / Legacy</option>
            </select>
            <select name="payment_method" class="form-select" aria-label="Payment method">
                <option value="">Any method</option>
                @foreach(['Cash', 'EFT Terminal', 'Bank Transfer', 'Stripe', 'Cheque'] as $m)
                    <option value="{{ $m }}" @selected($filters['payment_method'] === $m)>{{ \App\Services\TransactionReport::methodLabel($m) }}</option>
                @endforeach
            </select>
            <select name="status" class="form-select" aria-label="Status">
                <option value="">Any status</option>
                <option value="open" @selected($filters['status'] === 'open')>Still owed (any)</option>
                @foreach(\App\Services\TransactionReport::STATUSES as $s)
                    <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ $s }}</option>
                @endforeach
            </select>
            <select name="operator_id" class="form-select" aria-label="Operator">
                <option value="">Any operator</option>
                @foreach($operators as $op)
                    <option value="{{ $op->id }}" @selected((string) $filters['operator_id'] === (string) $op->id)>{{ $op->name }}</option>
                @endforeach
            </select>
            <select name="provider" class="form-select" aria-label="Card provider">
                <option value="">Any card provider</option>
                <option value="linkly" @selected($providerFilter === 'linkly')>Linkly Cloud</option>
                <option value="cba_sci" @selected($providerFilter === 'cba_sci')>CBA Smart Terminal</option>
            </select>
            <input type="date" name="date_from" id="dateFrom" class="form-control" value="{{ $filters['date_from'] }}" aria-label="From date">
            <input type="date" name="date_to" id="dateTo" class="form-control" value="{{ $filters['date_to'] }}" aria-label="To date">
            <span class="d-flex gap-2">
                <button type="submit" class="dash-btn dash-btn--primary flex-fill justify-content-center">Apply</button>
                @if(array_filter($filters) || $providerFilter)
                <a href="{{ route('admin.transactions.index', ['tab' => $tab]) }}" class="dash-btn">Clear</a>
                @endif
            </span>
        </div>
    </form>

    {{-- ── Key figures ───────────────────────────────────── --}}
    <section class="dash-kpis" aria-label="Key figures">
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-green"><i class="bi bi-cash-coin"></i></span>
            <span class="dash-kpi__label">Received</span>
            <span class="dash-kpi__value">{{ $money($stats['total_paid']) }}
                @if($delta !== null)<span class="dash-delta dash-delta--{{ $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat') }}" title="Compared with {{ \Carbon\Carbon::parse($stats['prev_from'])->format('j M') }} – {{ \Carbon\Carbon::parse($stats['prev_to'])->format('j M') }}"><i class="bi bi-arrow-{{ $delta >= 0 ? 'up' : 'down' }}-right"></i>{{ $delta > 0 ? '+' : '' }}{{ $delta }}%</span>@endif
            </span>
            <span class="dash-kpi__sub">Paid, plus the paid part of part-paid pledges</span>
        </div>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-blue"><i class="bi bi-receipt"></i></span>
            <span class="dash-kpi__label">Payments</span>
            <span class="dash-kpi__value">{{ number_format($stats['paid_count']) }}</span>
            <span class="dash-kpi__sub">Average {{ $money($stats['average_txn']) }} per payment</span>
        </div>
        <a class="dash-kpi" href="{{ $url(['status' => 'open', 'tab' => 'ledger']) }}">
            <span class="dash-kpi__icon tone-violet"><i class="bi bi-journal-bookmark"></i></span>
            <span class="dash-kpi__label">Still owed</span>
            <span class="dash-kpi__value">{{ $money($stats['pending_amount']) }}</span>
            <span class="dash-kpi__sub">{{ number_format($stats['pending_count']) }} pledges &amp; pending payments</span>
        </a>
        <div class="dash-kpi">
            <span class="dash-kpi__icon tone-red"><i class="bi bi-x-circle"></i></span>
            <span class="dash-kpi__label">Cancelled</span>
            <span class="dash-kpi__value">{{ number_format($stats['cancelled_count']) }}</span>
            <span class="dash-kpi__sub">Of {{ number_format($stats['total_count']) }} records in this view</span>
        </div>
    </section>

    {{-- ── Tabs ──────────────────────────────────────────── --}}
    <nav class="dash-tabs" role="tablist" aria-label="Transactions views">
        @foreach(['overview' => ['bi-stars', 'Overview'], 'report' => ['bi-table', 'Period report'], 'ledger' => ['bi-list-ul', 'Ledger'], 'terminals' => ['bi-credit-card', 'Card terminals']] as $key => [$icon, $label])
            <a href="{{ $url(['tab' => $key]) }}" data-tab="{{ $key }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" class="{{ $tab === $key ? 'is-active' : '' }}"><i class="bi {{ $icon }}"></i> {{ $label }}</a>
        @endforeach
    </nav>

    {{-- Overview --}}
    <div class="tx-pane {{ $tab === 'overview' ? 'is-active' : '' }}" data-pane="overview" id="insightsBody">
        <div class="dash-insights">
            @foreach($insights as $insight)
            @php $tone = ['positive' => 'green', 'warning' => 'amber', 'info' => 'blue'][$insight['tone']] ?? 'slate'; @endphp
            <div class="dash-insight">
                <span class="dash-insight__icon tone-{{ $tone }}"><i class="bi {{ $insight['icon'] }}"></i></span>
                <span><strong>{{ $insight['title'] }}</strong><small>{{ $insight['body'] }}</small></span>
            </div>
            @endforeach
        </div>
        <section class="dash-grid">
            <article class="dash-card dash-span-2 chart-box">
                <header class="dash-card__head"><h2><i class="bi bi-graph-up"></i> Received per day</h2><span class="dash-card__hint">{{ $stats['window_days'] }} days</span></header>
                <canvas id="trendChart"></canvas>
            </article>
            <article class="dash-card dash-span-2 chart-box">
                <header class="dash-card__head"><h2><i class="bi bi-trophy"></i> Top sources</h2></header>
                <canvas id="topSourcesChart"></canvas>
            </article>
            <article class="dash-card dash-span-2 chart-box">
                <header class="dash-card__head"><h2><i class="bi bi-wallet2"></i> By payment method</h2></header>
                <canvas id="methodChart"></canvas>
            </article>
            <article class="dash-card dash-span-2 chart-box">
                <header class="dash-card__head"><h2><i class="bi bi-shop"></i> By channel</h2></header>
                <canvas id="channelChart"></canvas>
            </article>
        </section>
    </div>

    {{-- Period report --}}
    <div class="tx-pane {{ $tab === 'report' ? 'is-active' : '' }}" data-pane="report" id="periodReport">
        <article class="dash-card">
            <header class="dash-card__head">
                <h2><i class="bi bi-table"></i> {{ $grainNames[$grain] }} report</h2>
                <span class="dash-filters">
                    <nav class="dash-seg" aria-label="Group by">
                        @foreach($grainNames as $key => $label)
                            <a href="{{ $url(['grain' => $key, 'tab' => 'report']) }}" class="{{ $grain === $key ? 'is-active' : '' }}">{{ $label }}</a>
                        @endforeach
                    </nav>
                    <a href="{{ route('admin.transactions.export.excel', $exportQuery) }}" class="dash-btn"><i class="bi bi-file-earmark-excel"></i> Export</a>
                </span>
            </header>
            <p class="dash-card__hint mb-3">Money received in each {{ $grain }}, split by how it was paid, for {{ $rangeText }}@if($activeType && $activeType !== 'all') ({{ $types[$activeType][0] }})@endif. "Still owed" is what's unpaid on pledges and pending payments made in that {{ $grain }}. Click a period to see its transactions.</p>
            @if(count($period['rows']))
            <div class="dash-table-wrap">
                <table class="dash-table" id="periodTable">
                    <thead>
                        <tr>
                            <th>{{ ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'][$grain] }}</th>
                            <th class="num">Payments</th>
                            <th class="num">Received</th>
                            @foreach($period['columns'] as $m)
                                <th class="num">{{ \App\Services\TransactionReport::methodLabel($m) }}</th>
                            @endforeach
                            <th class="num">Still owed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($period['rows'] as $b)
                        <tr>
                            <td class="report-period"><a href="{{ $url(['date_from' => $b['from'], 'date_to' => $b['to'], 'tab' => 'ledger'], ['preset']) }}">{{ $b['label'] }}</a></td>
                            <td class="num">{{ number_format($b['count']) }}</td>
                            <td class="num"><strong>{{ $money($b['received']) }}</strong></td>
                            @foreach($period['columns'] as $m)
                                <td class="num {{ ($b['methods'][$m] ?? 0) > 0 ? '' : 'muted' }}">{{ ($b['methods'][$m] ?? 0) > 0 ? $money($b['methods'][$m]) : '—' }}</td>
                            @endforeach
                            <td class="num {{ $b['owed'] > 0 ? '' : 'muted' }}">{{ $b['owed'] > 0 ? $money($b['owed']) : '—' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total</td>
                            <td class="num">{{ number_format($period['totals']['count']) }}</td>
                            <td class="num">{{ $money($period['totals']['received']) }}</td>
                            @foreach($period['columns'] as $m)
                                <td class="num">{{ $money($period['totals']['methods'][$m]) }}</td>
                            @endforeach
                            <td class="num">{{ $money($period['totals']['owed']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @else
                <p class="dash-empty"><i class="bi bi-inbox"></i> Nothing received or owed for these filters.</p>
            @endif
        </article>
    </div>

    {{-- Ledger --}}
    <div class="tx-pane {{ $tab === 'ledger' ? 'is-active' : '' }}" data-pane="ledger">
        <article class="dash-card">
            <header class="dash-card__head">
                <h2><i class="bi bi-list-ul"></i> Donations &amp; ticket orders</h2>
                <span class="dash-card__hint">{{ $rows->count() }}@if($rows->count() === 300)+ (newest 300 shown — Excel has them all)@endif records</span>
            </header>
            <div class="dash-table-wrap">
                <table class="dash-table" id="ledgerTable">
                    <thead>
                        <tr>
                            <th>Date/Time</th><th>Source</th><th>Type</th><th>Donor/Customer</th><th>Channel</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>Operator</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                        <tr>
                            <td class="text-nowrap" data-order="{{ $row->created_at->timestamp }}">{{ $row->created_at->format('d M Y, h:i A') }}</td>
                            <td>{{ $row->source_label }}</td>
                            <td>{{ $row->type }}</td>
                            <td>{{ $row->donor ?? '—' }}</td>
                            <td><span class="channel-pill {{ $row->channel ? '' : 'channel-unknown' }}">{{ $row->channel_label }}</span></td>
                            <td>{{ $row->payment_method ?: '—' }}</td>
                            <td class="num" data-order="{{ $row->amount }}">{{ $cur }} {{ number_format($row->amount, 2) }}</td>
                            <td>
                                @php $b = match ($row->status) { 'Paid' => 'green', 'Pledge' => 'violet', 'Pending', 'Partially Paid' => 'amber', 'Cancelled' => 'red', default => 'slate' }; @endphp
                                <span class="dash-badge dash-badge--{{ $b }}">{{ $row->status }}</span>
                            </td>
                            <td>{{ $row->operator_name ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="9" class="dash-empty">No donations or ticket orders match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>
    </div>

    {{-- Card terminals --}}
    <div class="tx-pane {{ $tab === 'terminals' ? 'is-active' : '' }}" data-pane="terminals">
        <article class="dash-card">
            <header class="dash-card__head">
                <h2><i class="bi bi-credit-card"></i> EFT / card terminal activity</h2>
                <span class="dash-card__hint">{{ $gateway->count() }}@if($gateway->count() === 150)+@endif attempts · approvals already appear in the ledger as Paid — this is terminal health, not extra revenue</span>
            </header>
            <div class="dash-table-wrap">
                <table class="dash-table" id="gatewayTable">
                    <thead>
                        <tr>
                            <th>Date/Time</th><th>Source</th><th>Provider</th><th>Terminal</th><th>Type</th><th>Channel</th><th class="num">Amount</th><th>Status</th><th>Operator</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($gateway as $row)
                        @php
                            // CBA SCI marks every completed attempt FINALISED and keeps the real
                            // outcome in result_financial_status — show that outcome.
                            $status = strtoupper((string) ($row->txn->result_financial_status ?? '') ?: (string) ($row->txn->status ?? ''));
                            $sb = in_array($status, ['APPROVED']) ? 'green' : (in_array($status, ['DECLINED', 'FAILED']) ? 'red' : (in_array($status, ['CANCELLED']) ? 'amber' : 'slate'));
                        @endphp
                        <tr>
                            <td class="text-nowrap" data-order="{{ $row->created_at?->timestamp }}">{{ $row->created_at?->format('d M Y, h:i A') }}</td>
                            <td>{{ $row->txn->event?->event_name ?? 'Pooja Portal (Tickets)' }}</td>
                            <td>{{ $row->provider === 'linkly' ? 'Linkly Cloud' : 'CBA Smart Terminal' }}</td>
                            <td>{{ $row->txn->eftTerminal?->label ?? '—' }}</td>
                            <td class="text-capitalize">{{ strtolower($row->txn->txn_type ?? '') }}</td>
                            <td><span class="channel-pill {{ ($row->txn->source_channel ?? null) ? '' : 'channel-unknown' }}">{{ \App\Services\TransactionChannel::label($row->txn->source_channel ?? null) }}</span></td>
                            <td class="num">{{ $row->txn->currency_code ?? 'AUD' }} {{ number_format($row->txn->amount ?? 0, 2) }}</td>
                            <td><span class="dash-badge dash-badge--{{ $sb }}">{{ $status ?: '—' }}</span></td>
                            <td>{{ $row->txn->initiator?->name ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="9" class="dash-empty">No card terminal activity matches these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>
    </div>
</div>
@endsection

@section('page-js')
<script src="{{ asset('vendor/chartjs/chart.min.js') }}"></script>
<script>
(function () {
    const accent = '#b8863a';
    const palette = ['#b8863a', '#2563eb', '#0d9488', '#7c3aed', '#db2777', '#16a34a', '#78716c'];
    const cur = @json(($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] . ' '));
    const fmt = v => cur + Number(v).toLocaleString(undefined, { maximumFractionDigits: 0 });
    if (typeof Chart !== 'undefined') {
        Chart.defaults.font.family = "'Plus Jakarta Sans', 'Inter', system-ui, sans-serif";
        Chart.defaults.color = '#78716c';
    }
    const charts = [];
    const add = (id, cfg) => { const el = document.getElementById(id); if (el && typeof Chart !== 'undefined') charts.push(new Chart(el, cfg)); };
    const money = { callbacks: { label: c => ' ' + (c.label || c.dataset.label) + ': ' + fmt(c.parsed.y ?? c.parsed.x ?? c.parsed) } };

    add('trendChart', {
        type: 'line',
        data: { labels: @json($charts['trend_labels']), datasets: [{ label: 'Received', data: @json($charts['trend_values']), borderColor: accent, backgroundColor: 'rgba(184,134,58,0.12)', fill: true, tension: 0.35, pointRadius: 2 }] },
        options: { plugins: { legend: { display: false }, tooltip: money }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: '#f2ede6' }, ticks: { callback: v => fmt(v), maxTicksLimit: 5 } } } },
    });
    const sources = @json($charts['top_sources']);
    add('topSourcesChart', {
        type: 'bar',
        data: { labels: sources.map(s => s.label), datasets: [{ label: 'Received', data: sources.map(s => s.total), backgroundColor: palette, borderRadius: 6 }] },
        options: { indexAxis: 'y', plugins: { legend: { display: false }, tooltip: money }, scales: { x: { beginAtZero: true, grid: { color: '#f2ede6' }, ticks: { callback: v => fmt(v), maxTicksLimit: 5 } }, y: { grid: { display: false } } } },
    });
    const methods = @json($charts['by_method']);
    add('methodChart', {
        type: 'doughnut',
        data: { labels: methods.map(m => m.label), datasets: [{ data: methods.map(m => m.total), backgroundColor: palette, borderColor: '#fff', borderWidth: 2 }] },
        options: { cutout: '62%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true } }, tooltip: { callbacks: { label: c => ' ' + c.label + ': ' + fmt(c.parsed) } } } },
    });
    const channels = @json($charts['by_channel']);
    add('channelChart', {
        type: 'doughnut',
        data: { labels: channels.map(c => c.label), datasets: [{ data: channels.map(c => c.total), backgroundColor: palette, borderColor: '#fff', borderWidth: 2 }] },
        options: { cutout: '62%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true } }, tooltip: { callbacks: { label: c => ' ' + c.label + ': ' + fmt(c.parsed) } } } },
    });

    // Tabs switch in place (every pane is already on the page); the URL and the filter
    // form's hidden tab field follow, so Apply / Export / a refresh keep you on the same tab.
    const tabInput = document.querySelector('[data-tab-input]');
    document.querySelectorAll('.dash-tabs [data-tab]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            const tab = link.dataset.tab;
            document.querySelectorAll('.dash-tabs [data-tab]').forEach(l => { l.classList.toggle('is-active', l === link); l.setAttribute('aria-selected', l === link ? 'true' : 'false'); });
            document.querySelectorAll('.tx-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === tab));
            if (tabInput) tabInput.value = tab;
            history.replaceState(null, '', link.href);
            charts.forEach(c => c.resize());
            if (window.jQuery && $.fn.dataTable) $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        });
    });
})();
</script>
<script>
$(function () {
    const tableOptions = {
        pageLength: 25,
        order: [],
        autoWidth: false,
        language: { emptyTable: 'No records found.', search: '', searchPlaceholder: 'Search this table…' },
    };
    if ($('#ledgerTable tbody tr td').length > 1) $('#ledgerTable').DataTable(tableOptions);
    if ($('#gatewayTable tbody tr td').length > 1) $('#gatewayTable').DataTable(tableOptions);
});
</script>
@endsection
