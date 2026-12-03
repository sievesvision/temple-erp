@extends('admin.layouts.app')

{{-- Transactions › Overview (scope 'all') and Transactions › Tickets (scope 'tickets').
     One financial year (top bar), two views: Insights (nothing to run — figures, charts
     and the period table) and All transactions (the records, with instant filters,
     including Month and From / To inside the year). Data:
     OrganisationReportController::show() → App\Services\TransactionReport. --}}

@section('title', $scope === 'tickets' ? 'Tickets' : 'Transactions')

@php
    $isTickets = $scope === 'tickets';
    $route = $isTickets ? 'admin.transactions.tickets' : 'admin.transactions.index';
    $money = fn ($v, $dp = 0) => \App\Services\AdminDashboard::money((float) $v, $dp);
    $n = fn ($v) => number_format((float) $v);
    $fyQ = ['fy' => $fy];
    $filterQ = array_filter(['type' => $isTickets ? null : $list['type'], 'method' => $list['method'], 'status' => $list['status'], 'channel' => $list['channel']]);
    $listQ = $filterQ + array_filter($dates);
    $url = fn (array $q = []) => route($route, array_filter(array_merge($fyQ, $q), fn ($v) => $v !== null && $v !== ''));
    $terminalQ = $fy === 'all' ? ['period' => 'all'] : ['period' => 'custom', 'from' => $from, 'to' => $to];
    $d = fn ($v) => \Carbon\Carbon::parse($v)->format('j M Y');
    $exportQ = array_filter([
        'date_from' => $ledgerFilters['date_from'], 'date_to' => $ledgerFilters['date_to'], 'grain' => $grain,
        'event_id' => $isTickets ? 'tickets' : ($list['type'] ?: null),
        'payment_method' => $list['method'] ?: null, 'status' => $list['status'] ?: null, 'channel' => $list['channel'] ?: null,
    ]);
    $statusBadge = fn ($s) => match ($s) { 'Paid' => 'green', 'Partially Paid', 'Pending' => 'amber', 'Pledge' => 'violet', 'Cancelled', 'Failed' => 'red', default => 'slate' };
    $statusLabel = fn ($s) => $s === 'Partially Paid' ? 'Part paid' : $s;
    $methodColour = ['Cash' => 'c5', 'EFT Terminal' => 'c1', 'Bank Transfer' => 'c0', 'Stripe' => 'c3', 'Cheque' => 'c2', 'Other' => 'c6'];
    $methodTotal = collect($charts['by_method'])->sum('total');
    $channelTotal = collect($charts['by_channel'])->sum('total');
    $typeTotal = collect($charts['by_type'])->sum('total');
    $sourceMax = collect($charts['top_sources'])->max('total') ?: 1;
    $salesMax = $ticketSales->max('total') ?: 1;
    $delta = $stats['change_pct'];
    $grainNames = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];
    $periodUnit = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'][$grain];
    $statusCounts = collect($charts['by_status'])->pluck('total', 'label');
    $listCount = $rows->count();
@endphp

@section('appbar-tools')
    @include('admin.partials.fy-picker', ['action' => route($route), 'keep' => ['tab' => $tab, 'grain' => request('grain')] + $filterQ])
    <div class="dropdown">
        <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1"></i>Export</button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="{{ route('admin.transactions.export.excel', $exportQ) }}"><i class="bi bi-file-earmark-excel me-2 text-success"></i>Excel (all sheets)</a></li>
            <li><a class="dropdown-item" href="{{ route('admin.transactions.export.pdf', $exportQ) }}"><i class="bi bi-file-earmark-pdf me-2 text-danger"></i>PDF</a></li>
        </ul>
    </div>
    @if($isTickets)
        <a href="{{ route('admin.tickets.pos') }}" class="btn btn-primary"><i class="bi bi-cart3 me-1"></i>Ticket POS</a>
    @endif
@endsection

