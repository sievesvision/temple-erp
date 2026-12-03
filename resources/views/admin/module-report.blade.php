@extends('admin.layouts.app')

{{-- One operational report, shown on its own module (Events, Pooja bookings, Inventory,
     Salaries) — the money reports live in Finance › Reports.
     Data: App\Http\Controllers\ModuleReportController. --}}

@section('title', $title)

@php
    $money = fn ($v, $dp = 2) => \App\Services\AdminDashboard::money((float) $v, $dp);
    $n = fn ($v) => number_format((float) $v);
    $statusBadge = fn ($s) => match (strtolower((string) $s)) { 'completed' => 'green', 'ongoing' => 'blue', 'cancelled' => 'red', default => 'slate' };
@endphp

@section('appbar-tools')
    <a href="{{ $back }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ $backLabel }}</a>
    <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
@endsection

@section('content')
<div class="dash">
@if($module === 'events')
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
@endif
@if($module === 'bookings')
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
@endif
@if($module === 'inventory')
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
@endif
@if($module === 'staff')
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
@endif
</div>
@endsection
