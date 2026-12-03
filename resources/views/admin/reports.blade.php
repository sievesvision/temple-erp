@extends('admin.layouts.app')

{{-- Reports — the one place to produce a report. Tabs are views of this page:
       Transactions    money received per day / week / month for a type and period,
                       with Excel / PDF (same figures as Transactions › Overview)
       Events · Pooja bookings · Inventory · Staff & payroll
     A tab only appears when its module holds data, so nothing empty is on show.
     Data: SalaryController::reports(). --}}

@section('title', 'Reports')

@php
    $money = fn ($v, $dp = 2) => \App\Services\AdminDashboard::money((float) $v, $dp);
    $n = fn ($v) => number_format((float) $v);
    $grainNames = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];
    $periodUnit = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'][$txGrain];
    $periodQ = ['fy' => $txFy];
    $typeLabel = $txType === '' ? 'Everything'
        : (\App\Services\TransactionReport::TYPES[$txType] ?? optional($txEvents->firstWhere('event_id', (int) $txType))->event_name ?? 'Event');
    $exportQ = array_filter(['date_from' => $txFrom, 'date_to' => $txTo, 'grain' => $txGrain, 'event_id' => $txType ?: null]);

    $tabs = ['transactions' => ['bi-receipt', 'Transactions', true]];
    $tabs['events'] = ['bi-stars', 'Events', $recentEventsList->isNotEmpty()];
    $tabs['bookings'] = ['bi-calendar-check', 'Pooja bookings', $poojaCompletionSummary->isNotEmpty() || $bookingsEarnings->isNotEmpty()];
    $tabs['inventory'] = ['bi-box-seam', 'Inventory', collect($inventoryLowStockList)->isNotEmpty() || collect($inventoryTransactionsList)->isNotEmpty()];
    $tabs['staff'] = ['bi-person-lines-fill', 'Staff & payroll', $priestAttendance->isNotEmpty() || $staffAttendance->isNotEmpty() || $salaryPayoutsSummary->isNotEmpty() || $priestWalletTx->isNotEmpty() || $staffWalletTx->isNotEmpty()];
    $tabs = array_filter($tabs, fn ($t) => $t[2]);
    $tab = array_key_exists($tab, $tabs) ? $tab : 'transactions';
    $statusBadge = fn ($s) => match (strtolower((string) $s)) { 'completed' => 'green', 'ongoing' => 'blue', 'cancelled' => 'red', default => 'slate' };
@endphp

@section('appbar-tools')
    @include('admin.partials.fy-picker', ['fy' => $txFy, 'action' => route('admin.reports.index'), 'keep' => array_filter(['tab' => $tab, 'type' => $txType, 'grain' => $txGrain])])
@endsection