@section('content')
<div class="dash">
    <nav class="adm-tabs" role="tablist" aria-label="{{ $isTickets ? 'Tickets' : 'Transactions' }} views">
        <a href="{{ $url(['tab' => 'insights'] + $listQ) }}" data-tab="insights" role="tab" class="{{ $tab === 'insights' ? 'is-active' : '' }}" aria-selected="{{ $tab === 'insights' ? 'true' : 'false' }}"><i class="bi bi-graph-up"></i>Insights</a>
        <a href="{{ $url(['tab' => 'list'] + $listQ) }}" data-tab="list" role="tab" class="{{ $tab === 'list' ? 'is-active' : '' }}" aria-selected="{{ $tab === 'list' ? 'true' : 'false' }}"><i class="bi bi-list-ul"></i>{{ $isTickets ? 'All orders' : 'All transactions' }} <span class="adm-tabs__count">{{ $n($listCount) }}{{ $listCount >= 1000 ? '+' : '' }}</span></a>
        @if($isTickets && Route::has('admin.tickets.index'))
            <a href="{{ route('admin.tickets.index') }}" class="ms-auto"><i class="bi bi-ticket-detailed"></i>Ticket catalogue</a>
        @endif
    </nav>

    {{-- ═════════════ Insights ═════════════ --}}
    <div class="adm-pane {{ $tab === 'insights' ? 'is-active' : '' }}" data-pane="insights" id="insightsBody">
        <p class="dash-card__hint mb-0">{{ $isTickets ? 'Ticket sales' : 'Every donation, pledge and ticket order' }} for <strong>{{ $label }}</strong>@if($from) ({{ $d($from) }} – {{ $d($to) }})@endif.</p>

        <section class="dash-kpis" aria-label="Key figures">
            <div class="dash-kpi">
                <span class="dash-kpi__icon tone-green"><i class="bi bi-cash-coin"></i></span>
                <span class="dash-kpi__label">Received</span>
                <span class="dash-kpi__value">{{ $money($stats['total_paid']) }}
                    @if($delta !== null && $fy !== 'all')<span class="dash-delta dash-delta--{{ $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat') }}" title="Compared with the same dates last year, {{ $d($stats['prev_from']) }} – {{ $d($stats['prev_to']) }}"><i class="bi bi-arrow-{{ $delta >= 0 ? 'up' : 'down' }}-right"></i>{{ $delta > 0 ? '+' : '' }}{{ $delta }}%</span>@endif
                </span>
                <span class="dash-kpi__sub">@if($fy !== 'all')Same dates last year {{ $money($stats['prev_period_paid']) }}@else Since the first record @endif</span>
            </div>
            <div class="dash-kpi">
                <span class="dash-kpi__icon tone-blue"><i class="bi bi-receipt"></i></span>
                <span class="dash-kpi__label">{{ $isTickets ? 'Orders paid' : 'Payments' }}</span>
                <span class="dash-kpi__value">{{ $n($stats['paid_count']) }}</span>
                <span class="dash-kpi__sub">Average {{ $money($stats['average_txn'], 2) }} {{ $isTickets ? 'per order' : 'per payment' }}</span>
            </div>
            <a class="dash-kpi" href="{{ $url(['tab' => 'list', 'status' => 'open']) }}">
                <span class="dash-kpi__icon tone-violet"><i class="bi bi-hourglass-split"></i></span>
                <span class="dash-kpi__label">{{ $isTickets ? 'Pending orders' : 'Still owed' }}</span>
                <span class="dash-kpi__value {{ $stats['pending_amount'] > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $money($stats['pending_amount']) }}</span>
                <span class="dash-kpi__sub">{{ $n($stats['pending_count']) }} {{ $isTickets ? 'orders not yet paid' : 'pledges & pending payments' }}</span>
            </a>
            @if($isTickets)
            <div class="dash-kpi">
                <span class="dash-kpi__icon tone-rose"><i class="bi bi-ticket-perforated"></i></span>
                <span class="dash-kpi__label">Tickets sold</span>
                <span class="dash-kpi__value">{{ $n($ticketSales->sum('quantity')) }}</span>
                <span class="dash-kpi__sub">{{ $ticketSales->count() }} {{ $ticketSales->count() === 1 ? 'ticket type' : 'ticket types' }}@if($ticketSales->isNotEmpty()) · best seller {{ $ticketSales->sortByDesc('quantity')->first()->name }}@endif</span>
            </div>
            @else
            <a class="dash-kpi" href="{{ route('admin.transactions.terminals', $terminalQ) }}" title="Open the card terminal log">
                <span class="dash-kpi__icon tone-blue"><i class="bi bi-credit-card-2-front"></i></span>
                <span class="dash-kpi__label">Card approvals</span>
                @if($terminal && $terminal['rate'] !== null)
                    <span class="dash-kpi__value">{{ rtrim(rtrim(number_format($terminal['rate'], 1), '0'), '.') }}<small>%</small></span>
                    <span class="dash-progress" role="progressbar" aria-valuenow="{{ (int) $terminal['rate'] }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ min(100, $terminal['rate']) }}%"></span></span>
                    <span class="dash-kpi__sub">{{ $n($terminal['approved']) }} approved · {{ $n($terminal['declined']) }} declined @if($terminal['cancelled']) · {{ $n($terminal['cancelled']) }} cancelled @endif</span>
                @else
                    <span class="dash-kpi__value dash-kpi__value--empty">—</span>
                    <span class="dash-kpi__sub">No card terminal payments in this period</span>
                @endif
            </a>
            @endif
        </section>

        <section class="dash-grid">
            <article class="dash-card dash-span-3">
                <header class="dash-card__head">
                    <h2><i class="bi bi-bar-chart-line"></i> Money received</h2>
                    <span class="dash-card__hint">By {{ $trend['grain'] }}, split by how it was paid</span>
                </header>
                @if($stats['total_paid'] > 0)
                    <div class="dash-chart" style="height:260px"><canvas id="chTrend" aria-label="Money received by {{ $trend['grain'] }}"></canvas></div>
                @else
                    <p class="dash-empty"><i class="bi bi-inbox"></i> Nothing received in this period.</p>
                @endif
            </article>

            @if($isTickets)
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-trophy"></i> Best sellers</h2></header>
                @if($ticketSales->isNotEmpty())
                    <ul class="dash-bars">
                        @foreach($ticketSales->take(7) as $i => $t)
                        <li>
                            <span class="dash-bars__label" title="{{ $t->name }}">{{ $t->name }}</span>
                            <span class="dash-bars__track"><span class="dash-bars__fill c{{ $i % 7 }}" style="width:{{ round(100 * $t->total / $salesMax) }}%"></span></span>
                            <span class="dash-bars__val">{{ $money($t->total) }}<small>× {{ $n($t->quantity) }}</small></span>
                        </li>
                        @endforeach
                    </ul>
                @else
                    <p class="dash-empty">No tickets sold in this period.</p>
                @endif
            </article>
            @else
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-pie-chart"></i> By type</h2></header>
                @if($typeTotal > 0)
                    <ul class="dash-bars">
                        @foreach($charts['by_type'] as $i => $t)
                        <li>
                            <span class="dash-bars__label"><a href="{{ $url(['tab' => 'list', 'type' => $t['key']]) }}">{{ $t['label'] }}</a></span>
                            <span class="dash-bars__track"><span class="dash-bars__fill c{{ $i }}" style="width:{{ round(100 * $t['total'] / $typeTotal) }}%"></span></span>
                            <span class="dash-bars__val">{{ $money($t['total']) }}<small>{{ round(100 * $t['total'] / $typeTotal) }}%</small></span>
                        </li>
                        @endforeach
                    </ul>
                @else
                    <p class="dash-empty">Nothing received in this period.</p>
                @endif
            </article>
            @endif
        </section>

        <section class="dash-grid">
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-wallet2"></i> How people paid</h2></header>
                @if($methodTotal > 0)
                    <ul class="dash-bars">
                        @foreach($charts['by_method'] as $m)
                        @php $key = \App\Services\TransactionReport::normaliseMethod($m['label']); @endphp
                        <li>
                            <span class="dash-bars__label"><a href="{{ $url(['tab' => 'list', 'method' => $m['label']]) }}">{{ \App\Services\TransactionReport::methodLabel($key === 'Other' ? ($m['label'] ?: 'Other') : $key) }}</a></span>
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
                <header class="dash-card__head"><h2><i class="bi bi-shop"></i> Channels</h2></header>
                @if($channelTotal > 0)
                    <div class="dash-donut">
                        <div class="dash-chart" style="height:150px"><canvas id="chChannels" aria-label="Money received by channel"></canvas></div>
                        <div class="dash-donut__centre"><strong>{{ count($charts['by_channel']) }}</strong><span>{{ count($charts['by_channel']) === 1 ? 'channel' : 'channels' }}</span></div>
                    </div>
                    <ul class="dash-legend">
                        @foreach($charts['by_channel'] as $i => $c)
                        <li>
                            <span class="dash-legend__dot c{{ $i % 7 }}"></span>
                            <a class="dash-legend__name" href="{{ $url(['tab' => 'list', 'channel' => $c['key']]) }}" title="{{ $c['label'] }}">{{ $c['label'] }}</a>
                            <span class="dash-legend__val">{{ round(100 * $c['total'] / $channelTotal) }}<small>%</small></span>
                        </li>
                        @endforeach
                    </ul>
                @else
                    <p class="dash-empty">Nothing received in this period.</p>
                @endif
            </article>

            @if(!$isTickets)
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-diagram-3"></i> Top sources</h2></header>
                @if(count($charts['top_sources']))
                    <ul class="dash-bars">
                        @foreach($charts['top_sources'] as $i => $s)
                        <li>
                            <span class="dash-bars__label" title="{{ $s['label'] }}"><a href="{{ $url(['tab' => 'list', 'type' => $s['key']]) }}">{{ $s['label'] }}</a></span>
                            <span class="dash-bars__track"><span class="dash-bars__fill c{{ $i % 7 }}" style="width:{{ round(100 * $s['total'] / $sourceMax) }}%"></span></span>
                            <span class="dash-bars__val">{{ $money($s['total']) }}</span>
                        </li>
                        @endforeach
                    </ul>
                @else
                    <p class="dash-empty">Nothing received in this period.</p>
                @endif
            </article>
            @else
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-check2-square"></i> Order status</h2></header>
                <ul class="dash-legend">
                    @foreach(['Paid', 'Pending', 'Cancelled'] as $s)
                    <li>
                        <span class="dash-legend__dot" style="background:var(--bs-{{ ['Paid' => 'success', 'Pending' => 'warning', 'Cancelled' => 'danger'][$s] }})"></span>
                        <a class="dash-legend__name" href="{{ $url(['tab' => 'list', 'status' => $s]) }}">{{ $s }}</a>
                        <span class="dash-legend__val">{{ $n($statusCounts[$s] ?? 0) }}</span>
                    </li>
                    @endforeach
                </ul>
            </article>
            @endif

            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-lightbulb"></i> Insights</h2></header>
                <div class="d-flex flex-column gap-2">
                    @forelse(array_slice($insights, 0, 4) as $in)
                    @php $tone = ['positive' => 'green', 'warning' => 'amber', 'info' => 'blue'][$in['tone']] ?? 'slate'; @endphp
                    <div class="dash-insight">
                        <span class="dash-insight__icon tone-{{ $tone }}"><i class="bi {{ $in['icon'] }}"></i></span>
                        <span><strong>{{ $in['title'] }}</strong><small>{{ $in['body'] }}</small></span>
                    </div>
                    @empty
                    <p class="dash-empty">Not enough activity in this period for insights.</p>
                    @endforelse
                </div>
            </article>
        </section>

        <article class="dash-card" id="periodReport">
            <header class="dash-card__head">
                <h2><i class="bi bi-table"></i> {{ $grainNames[$grain] }} breakdown</h2>
                <nav class="dash-seg" aria-label="Group by">
                    @foreach($grainNames as $key => $label)
                        <a href="{{ $url(['grain' => $key, 'tab' => 'insights'] + $listQ) }}#periodReport" class="{{ $grain === $key ? 'is-active' : '' }}">{{ $label }}</a>
                    @endforeach
                </nav>
            </header>
            @if(count($periodTable['rows']))
            <div class="dash-table-wrap">
                <table class="dash-table" id="periodTable">
                    <thead>
                        <tr>
                            <th>{{ $periodUnit }}</th>
                            <th class="num">{{ $isTickets ? 'Orders' : 'Payments' }}</th>
                            <th class="num">Received</th>
                            @foreach($periodTable['columns'] as $m)
                                <th class="num">{{ \App\Services\TransactionReport::methodLabel($m) }}</th>
                            @endforeach
                            <th class="num">{{ $isTickets ? 'Pending' : 'Still owed' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($periodTable['rows'] as $b)
                        <tr>
                            <td><a href="{{ $url(['tab' => 'list', 'from' => $b['from'], 'to' => $b['to']]) }}" title="See these transactions">{{ $b['label'] }}</a></td>
                            <td class="num">{{ $n($b['count']) }}</td>
                            <td class="num"><strong>{{ $money($b['received'], 2) }}</strong></td>
                            @foreach($periodTable['columns'] as $m)
                                <td class="num {{ ($b['methods'][$m] ?? 0) > 0 ? '' : 'muted' }}">{{ ($b['methods'][$m] ?? 0) > 0 ? $money($b['methods'][$m], 2) : '—' }}</td>
                            @endforeach
                            <td class="num {{ $b['owed'] > 0 ? '' : 'muted' }}">{{ $b['owed'] > 0 ? $money($b['owed'], 2) : '—' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total</td>
                            <td class="num">{{ $n($periodTable['totals']['count']) }}</td>
                            <td class="num">{{ $money($periodTable['totals']['received'], 2) }}</td>
                            @foreach($periodTable['columns'] as $m)
                                <td class="num">{{ $money($periodTable['totals']['methods'][$m], 2) }}</td>
                            @endforeach
                            <td class="num">{{ $money($periodTable['totals']['owed'], 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @else
                <p class="dash-empty"><i class="bi bi-inbox"></i> Nothing received or owed in this period.</p>
            @endif
        </article>
    </div>

    {{-- ═════════════ All transactions ═════════════ --}}
    <div class="adm-pane {{ $tab === 'list' ? 'is-active' : '' }}" data-pane="list">
        <form class="adm-toolbar" method="get" action="{{ route($route) }}" data-autosubmit>
            <input type="hidden" name="fy" value="{{ $fy }}">
            <input type="hidden" name="tab" value="list">
            @unless($isTickets)
            <label class="adm-filter {{ $list['type'] ? 'is-set' : '' }}"><span>Type</span>
                <select name="type" aria-label="Type">
                    <option value="">All types</option>
                    @foreach(\App\Services\TransactionReport::TYPES as $k => $v)
                        <option value="{{ $k }}" @selected($list['type'] === $k)>{{ $v }}</option>
                    @endforeach
                    @if($events->isNotEmpty())
                    <optgroup label="One event">
                        @foreach($events as $e)
                            <option value="{{ $e->event_id }}" @selected((string) $list['type'] === (string) $e->event_id)>{{ $e->event_name }}</option>
                        @endforeach
                    </optgroup>
                    @endif
                </select>
            </label>
            @endunless
            <label class="adm-filter {{ $list['method'] ? 'is-set' : '' }}"><span>Method</span>
                <select name="method" aria-label="Payment method">
                    <option value="">Any</option>
                    @foreach(\App\Services\PaymentMethods::enabled() as $m)
                        <option value="{{ $m }}" @selected($list['method'] === $m)>{{ \App\Services\TransactionReport::methodLabel($m) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="adm-filter {{ $list['status'] ? 'is-set' : '' }}"><span>Status</span>
                <select name="status" aria-label="Status">
                    <option value="">Any</option>
                    @unless($isTickets)<option value="open" @selected($list['status'] === 'open')>Still owed</option>@endunless
                    @foreach($isTickets ? ['Paid', 'Pending', 'Cancelled'] : \App\Services\TransactionReport::STATUSES as $s)
                        <option value="{{ $s }}" @selected($list['status'] === $s)>{{ $statusLabel($s) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="adm-filter {{ $list['channel'] ? 'is-set' : '' }}"><span>Channel</span>
                <select name="channel" aria-label="Channel">
                    <option value="">Any</option>
                    @foreach(\App\Services\TransactionChannel::all() as $c)
                        <option value="{{ $c }}" @selected($list['channel'] === $c)>{{ \App\Services\TransactionChannel::label($c) }}</option>
                    @endforeach
                    <option value="unknown" @selected($list['channel'] === 'unknown')>Not recorded</option>
                </select>
            </label>
            @if($months)
            <label class="adm-filter {{ $dates['month'] ? 'is-set' : '' }}"><span>Month</span>
                <select name="month" aria-label="Month" data-month>
                    <option value="">Whole year</option>
                    @foreach(array_reverse($months, true) as $k => $v)
                        <option value="{{ $k }}" @selected($dates['month'] === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            <label class="adm-filter {{ $dates['from'] || $dates['to'] ? 'is-set' : '' }}"><span>Dates</span>
                <input type="date" name="from" value="{{ $dates['from'] }}" aria-label="From date" data-date @if($from) min="{{ $from }}" max="{{ $to }}" @endif>
                <span class="adm-filter__to">to</span>
                <input type="date" name="to" value="{{ $dates['to'] }}" aria-label="To date" data-date @if($from) min="{{ $from }}" max="{{ $to }}" @endif>
            </label>
            @if($listQ)
                <a class="adm-clear" href="{{ $url(['tab' => 'list']) }}"><i class="bi bi-x-circle me-1"></i>Clear filters</a>
            @endif
            <span class="adm-toolbar__spacer"></span>
            @if(array_filter($dates))<span class="adm-toolbar__note">Showing {{ $d($ledgerFilters['date_from']) }} – {{ $d($ledgerFilters['date_to']) }}</span>@endif
            <noscript><button type="submit" class="btn btn-primary btn-sm">Apply</button></noscript>
        </form>

        <article class="dash-card dash-card--flush">
            <div class="dash-table-wrap">
                <table class="dash-table" id="ledgerTable" data-noun="{{ $isTickets ? 'orders' : 'transactions' }}">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>{{ $isTickets ? 'Customer' : 'Donor / customer' }}</th>
                            <th>{{ $isTickets ? 'Order' : 'Type' }}</th>
                            <th>Channel</th>
                            <th>Method</th>
                            <th class="num">Amount</th>
                            <th>Status</th>
                            @if($isTickets)<th>Sold by</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                        <tr data-status="{{ strtolower($row->status) }}">
                            <td class="text-nowrap" data-order="{{ $row->created_at->timestamp }}">{{ $row->created_at->format('j M Y') }}<small class="d-block text-muted">{{ $row->created_at->format('g:i a') }}</small></td>
                            <td>{{ $row->donor ?: ($row->is_tickets ? 'Walk-in' : 'Anonymous') }}</td>
                            <td>
                                @if($isTickets)
                                    TO{{ str_pad($row->id, 5, '0', STR_PAD_LEFT) }}
                                @else
                                    {{ $row->source_label }}<small class="d-block text-muted">{{ $row->type }}</small>
                                @endif
                            </td>
                            <td class="muted">{{ $row->channel_label }}</td>
                            <td>{{ $row->payment_method ? \App\Services\TransactionReport::methodLabel(\App\Services\TransactionReport::normaliseMethod($row->payment_method) === 'Other' ? $row->payment_method : \App\Services\TransactionReport::normaliseMethod($row->payment_method)) : '—' }}</td>
                            <td class="num" data-order="{{ $row->amount }}"><strong>{{ $money($row->amount, 2) }}</strong></td>
                            <td><span class="dash-badge dash-badge--{{ $statusBadge($row->status) }}">{{ $statusLabel($row->status) }}</span></td>
                            @if($isTickets)<td class="muted">{{ $row->operator_name ?? '—' }}</td>@endif
                        </tr>
                        @empty
                        <tr><td colspan="{{ $isTickets ? 8 : 7 }}" class="dash-empty">Nothing matches these dates and filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>
        @if($listCount >= 1000)
            <p class="dash-card__hint">Showing the newest 1,000. The Excel export has every record.</p>
        @endif
    </div>
</div>

<script type="application/json" id="tx-data">{!! json_encode([
    'trend' => $trend,
    'channels' => collect($charts['by_channel'])->map(fn ($c) => ['label' => $c['label'], 'total' => round($c['total'], 2)])->values(),
    'currency' => ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : (($temple['currency'] ?? '') . ' '),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('page-js')
<script src="{{ asset('vendor/chartjs/chart.min.js') }}"></script>
<script src="{{ asset('js/admin-charts.js') }}?v={{ @filemtime(public_path('js/admin-charts.js')) }}"></script>
<script>
(function () {
    const data = JSON.parse(document.getElementById('tx-data').textContent);
    AdminCharts.trend('chTrend', data.trend, data.currency);
    AdminCharts.donut('chChannels', data.channels, data.currency);

    // Views switch in place; the URL follows so a refresh or a shared link opens the same view.
    document.querySelectorAll('.adm-tabs [data-tab]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            const tab = link.dataset.tab;
            document.querySelectorAll('.adm-tabs [data-tab]').forEach(l => { l.classList.toggle('is-active', l === link); l.setAttribute('aria-selected', l === link ? 'true' : 'false'); });
            document.querySelectorAll('.adm-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === tab));
            document.querySelectorAll('[data-fy-form] input[name="tab"]').forEach(i => i.value = tab);
            history.replaceState(null, '', link.href);
            if (window.jQuery && $.fn.dataTable) $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        });
    });

    // Filters apply as soon as one changes — no Apply button to find. A month and a date
    // range are the same filter, so choosing one clears the other.
    document.querySelectorAll('form[data-autosubmit] select').forEach(s => s.addEventListener('change', () => {
        if (s.matches('[data-month]')) s.form.querySelectorAll('[data-date]').forEach(i => i.value = '');
        s.form.submit();
    }));
    document.querySelectorAll('form[data-autosubmit] [data-date]').forEach(i => i.addEventListener('change', () => {
        const month = i.form.querySelector('[data-month]');
        if (month) month.value = '';
        const [a, b] = i.form.querySelectorAll('[data-date]');
        if (a.value && b.value) i.form.submit();
    }));
})();
$(function () {
    if ($('#ledgerTable tbody tr td').length > 1) {
        $('#ledgerTable').DataTable({ order: [], language: { searchPlaceholder: 'Search name, event, amount…' } });
    }
});
</script>
@endsection
