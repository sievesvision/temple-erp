@extends('admin.layouts.app')

@section('title', 'Admin Dashboard')

@push('admin-ui')
<link href="{{ asset('css/admin-ui.css') }}?v={{ @filemtime(public_path('css/admin-ui.css')) }}" rel="stylesheet">
@endpush

@section('content')
@if(in_array($tab, ['chats', 'prev_chats'], true))
    @include('admin.dashboard.chats')
@elseif($tab === 'profile')
    @include('admin.dashboard.profile')
@else
@php
    /** Data: App\Services\AdminDashboard::build() — money figures shared with the Transactions page. */
    $st = $d['stats'];
    $money = fn ($v, $dp = 0) => \App\Services\AdminDashboard::money((float) $v, $dp);
    $n = fn ($v) => number_format((float) $v);
    $range = ['date_from' => $d['from'], 'date_to' => $d['to']];
    $tx = fn (array $q = []) => route('admin.transactions.index', $q);

    /** Change badge: +x% / -x% against the previous period of the same length. */
    $delta = function ($now, $before) {
        if ($before === null || (float) $before == 0.0) return '';
        $diff = round(100 * ($now - $before) / $before, 1);
        $cls = $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'flat');
        $icon = $diff > 0 ? 'bi-arrow-up-right' : ($diff < 0 ? 'bi-arrow-down-right' : 'bi-dash');
        return '<span class="dash-delta dash-delta--' . $cls . '" title="Compared with the previous period"><i class="bi ' . $icon . '"></i>' . ($diff > 0 ? '+' : '') . $diff . '%</span>';
    };

    $hour = (int) now()->format('G');
    $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $nameParts = preg_split('/\s+/', trim((string) (auth()->user()->name ?? '')));
    $greetName = count($nameParts) > 1 ? $nameParts[0] . ' ' . mb_strtoupper(mb_substr(end($nameParts), 0, 1)) . '.' : ($nameParts[0] ?? '');

    $statusBadge = fn ($s) => match ($s) {
        'Paid' => 'green', 'Partially Paid' => 'amber', 'Pending' => 'amber', 'Pledge' => 'violet',
        'Cancelled', 'Failed', 'Refunded' => 'red', default => 'slate',
    };
    $statusLabel = fn ($s) => $s === 'Partially Paid' ? 'Part paid' : $s;
    $methodColour = ['Cash' => 'c5', 'EFT Terminal' => 'c1', 'Bank Transfer' => 'c0', 'Stripe' => 'c3', 'Cheque' => 'c2', 'Other' => 'c6'];

    $sourceUrl = fn ($key) => $tx($range + ['event_id' => $key, 'tab' => 'report']);
    $liveToday = collect($d['events'])->first(fn ($e) => $e->status === 'Ongoing' || $e->today > 0);
    $channelTotal = collect($d['charts']['by_channel'])->sum('total');
    $methodTotal = collect($d['charts']['by_method'])->sum('total');
    $sourceMax = collect($d['charts']['top_sources'])->max('total') ?: 1;
    $term = $d['terminal'];
@endphp