@section('content')
<div class="dash">
    <nav class="adm-tabs" role="tablist" aria-label="Reports">
        @foreach($tabs as $key => [$icon, $label])
            <a href="{{ route('admin.reports.index', array_merge($periodQ, ['tab' => $key])) }}" data-tab="{{ $key }}" role="tab" class="{{ $tab === $key ? 'is-active' : '' }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"><i class="bi {{ $icon }}"></i>{{ $label }}</a>
        @endforeach
    </nav>

    {{-- ═════════════ Transactions report ═════════════ --}}
    <div class="adm-pane {{ $tab === 'transactions' ? 'is-active' : '' }}" data-pane="transactions">
        <form class="adm-toolbar" method="get" action="{{ route('admin.reports.index') }}" data-autosubmit>
            @foreach($periodQ as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <input type="hidden" name="tab" value="transactions">
            <label class="adm-filter {{ $txType !== '' ? 'is-set' : '' }}"><span>Type</span>
                <select name="type" aria-label="Type">
                    <option value="">Everything</option>
                    <option value="donations" @selected($txType === 'donations')>All donations</option>
                    @foreach(\App\Services\TransactionReport::TYPES as $k => $v)
                        <option value="{{ $k }}" @selected($txType === $k)>{{ $v }}</option>
                    @endforeach
                    @if($txEvents->isNotEmpty())
                    <optgroup label="One event">
                        @foreach($txEvents as $e)
                            <option value="{{ $e->event_id }}" @selected($txType === (string) $e->event_id)>{{ $e->event_name }}</option>
                        @endforeach
                    </optgroup>
                    @endif
                </select>
            </label>
            <nav class="dash-seg" aria-label="Group by">
                @foreach($grainNames as $key => $label)
                    <a href="{{ route('admin.reports.index', array_filter(array_merge($periodQ, ['tab' => 'transactions', 'type' => $txType, 'grain' => $key]))) }}" class="{{ $txGrain === $key ? 'is-active' : '' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <span class="adm-toolbar__spacer"></span>
            <a href="{{ route('admin.transactions.export.excel', $exportQ) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
            <a href="{{ route('admin.transactions.export.pdf', $exportQ) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
        </form>

        <section class="dash-grid">
            @foreach($txByType as $i => $t)
            <a class="dash-kpi" href="{{ route('admin.reports.index', array_filter(array_merge($periodQ, ['tab' => 'transactions', 'type' => $t['key'], 'grain' => $txGrain]))) }}">
                <span class="dash-kpi__icon tone-{{ ['blue', 'green', 'violet'][$i] ?? 'slate' }}"><i class="bi {{ ['events' => 'bi-stars', 'general' => 'bi-bank', 'tickets' => 'bi-ticket-perforated'][$t['key']] }}"></i></span>
                <span class="dash-kpi__label">{{ $t['label'] }}</span>
                <span class="dash-kpi__value">{{ $money($t['total'], 0) }}</span>
                <span class="dash-kpi__sub">Received in this year</span>
            </a>
            @endforeach
            <div class="dash-kpi">
                <span class="dash-kpi__icon tone-slate"><i class="bi bi-hourglass-split"></i></span>
                <span class="dash-kpi__label">Still owed</span>
                <span class="dash-kpi__value">{{ $money($txReport['totals']['owed'], 0) }}</span>
                <span class="dash-kpi__sub">On {{ strtolower($typeLabel) }} made in this year</span>
            </div>
        </section>

        <article class="dash-card" id="periodReport">
            <header class="dash-card__head">
                <h2><i class="bi bi-table"></i> {{ $grainNames[$txGrain] }} report · {{ $typeLabel }}</h2>
                <span class="dash-card__hint">@if($txFrom){{ \App\Services\FinancialYear::label($txFy) }} · {{ \Carbon\Carbon::parse($txFrom)->format('j M Y') }} – {{ \Carbon\Carbon::parse($txTo)->format('j M Y') }}@else All years @endif</span>
            </header>
            @if(count($txReport['rows']))
            <div class="dash-table-wrap">
                <table class="dash-table" id="periodTable">
                    <thead>
                        <tr>
                            <th>{{ $periodUnit }}</th>
                            <th class="num">Payments</th>
                            <th class="num">Received</th>
                            @foreach($txReport['columns'] as $m)
                                <th class="num">{{ \App\Services\TransactionReport::methodLabel($m) }}</th>
                            @endforeach
                            <th class="num">Still owed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($txReport['rows'] as $b)
                        <tr>
                            <td><a href="{{ route('admin.transactions.index', array_filter(['fy' => \App\Services\FinancialYear::of($b['from']), 'from' => $b['from'], 'to' => $b['to'], 'tab' => 'list', 'type' => in_array($txType, ['donations'], true) ? null : ($txType ?: null)])) }}" title="See these transactions">{{ $b['label'] }}</a></td>
                            <td class="num">{{ $n($b['count']) }}</td>
                            <td class="num"><strong>{{ $money($b['received']) }}</strong></td>
                            @foreach($txReport['columns'] as $m)
                                <td class="num {{ ($b['methods'][$m] ?? 0) > 0 ? '' : 'muted' }}">{{ ($b['methods'][$m] ?? 0) > 0 ? $money($b['methods'][$m]) : '—' }}</td>
                            @endforeach
                            <td class="num {{ $b['owed'] > 0 ? '' : 'muted' }}">{{ $b['owed'] > 0 ? $money($b['owed']) : '—' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total</td>
                            <td class="num">{{ $n($txReport['totals']['count']) }}</td>
                            <td class="num">{{ $money($txReport['totals']['received']) }}</td>
                            @foreach($txReport['columns'] as $m)
                                <td class="num">{{ $money($txReport['totals']['methods'][$m]) }}</td>
                            @endforeach
                            <td class="num">{{ $money($txReport['totals']['owed']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @else
                <p class="dash-empty"><i class="bi bi-inbox"></i> Nothing received or owed for {{ strtolower($typeLabel) }} in this year.</p>
            @endif
        </article>
    </div>

    {{-- ═════════════ Events ═════════════ --}}
    @isset($tabs['events'])
    <div class="adm-pane {{ $tab === 'events' ? 'is-active' : '' }}" data-pane="events">
        <section class="dash-grid">
            <article class="dash-card">
                <header class="dash-card__head"><h2><i class="bi bi-pie-chart"></i> Events by status</h2></header>
                <ul class="dash-legend">
                    @foreach($eventsCountSummary as $sum)
                    <li><span class="dash-badge dash-badge--{{ $statusBadge($sum->status) }}">{{ $sum->status }}</span><span class="dash-legend__name"></span><span class="dash-legend__val">{{ $n($sum->count) }}</span></li>
                    @endforeach
                </ul>
            </article>
            <article class="dash-card dash-card--flush dash-span-3">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-calendar-event"></i> Latest 20 events</h2><a class="dash-card__link" href="{{ route('admin.events.index') }}">All events <i class="bi bi-arrow-right"></i></a></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Event</th><th>Date</th><th>Location</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($recentEventsList as $e)
                            <tr>
                                <td><strong>{{ $e->event_name }}</strong></td>
                                <td class="text-nowrap">{{ $e->event_date ? date('j M Y', strtotime($e->event_date)) : '—' }}@if($e->start_time)<small class="d-block text-muted">{{ date('g:i a', strtotime($e->start_time)) }}@if($e->end_time) – {{ date('g:i a', strtotime($e->end_time)) }}@endif</small>@endif</td>
                                <td class="muted">{{ $e->location ?: '—' }}</td>
                                <td><span class="dash-badge dash-badge--{{ $statusBadge($e->status) }}">{{ $e->status }}</span></td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </article>
        </section>
    </div>
    @endisset

    {{-- ═════════════ Pooja bookings ═════════════ --}}
    @isset($tabs['bookings'])
    <div class="adm-pane {{ $tab === 'bookings' ? 'is-active' : '' }}" data-pane="bookings">
        <section class="dash-grid">
            <article class="dash-card dash-card--flush dash-span-2">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-check2-all"></i> Completed poojas</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Pooja</th><th class="num">Completed</th><th class="num">Value</th></tr></thead>
                        <tbody>
                            @forelse($poojaCompletionSummary as $p)
                            <tr><td><strong>{{ $p->pooja_name }}</strong></td><td class="num">{{ $n($p->completed_count) }}</td><td class="num">{{ $money($p->total_amount) }}</td></tr>
                            @empty
                            <tr><td colspan="3" class="dash-empty">No completed poojas yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
            <article class="dash-card dash-card--flush dash-span-2">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-calendar3"></i> Paid bookings per month</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Month</th><th class="num">Received</th></tr></thead>
                        <tbody>
                            @forelse($bookingsEarnings as $b)
                            <tr><td>{{ date('F Y', strtotime($b->month . '-01')) }}</td><td class="num"><strong>{{ $money($b->total_earnings) }}</strong></td></tr>
                            @empty
                            <tr><td colspan="2" class="dash-empty">No paid bookings yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
        </section>
    </div>
    @endisset

    {{-- ═════════════ Inventory ═════════════ --}}
    @isset($tabs['inventory'])
    <div class="adm-pane {{ $tab === 'inventory' ? 'is-active' : '' }}" data-pane="inventory">
        <section class="dash-grid">
            <article class="dash-card dash-card--flush dash-span-2">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-exclamation-triangle"></i> Low stock</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Item</th><th class="num">In hand</th><th class="num">Minimum</th></tr></thead>
                        <tbody>
                            @forelse($inventoryLowStockList as $i)
                            <tr><td><strong>{{ $i->item_name }}</strong></td><td class="num text-danger fw-bold">{{ number_format($i->quantity, 2) }} {{ $i->unit }}</td><td class="num muted">{{ number_format($i->minimum_threshold, 2) }} {{ $i->unit }}</td></tr>
                            @empty
                            <tr><td colspan="3" class="dash-empty"><i class="bi bi-check-circle"></i> Every item is above its minimum.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
            <article class="dash-card dash-card--flush dash-span-2">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-arrow-left-right"></i> Latest 30 stock movements</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>When</th><th>Item</th><th>Movement</th><th class="num">Qty</th><th>Note</th></tr></thead>
                        <tbody>
                            @forelse($inventoryTransactionsList as $tx)
                            <tr>
                                <td class="text-nowrap">{{ date('j M, g:i a', strtotime($tx->created_at)) }}</td>
                                <td><strong>{{ $tx->item_name }}</strong></td>
                                <td><span class="dash-badge dash-badge--{{ $tx->transaction_type === 'Restock' ? 'green' : ($tx->transaction_type === 'Consume' ? 'red' : 'slate') }}">{{ $tx->transaction_type }}</span></td>
                                <td class="num">{{ $tx->transaction_type === 'Restock' ? '+' : '−' }}{{ number_format($tx->quantity, 2) }}</td>
                                <td class="muted">{{ $tx->remarks }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="dash-empty">No stock movements yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
        </section>
    </div>
    @endisset

    {{-- ═════════════ Staff & payroll ═════════════ --}}
    @isset($tabs['staff'])
    <div class="adm-pane {{ $tab === 'staff' ? 'is-active' : '' }}" data-pane="staff">
        <section class="dash-grid">
            @foreach(['Priest attendance (30 days)' => $priestAttendance, 'Staff attendance (30 days)' => $staffAttendance] as $title => $list)
            <article class="dash-card dash-card--flush dash-span-2">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-person-check"></i> {{ $title }}</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Date</th><th class="num">Present</th><th class="num">Hours</th></tr></thead>
                        <tbody>
                            @forelse($list as $att)
                            <tr><td>{{ date('j M Y', strtotime($att->attendance_date)) }}</td><td class="num">{{ $n($att->present_count) }}</td><td class="num">{{ number_format($att->total_hours, 1) }}</td></tr>
                            @empty
                            <tr><td colspan="3" class="dash-empty">No attendance recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
            @endforeach
            <article class="dash-card dash-card--flush dash-span-4">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-cash-stack"></i> Salaries paid per month</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Month</th><th class="num">Base salary</th><th class="num">Wallet</th><th class="num">Total paid</th></tr></thead>
                        <tbody>
                            @forelse($salaryPayoutsSummary as $s)
                            <tr><td>{{ date('F Y', strtotime($s->salary_month . '-01')) }}</td><td class="num">{{ $money($s->total_base) }}</td><td class="num">{{ $s->total_wallet >= 0 ? '+' : '' }}{{ $money($s->total_wallet) }}</td><td class="num"><strong>{{ $money($s->total_paid) }}</strong></td></tr>
                            @empty
                            <tr><td colspan="4" class="dash-empty">No salaries paid yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
            @foreach(['Priest wallets (30 days)' => $priestWalletTx, 'Staff wallets (30 days)' => $staffWalletTx] as $title => $list)
            <article class="dash-card dash-card--flush dash-span-2">
                <header class="dash-card__head px-3 pt-3"><h2><i class="bi bi-wallet2"></i> {{ $title }}</h2></header>
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead><tr><th>Date</th><th class="num">Credits</th><th class="num">Debits</th></tr></thead>
                        <tbody>
                            @forelse($list as $tx)
                            <tr><td>{{ date('j M Y', strtotime($tx->date)) }}</td><td class="num">+{{ $money($tx->credits) }}</td><td class="num">−{{ $money($tx->debits) }}</td></tr>
                            @empty
                            <tr><td colspan="3" class="dash-empty">No wallet activity.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
            @endforeach
        </section>
    </div>
    @endisset
</div>
@endsection

@section('page-js')
<script>
(function () {
    document.querySelectorAll('.adm-tabs [data-tab]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            const tab = link.dataset.tab;
            document.querySelectorAll('.adm-tabs [data-tab]').forEach(l => { l.classList.toggle('is-active', l === link); l.setAttribute('aria-selected', l === link ? 'true' : 'false'); });
            document.querySelectorAll('.adm-pane').forEach(p => p.classList.toggle('is-active', p.dataset.pane === tab));
            document.querySelectorAll('[data-fy-form] input[name="tab"]').forEach(i => i.value = tab);
            history.replaceState(null, '', link.href);
        });
    });
    document.querySelectorAll('form[data-autosubmit] select').forEach(s => s.addEventListener('change', () => s.form.submit()));
})();
</script>
@endsection