<div class="dash">

    {{-- ── Greeting + period ─────────────────────────────── --}}
    <section class="dash-hero">
        <div>
            <p class="dash-hero__eyebrow"><i class="bi bi-calendar3"></i> {{ now()->format('l j F Y') }}</p>
            <h1 class="dash-hero__title">{{ $greet }}{{ $greetName ? ', ' . $greetName : '' }}</h1>
            <p class="dash-hero__sub">
                {{ $temple['name'] ?? 'Temple' }} · showing <strong>{{ $d['label'] }}</strong>
                ({{ \Carbon\Carbon::parse($d['from'])->format('j M') }} – {{ \Carbon\Carbon::parse($d['to'])->format('j M Y') }})
            </p>
        </div>
        <form class="dash-filters" method="get" action="{{ route('admin.dashboard') }}" data-dash-filters>
            <label class="dash-select">
                <span>Period</span>
                <select name="period" aria-label="Period" data-period>
                    @foreach(\App\Services\TransactionReport::PRESETS as $key => $label)
                        <option value="{{ $key }}" @selected($d['preset'] === $key)>{{ $label }}</option>
                    @endforeach
                    <option value="custom" @selected(!$d['preset'])>Custom dates…</option>
                </select>
            </label>
            <span class="dash-filters" data-custom @if($d['preset']) hidden @endif>
                <label class="dash-select"><span>From</span><input type="date" name="from" value="{{ $d['from'] }}" aria-label="From date"></label>
                <label class="dash-select"><span>To</span><input type="date" name="to" value="{{ $d['to'] }}" aria-label="To date"></label>
                <button type="submit" class="dash-btn dash-btn--primary">Apply</button>
            </span>
            <a class="dash-refresh" href="{{ request()->fullUrl() }}" title="Figures are live. Click to refresh.">
                <i class="bi bi-arrow-clockwise"></i><span>Updated {{ $d['at']->format('g:i a') }}</span>
            </a>
        </form>
    </section>

    @if($liveToday)
    <a class="dash-strip" href="{{ route('admin.events.portal', $liveToday->id) }}">
        <i class="bi bi-broadcast"></i>
        <span><strong>{{ $liveToday->name }}</strong>
            {{ $liveToday->status === 'Ongoing' ? 'is on now' : 'has donations today' }} — {{ $money($liveToday->today) }} received today, {{ $money($liveToday->received) }} so far.</span>
        <span class="ms-auto d-inline-flex align-items-center gap-1 fw-semibold">Open console <i class="bi bi-arrow-right"></i></span>
    </a>
    @endif

    {{-- ── Key figures ───────────────────────────────────── --}}
    <section class="dash-kpis" aria-label="Key figures">
        <a class="dash-kpi" href="{{ $tx($range + ['tab' => 'report', 'grain' => $d['trend']['grain']]) }}">
            <span class="dash-kpi__icon tone-green"><i class="bi bi-cash-coin"></i></span>
            <span class="dash-kpi__label">Received</span>
            <span class="dash-kpi__value">{{ $money($st['total_paid']) }} {!! $delta($st['total_paid'], $st['prev_period_paid']) !!}</span>
            <span class="dash-kpi__sub">{{ $n($st['paid_count']) }} {{ $st['paid_count'] === 1 ? 'payment' : 'payments' }} · average {{ $money($st['average_txn']) }} · previous period {{ $money($st['prev_period_paid']) }}</span>
        </a>

        <a class="dash-kpi" href="{{ $tx(['tab' => 'ledger', 'status' => 'open']) }}">
            <span class="dash-kpi__icon tone-violet"><i class="bi bi-journal-bookmark"></i></span>
            <span class="dash-kpi__label">Still owed</span>
            @if($d['owed']['count'] > 0)
                <span class="dash-kpi__value">{{ $money($d['owed']['total']) }}</span>
                <span class="dash-kpi__sub">{{ $n($d['owed']['pledge_count']) }} {{ $d['owed']['pledge_count'] === 1 ? 'pledge' : 'pledges' }} ({{ $money($d['owed']['pledged']) }}) · {{ $n($d['owed']['pending_count']) }} pending ({{ $money($d['owed']['pending']) }})@if($d['owed']['stale_count']) · {{ $n($d['owed']['stale_count']) }} over 30 days @endif</span>
            @else
                <span class="dash-kpi__value dash-kpi__value--empty">$0</span>
                <span class="dash-kpi__sub">Nothing outstanding — every pledge is paid</span>
            @endif
        </a>

        <a class="dash-kpi" href="{{ $tx($range + ['tab' => 'ledger', 'status' => 'Paid']) }}">
            <span class="dash-kpi__icon tone-rose"><i class="bi bi-people"></i></span>
            <span class="dash-kpi__label">Donors</span>
            <span class="dash-kpi__value">{{ $n($d['donors']['count']) }} {!! $delta($d['donors']['count'], $d['donors']['prev']) !!}</span>
            <span class="dash-kpi__sub">People who gave this period @if($d['donors']['largest'] > 0) · largest gift {{ $money($d['donors']['largest']) }}@endif</span>
        </a>

        <a class="dash-kpi" href="{{ $tx($range + ['tab' => 'terminals']) }}">
            <span class="dash-kpi__icon tone-blue"><i class="bi bi-credit-card-2-front"></i></span>
            <span class="dash-kpi__label">Card approvals</span>
            @if($term['rate'] !== null)
                <span class="dash-kpi__value">{{ rtrim(rtrim(number_format($term['rate'], 1), '0'), '.') }}<small>%</small></span>
                <span class="dash-progress" role="progressbar" aria-valuenow="{{ (int) $term['rate'] }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ min(100, $term['rate']) }}%"></span></span>
                <span class="dash-kpi__sub">{{ $n($term['approved']) }} approved · {{ $n($term['declined']) }} declined @if($term['cancelled']) · {{ $n($term['cancelled']) }} cancelled at the terminal @endif</span>
            @else
                <span class="dash-kpi__value dash-kpi__value--empty">—</span>
                <span class="dash-kpi__sub">No card payments this period</span>
            @endif
        </a>
    </section>

    {{-- ── Trend + attention ─────────────────────────────── --}}
    <section class="dash-grid">
        <article class="dash-card dash-span-2">
            <header class="dash-card__head">
                <h2><i class="bi bi-bar-chart-line"></i> Money received</h2>
                <span class="dash-card__hint">By {{ $d['trend']['grain'] }}, split by how it was paid</span>
            </header>
            @if($st['total_paid'] > 0)
                <div class="dash-chart" style="height:250px"><canvas id="chTrend" aria-label="Money received by {{ $d['trend']['grain'] }}"></canvas></div>
            @else
                <p class="dash-empty"><i class="bi bi-inbox"></i> Nothing received in this period.</p>
            @endif
        </article>

        <article class="dash-card dash-span-2">
            <header class="dash-card__head">
                <h2><i class="bi bi-flag"></i> Needs attention</h2>
                <span class="dash-card__hint">{{ count($d['attention']) ? count($d['attention']) . ' to look at' : 'Nothing waiting' }}</span>
            </header>
            @if($d['attention'])
                <ul class="dash-attn">
                    @foreach($d['attention'] as $a)
                    <li><a href="{{ $a['url'] }}">
                        <span class="dash-attn__icon tone-{{ $a['tone'] }}"><i class="bi {{ $a['icon'] }}"></i></span>
                        <span class="dash-attn__body"><strong>{{ $a['title'] }}</strong><small>{{ $a['sub'] }}</small></span>
                        <i class="bi bi-chevron-right dash-attn__go"></i>
                    </a></li>
                    @endforeach
                </ul>
            @else
                <div class="dash-allclear"><i class="bi bi-check-circle-fill"></i> All clear — no transfers to confirm, overdue pledges, card declines or waiting chats.</div>
            @endif
        </article>
    </section>

    {{-- ── Breakdowns ─────────────────────────────────────── --}}
    <section class="dash-grid">
        <article class="dash-card">
            <header class="dash-card__head">
                <h2><i class="bi bi-diagram-3"></i> Where it came from</h2>
            </header>
            @if(count($d['charts']['top_sources']))
                <ul class="dash-bars">
                    @foreach($d['charts']['top_sources'] as $i => $s)
                    <li>
                        <span class="dash-bars__label" title="{{ $s['label'] }}"><a href="{{ $sourceUrl($s['key']) }}">{{ $s['label'] }}</a></span>
                        <span class="dash-bars__track"><span class="dash-bars__fill c{{ $i % 7 }}" style="width:{{ round(100 * $s['total'] / $sourceMax) }}%"></span></span>
                        <span class="dash-bars__val">{{ $money($s['total']) }}</span>
                    </li>
                    @endforeach
                </ul>
            @else
                <p class="dash-empty">Nothing received in this period.</p>
            @endif
        </article>

        <article class="dash-card">
            <header class="dash-card__head">
                <h2><i class="bi bi-wallet2"></i> How people paid</h2>
            </header>
            @if($methodTotal > 0)
                <ul class="dash-bars">
                    @foreach($d['charts']['by_method'] as $m)
                    @php $key = \App\Services\TransactionReport::normaliseMethod($m['label']); @endphp
                    <li>
                        <span class="dash-bars__label"><a href="{{ $tx($range + ['tab' => 'ledger', 'payment_method' => $m['label']]) }}">{{ \App\Services\TransactionReport::methodLabel($key === 'Other' ? ($m['label'] ?: 'Other') : $key) }}</a></span>
                        <span class="dash-bars__track"><span class="dash-bars__fill {{ $methodColour[$key] ?? 'c6' }}" style="width:{{ round(100 * $m['total'] / $methodTotal) }}%"></span></span>
                        <span class="dash-bars__val">{{ $money($m['total']) }}<small>{{ round(100 * $m['total'] / $methodTotal) }}%</small></span>
                    </li>
                    @endforeach
                </ul>
            @else
                <p class="dash-empty">Nothing received in this period.</p>
            @endif
        </article>

        <article class="dash-card">
            <header class="dash-card__head">
                <h2><i class="bi bi-shop"></i> Channels</h2>
            </header>
            @if($channelTotal > 0)
                <div class="dash-donut">
                    <div class="dash-chart" style="height:160px"><canvas id="chChannels" aria-label="Money received by channel"></canvas></div>
                    <div class="dash-donut__centre"><strong>{{ count($d['charts']['by_channel']) }}</strong><span>{{ count($d['charts']['by_channel']) === 1 ? 'channel' : 'channels' }}</span></div>
                </div>
                <ul class="dash-legend">
                    @foreach($d['charts']['by_channel'] as $i => $c)
                    <li>
                        <span class="dash-legend__dot c{{ $i % 7 }}"></span>
                        <a class="dash-legend__name" href="{{ $tx($range + ['tab' => 'ledger', 'channel' => $c['key']]) }}" title="{{ $c['label'] }}">{{ $c['label'] }}</a>
                        <span class="dash-legend__val">{{ round(100 * $c['total'] / $channelTotal) }}<small>%</small></span>
                    </li>
                    @endforeach
                </ul>
            @else
                <p class="dash-empty">Nothing received in this period.</p>
            @endif
        </article>

        <article class="dash-card">
            <header class="dash-card__head">
                <h2><i class="bi bi-lightbulb"></i> Insights</h2>
            </header>
            <div class="d-flex flex-column gap-2">
                @foreach($d['insights'] as $in)
                @php $tone = ['positive' => 'green', 'warning' => 'amber', 'info' => 'blue'][$in['tone']] ?? 'slate'; @endphp
                <div class="dash-insight">
                    <span class="dash-insight__icon tone-{{ $tone }}"><i class="bi {{ $in['icon'] }}"></i></span>
                    <span><strong>{{ $in['title'] }}</strong><small>{{ $in['body'] }}</small></span>
                </div>
                @endforeach
            </div>
        </article>
    </section>

    {{-- ── Events + quick actions ─────────────────────────── --}}
    <section class="dash-grid">
        <article class="dash-card dash-span-2">
            <header class="dash-card__head">
                <h2><i class="bi bi-stars"></i> Upcoming &amp; live events</h2>
                <a class="dash-card__link" href="{{ route('admin.events.index') }}">All events <i class="bi bi-arrow-right"></i></a>
            </header>
            @if($d['events'])
                <ul class="dash-events">
                    @foreach($d['events'] as $e)
                    <li>
                        @if($e->date)
                            <span class="dash-date"><strong>{{ $e->date->format('j') }}</strong><span>{{ $e->date->format('M') }}</span></span>
                        @else
                            <span class="dash-date"><strong>—</strong><span>TBC</span></span>
                        @endif
                        <span class="dash-events__body">
                            <strong>{{ $e->name }}</strong>
                            <small>
                                <span class="dash-badge dash-badge--{{ $e->status === 'Ongoing' ? 'green' : 'slate' }}">{{ $e->status }}</span>
                                {{ $money($e->received) }} received @if($e->owed > 0) · {{ $money($e->owed) }} still owed @endif · {{ $n($e->gifts) }} {{ $e->gifts === 1 ? 'gift' : 'gifts' }}
                            </small>
                        </span>
                        <span class="dash-events__links">
                            <a href="{{ route('admin.events.portal', $e->id) }}">Console</a>
                            <a class="primary" href="{{ route('admin.events.pos', $e->id) }}"><i class="bi bi-cart3"></i> POS</a>
                        </span>
                        @if($e->collected_pct !== null)
                        <span class="dash-events__meter">
                            <span class="dash-progress" role="progressbar" aria-label="Share of pledged money collected" aria-valuenow="{{ $e->collected_pct }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ $e->collected_pct }}%"></span></span>
                            {{ $e->collected_pct }}% of pledged collected
                        </span>
                        @endif
                    </li>
                    @endforeach
                </ul>
            @else
                <p class="dash-empty"><i class="bi bi-calendar"></i> No upcoming events. <a href="{{ route('admin.events.index') }}">Create one in Events.</a></p>
            @endif
        </article>

        <article class="dash-card dash-span-2">
            <header class="dash-card__head">
                <h2><i class="bi bi-lightning-charge"></i> Quick actions</h2>
            </header>
            <div class="dash-actions">
                @foreach($d['actions'] as $a)
                <a class="dash-action" href="{{ $a['url'] }}">
                    <span class="dash-action__icon tone-{{ $a['tone'] }}"><i class="bi {{ $a['icon'] }}"></i></span>
                    <span>{{ $a['label'] }}</span>
                </a>
                @endforeach
            </div>
        </article>
    </section>

    {{-- ── Lists ──────────────────────────────────────────── --}}
    <section class="dash-grid">
        <article class="dash-card dash-span-2">
            <header class="dash-card__head">
                <h2><i class="bi bi-receipt"></i> Latest transactions</h2>
                <a class="dash-card__link" href="{{ $tx(['tab' => 'ledger']) }}">All transactions <i class="bi bi-arrow-right"></i></a>
            </header>
            @if(count($d['recent']))
            <div class="dash-table-wrap">
                <table class="dash-table">
                    <thead><tr><th>Donor</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>When</th></tr></thead>
                    <tbody>
                    @foreach($d['recent'] as $r)
                        @php
                            $who = trim((string) ($r->donor ?? '')) ?: ($r->is_tickets ? 'Ticket customer' : 'Anonymous');
                            $parts = preg_split('/\s+/', $who);
                            $ini = mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
                        @endphp
                        <tr>
                            <td>
                                <span class="dash-person">
                                    <span class="dash-avatar">{{ $ini }}</span>
                                    <span class="min-w-0"><strong>{{ $who }}</strong><small>{{ $r->source_label }} · {{ $r->channel_label }}</small></span>
                                </span>
                            </td>
                            <td class="muted">{{ $r->payment_method ? \App\Services\TransactionReport::methodLabel($r->payment_method) : '—' }}</td>
                            <td class="num"><strong>{{ $money($r->amount, 2) }}</strong></td>
                            <td><span class="dash-badge dash-badge--{{ $statusBadge($r->status) }}">{{ $statusLabel($r->status) }}</span></td>
                            <td class="muted text-nowrap" title="{{ $r->created_at->format('j M Y, g:i a') }}">{{ $r->created_at->isToday() ? $r->created_at->format('g:i a') : $r->created_at->format('j M') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @else
                <p class="dash-empty">No transactions yet.</p>
            @endif
        </article>

        <article class="dash-card dash-span-2">
            <header class="dash-card__head">
                <h2><i class="bi bi-clock-history"></i> Recent activity</h2>
                <a class="dash-card__link" href="{{ route('admin.logs.index') }}">Audit log <i class="bi bi-arrow-right"></i></a>
            </header>
            @if($d['activity'])
                <ul class="dash-activity" style="grid-template-columns: minmax(0, 1fr);">
                    @foreach($d['activity'] as $a)
                    <li>
                        <span class="dash-activity__icon tone-{{ $a->tone }}"><i class="bi {{ $a->icon }}"></i></span>
                        <span class="dash-activity__text" title="{{ $a->text }}">{{ $a->text }}@if($a->by)<small>by {{ $a->by }}</small>@endif</span>
                        @if($a->at)<time datetime="{{ $a->at->toIso8601String() }}">{{ $a->at->isToday() ? $a->at->format('g:i a') : $a->at->format('j M, g:i a') }}</time>@endif
                    </li>
                    @endforeach
                </ul>
            @else
                <p class="dash-empty">No activity recorded yet.</p>
            @endif
        </article>
    </section>
</div>

<script type="application/json" id="dash-data">{!! json_encode([
    'trend' => $d['trend'],
    'channels' => collect($d['charts']['by_channel'])->map(fn ($c) => ['label' => $c['label'], 'total' => round($c['total'], 2)])->values(),
    'currency' => ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : (($temple['currency'] ?? '') . ' '),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
@endsection

@section('page-js')
@if(in_array($tab, ['chats', 'prev_chats'], true))
<script>
    const BASE_URL = '{{ url("/") }}';
    $(document).ready(function() {
        @include('admin.dashboard.chats-js')
    });
</script>
@elseif(!$tab)
<script src="{{ asset('vendor/chartjs/chart.min.js') }}"></script>
<script>
(function () {
    // Period picker: presets apply at once; "Custom dates…" reveals the from/to fields.
    const form = document.querySelector('[data-dash-filters]');
    const period = form && form.querySelector('[data-period]');
    const custom = form && form.querySelector('[data-custom]');
    if (period) {
        period.addEventListener('change', function () {
            if (period.value === 'custom') { custom.hidden = false; return; }
            custom.querySelectorAll('input').forEach(i => i.disabled = true);
            form.submit();
        });
        form.addEventListener('submit', function () {
            if (period.value !== 'custom') custom.querySelectorAll('input').forEach(i => i.disabled = true);
        });
    }

    const el = document.getElementById('dash-data');
    if (!el || typeof Chart === 'undefined') return;
    const data = JSON.parse(el.textContent);
    const cur = data.currency;
    const fmt = v => cur + Number(v).toLocaleString(undefined, { maximumFractionDigits: 0 });
    const font = "'Plus Jakarta Sans', 'Inter', system-ui, sans-serif";
    Chart.defaults.font.family = font;
    Chart.defaults.color = '#78716c';

    const methodColour = { 'Cash': '#16a34a', 'EFT Terminal': '#2563eb', 'Bank Transfer': '#b8863a', 'Stripe': '#7c3aed', 'Cheque': '#0d9488', 'Other': '#a8a29e' };
    const palette = ['#b8863a', '#2563eb', '#0d9488', '#7c3aed', '#db2777', '#16a34a', '#78716c'];

    const trendEl = document.getElementById('chTrend');
    if (trendEl) {
        new Chart(trendEl, {
            type: 'bar',
            data: {
                labels: data.trend.labels,
                datasets: data.trend.series.map(s => ({
                    label: s.label, data: s.values, backgroundColor: methodColour[s.method] || '#a8a29e',
                    borderRadius: 4, borderSkipped: false, maxBarThickness: 34, stack: 'r',
                })),
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, pointStyle: 'rectRounded', padding: 14 } },
                    tooltip: {
                        callbacks: {
                            label: c => ' ' + c.dataset.label + ': ' + fmt(c.parsed.y),
                            footer: items => 'Total: ' + fmt(items.reduce((a, i) => a + i.parsed.y, 0)),
                        },
                        filter: i => i.parsed.y > 0,
                    },
                },
                scales: {
                    x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
                    y: { stacked: true, beginAtZero: true, grid: { color: '#f2ede6' }, border: { display: false }, ticks: { callback: v => fmt(v), maxTicksLimit: 5 } },
                },
            },
        });
    }

    const chEl = document.getElementById('chChannels');
    if (chEl && data.channels.length) {
        const total = data.channels.reduce((a, c) => a + c.total, 0);
        new Chart(chEl, {
            type: 'doughnut',
            data: {
                labels: data.channels.map(c => c.label),
                datasets: [{ data: data.channels.map(c => c.total), backgroundColor: data.channels.map((c, i) => palette[i % palette.length]), borderWidth: 2, borderColor: '#fff' }],
            },
            options: {
                maintainAspectRatio: false, cutout: '68%',
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: c => ' ' + c.label + ': ' + fmt(c.parsed) + ' (' + Math.round(100 * c.parsed / total) + '%)' } },
                },
            },
        });
    }
})();
</script>
@endif
@endsection
