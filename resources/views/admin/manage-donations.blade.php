@extends('admin.layouts.app')

@section('title', 'Manage Donations')

@section('page-css')
<style>
    .page-header {
        background: white;
        border-radius: 12px;
        padding: 24px 32px;
        margin-bottom: 24px;
        border: 1px solid rgba(37, 99, 235, 0.06);
        box-shadow: 0 8px 24px rgba(0,0,0,0.02);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }
    .page-header h1 {
        font-weight: 700;
        font-size: 1.8rem;
        color: #0f172a;
        margin: 0;
    }
    .page-header h1 i {
        color: #2563eb;
        margin-right: 12px;
    }
    .page-header .subtitle {
        color: #475569;
        font-size: 0.95rem;
        margin-top: 4px;
    }
    .btn-add {
        background: linear-gradient(135deg, #2563eb, #3b82f6);
        color: white;
        border: none;
        padding: 12px 24px;
        border-radius: 8px;
        font-weight: 600;
        transition: all 0.3s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        text-decoration: none;
    }
    .btn-add:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(37, 99, 235, 0.3);
        color: white;
    }
    .stat-card {
        background: white;
        border-radius: 12px;
        padding: 22px 24px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.02);
        border: 1px solid rgba(37, 99, 235, 0.06);
        transition: transform 0.15s, box-shadow 0.2s;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 16px 32px rgba(37, 99, 235, 0.08);
    }
    .stat-card .stat-label {
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        color: #475569;
        font-weight: 600;
    }
    .stat-card .stat-number {
        font-size: 2.2rem;
        font-weight: 700;
        color: #0f172a;
        letter-spacing: -0.5px;
        margin: 4px 0 0 0;
    }
    .stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        color: white;
    }
    .stat-icon.gold {
        background: #2563eb;
    }
    .stat-icon.blue {
        background: #2a6fdb;
    }
    .stat-icon.green {
        background: #1f9d6a;
    }
    .stat-icon.purple {
        background: #8b5cf6;
    }
    .table-card {
        background: white;
        border-radius: 12px;
        border: 1px solid rgba(37, 99, 235, 0.06);
        box-shadow: 0 8px 24px rgba(0,0,0,0.02);
        overflow: hidden;
        margin-bottom: 24px;
    }
    .table-card .card-header {
        background: transparent;
        border-bottom: 1px solid #e2e8f0;
        padding: 18px 24px;
        font-weight: 600;
        font-size: 1.05rem;
        color: #0f172a;
    }
    .table-card .table thead th {
        font-weight: 600;
        color: #334155;
        border-bottom: 2px solid #e2e8f0;
        padding: 14px 16px;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        background: #f8fafc;
    }
    .table-card .table tbody td {
        padding: 14px 16px;
        border-bottom: 1px solid #eff6ff;
        color: #0f172a;
        font-weight: 500;
        vertical-align: middle;
    }
    .table-card .table tbody tr:hover {
        background: #f8fafc;
    }
    .nav-tabs .nav-link {
        border-radius: 12px 12px 0 0;
        color: #475569;
        font-weight: 500;
        border: none;
        padding: 12px 20px;
    }
    .nav-tabs .nav-link.active {
        color: #2563eb;
        border-bottom: 3px solid #2563eb;
        font-weight: 600;
        background: transparent;
    }
    .btn-action-edit, .btn-action-delete, .btn-action-resend, .btn-action-approve, .btn-action-checkstatus {
        border: none;
        padding: 6px 12px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.72rem;
        transition: 0.2s;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        white-space: nowrap;
    }
    .btn-action-edit {
        background: rgba(37, 99, 235, 0.1);
        color: #2563eb;
    }
    .btn-action-edit:hover {
        background: #2563eb;
        color: white;
    }
    .btn-action-delete {
        background: rgba(220, 53, 69, 0.1);
        color: #dc3545;
    }
    .btn-action-delete:hover {
        background: #dc3545;
        color: white;
    }
    .btn-action-resend {
        background: rgba(42, 111, 219, 0.1);
        color: #2a6fdb;
    }
    .btn-action-resend:hover {
        background: #2a6fdb;
        color: white;
    }
    .btn-action-approve {
        background: rgba(31, 157, 106, 0.1);
        color: #1f9d6a;
    }
    .btn-action-approve:hover {
        background: #1f9d6a;
        color: white;
    }
    .btn-action-approve-prominent {
        border: none;
        background: #1f9d6a;
        color: white;
        padding: 8px 16px;
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.78rem;
        transition: 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
        box-shadow: 0 2px 8px rgba(31, 157, 106, 0.25);
    }
    .btn-action-approve-prominent:hover {
        background: #178a5c;
        color: white;
    }
    .btn-action-checkstatus {
        background: rgba(139, 92, 246, 0.1);
        color: #8b5cf6;
    }
    .btn-action-checkstatus:hover {
        background: #8b5cf6;
        color: white;
    }
    .quick-filter-btn {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-weight: 600;
        font-size: 0.8rem;
        padding: 8px 18px;
        border-radius: 8px;
        transition: 0.2s;
    }
    .quick-filter-btn:hover {
        background: #e2e8f0;
        color: #334155;
    }
    .quick-filter-btn.active {
        background: linear-gradient(135deg, #2563eb, #3b82f6);
        color: white;
        border-color: transparent;
    }
    .donation-tier-option {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 12px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        margin-bottom: 8px;
        cursor: pointer;
    }
    .donation-tier-option.selected {
        border-color: #2563eb;
        background: #eff6ff;
    }
    .option-chip {
        background: #eff6ff;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-size: 0.75rem;
        padding: 4px 12px;
        border-radius: 8px;
        cursor: pointer;
    }
    .option-chip:hover {
        background: #2563eb;
        color: white;
        border-color: transparent;
    }
</style>
@endsection

@section('appbar-tools')
    @include('admin.partials.fy-picker', ['fy' => $fy, 'action' => route('admin.donations.index')])
    <a href="{{ route('admin.donations.export', ['fy' => $fy]) }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export</a>
    @if($canAddDonation)
    <div class="dropdown">
        <button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-plus-lg me-1"></i>Record donation</button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#recordDevoteeDonationModal"><i class="bi bi-person-check me-2"></i>From a registered devotee</a></li>
            <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#recordGuestDonationModal"><i class="bi bi-person me-2"></i>From a guest / walk-in</a></li>
        </ul>
    </div>
    @endif
@endsection

@section('content')
<div class="dash">

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show border-0 rounded-4 shadow-sm mb-4 p-3" role="alert" style="background: #d1fae5; color: #065f46;">
        <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show border-0 rounded-4 shadow-sm mb-4 p-3" role="alert" style="background: #fee2e2; color: #991b1b;">
        <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger border-0 rounded-4 shadow-sm mb-4 p-3" style="background: #fee2e2; color: #991b1b;">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $dMoney = fn ($v) => \App\Services\AdminDashboard::money((float) $v, 0);
    $dMoney2 = fn ($v) => \App\Services\AdminDashboard::money((float) $v, 2);
    $yearName = $fy === 'all' ? 'All years' : \App\Services\FinancialYear::label($fy);
    $t = $totalFigures;
    $summaryRows = $eventSummary->concat($generalFigures->donation_count ? [$generalFigures] : []);
@endphp
<section class="dash-kpis" aria-label="Donation totals">
    <div class="dash-kpi">
        <span class="dash-kpi__icon tone-green"><i class="bi bi-cash-coin"></i></span>
        <span class="dash-kpi__label">Received · {{ $yearName }}</span>
        <span class="dash-kpi__value">{{ $dMoney($grandTotal) }}</span>
        <span class="dash-kpi__sub">{{ number_format($t->paid_count) }} donations @if($ehundiTotal > 0) · includes e-Hundi {{ $dMoney($ehundiTotal) }}@endif</span>
    </div>
    <div class="dash-kpi">
        <span class="dash-kpi__icon tone-violet"><i class="bi bi-journal-bookmark"></i></span>
        <span class="dash-kpi__label">Owed</span>
        <span class="dash-kpi__value {{ $t->owed_total > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $dMoney($t->owed_total) }}</span>
        <span class="dash-kpi__sub">{{ number_format($t->owed_count) }} pledges &amp; part-paid balances</span>
    </div>
    <a class="dash-kpi" href="#" data-quick="status" data-value="pending">
        <span class="dash-kpi__icon tone-amber"><i class="bi bi-patch-question"></i></span>
        <span class="dash-kpi__label">Pending</span>
        <span class="dash-kpi__value {{ $t->pending_total > 0 ? '' : 'dash-kpi__value--empty' }}">{{ $dMoney($t->pending_total) }}</span>
        <span class="dash-kpi__sub">{{ number_format($t->pending_count) }} bank / cash donations awaiting approval</span>
    </a>
    <div class="dash-kpi">
        <span class="dash-kpi__icon tone-blue"><i class="bi bi-stars"></i></span>
        <span class="dash-kpi__label">Events with donations</span>
        <span class="dash-kpi__value">{{ number_format($eventSummary->count()) }}</span>
        <span class="dash-kpi__sub">{{ number_format($t->donation_count) }} donation records</span>
    </div>
</section>

{{-- The year at a glance: each event, other (general) donations, and the total. --}}
<article class="dash-card dash-card--flush" id="yearSummary">
    <header class="dash-card__head px-3 pt-3">
        <h2><i class="bi bi-table"></i> {{ $yearName }} by event</h2>
        <span class="dash-card__hint">Click an event to see its donations</span>
    </header>
    <div class="dash-table-wrap">
        <table class="dash-table">
            <thead>
                <tr>
                    <th></th>
                    <th class="num">Donations</th>
                    <th class="num">Received</th>
                    <th class="num">Owed</th>
                    <th class="num">Pending</th>
                </tr>
            </thead>
            <tbody>
                @forelse($summaryRows as $r)
                <tr>
                    <td>
                        @if($r->event_id)
                            <a href="#events" data-open-event="{{ $r->event_id }}">{{ $r->event_name }}</a>
                        @else
                            <a href="#general" data-open-view="general">{{ $r->event_name }}</a>
                        @endif
                    </td>
                    <td class="num">{{ number_format($r->donation_count) }}</td>
                    <td class="num"><strong>{{ $dMoney2($r->paid_total) }}</strong></td>
                    <td class="num {{ $r->owed_total > 0 ? '' : 'muted' }}">{{ $r->owed_total > 0 ? $dMoney2($r->owed_total) : '—' }}</td>
                    <td class="num {{ $r->pending_total > 0 ? '' : 'muted' }}">{{ $r->pending_total > 0 ? $dMoney2($r->pending_total) : '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="dash-empty"><i class="bi bi-inbox"></i> No donations in {{ $yearName }}.</td></tr>
                @endforelse
                @if($ehundiTotal > 0)
                <tr>
                    <td><a href="#ehundi" data-open-view="ehundi">e-Hundi</a></td>
                    <td class="num">{{ number_format($ehundiDonations->count()) }}</td>
                    <td class="num"><strong>{{ $dMoney2($ehundiTotal) }}</strong></td>
                    <td class="num muted">—</td>
                    <td class="num muted">—</td>
                </tr>
                @endif
            </tbody>
            @if($summaryRows->isNotEmpty())
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num">{{ number_format($t->donation_count + ($ehundiTotal > 0 ? $ehundiDonations->count() : 0)) }}</td>
                    <td class="num">{{ $dMoney2($grandTotal) }}</td>
                    <td class="num">{{ $dMoney2($t->owed_total) }}</td>
                    <td class="num">{{ $dMoney2($t->pending_total) }}</td>
                </tr>
            </tfoot>
            @endif
        </table>
    </div>
</article>

@php $generalCount = $allDonations->whereNull('event_id')->count(); @endphp
<nav class="adm-tabs" role="tablist" aria-label="Donation views" id="donationViews">
    <button type="button" class="is-active" data-view="all" data-pane="all-donations-pane"><i class="bi bi-wallet2"></i>All donations <span class="adm-tabs__count">{{ number_format($allDonations->count()) }}</span></button>
    <button type="button" data-view="events" data-pane="event-summary-pane"><i class="bi bi-stars"></i>Event donations <span class="adm-tabs__count">{{ number_format($allDonations->count() - $generalCount) }}</span></button>
    <button type="button" data-view="general" data-pane="all-donations-pane"><i class="bi bi-bank"></i>General donations <span class="adm-tabs__count">{{ number_format($generalCount) }}</span></button>
    @if($ehundiDonations->isNotEmpty())
    <button type="button" data-view="ehundi" data-pane="ehundi-pane"><i class="bi bi-coin"></i>e-Hundi <span class="adm-tabs__count">{{ number_format($ehundiDonations->count()) }}</span></button>
    @endif
</nav>

<div id="donationTabsContent">
        <!-- All Donations Pane -->
        <div class="adm-pane is-active" id="all-donations-pane" role="tabpanel">
            <div class="adm-toolbar" id="donationFilters">
                <label class="adm-filter"><span>Donor</span>
                    <select data-filter="type" aria-label="Donor type">
                        <option value="">Everyone</option>
                        <option value="devotee">Registered devotees</option>
                        <option value="guest">Guests / walk-ins</option>
                    </select>
                </label>
                <label class="adm-filter" data-hide-in="general"><span>Event</span>
                    <select data-filter="event" aria-label="Event">
                        <option value="">Any event or none</option>
                        @foreach($eventSummary as $ev)
                            <option value="{{ $ev->event_id }}">{{ $ev->event_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="adm-filter"><span>Status</span>
                    <select data-filter="status" aria-label="Status">
                        <option value="">Any</option>
                        <option value="pending">Awaiting approval</option>
                        <option value="paid">Paid</option>
                        <option value="pledge">Pledge</option>
                        <option value="partially paid">Part paid</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="stripe-issues">Online payment problems</option>
                    </select>
                </label>
                <label class="adm-filter"><span>Method</span>
                    <select data-filter="method" aria-label="Payment method">
                        <option value="">Any</option>
                        @foreach(\App\Services\PaymentMethods::enabled() as $m)
                            <option value="{{ strtolower($m === 'Bank Transfer' ? 'bank' : $m) }}">{{ \App\Services\PaymentMethods::label($m) }}</option>
                        @endforeach
                    </select>
                </label>
                @if($fy !== 'all')
                <label class="adm-filter"><span>Month</span>
                    <select data-filter="month" aria-label="Month">
                        <option value="">Whole year</option>
                        @foreach(array_reverse(\App\Services\FinancialYear::months($fy), true) as $k => $v)
                            <option value="{{ $k }}">{{ $v }}</option>
                        @endforeach
                    </select>
                </label>
                @endif
                <label class="adm-filter" data-dates><span>Dates</span>
                    <input type="date" data-filter="from" aria-label="From date">
                    <span class="adm-filter__to">to</span>
                    <input type="date" data-filter="to" aria-label="To date">
                </label>
                <a href="#" class="adm-clear" data-clear-filters hidden><i class="bi bi-x-circle me-1"></i>Clear filters</a>
            </div>
            <div class="dash-card dash-card--flush"><div class="table-responsive">
                <table class="table align-middle" id="allDonationsTable">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Contact</th>
                            <th>Amount</th>
                            <th>Event / Purpose</th>
                            <th>Payment Method</th>
                            <th>Transaction ID</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($allDonations as $row)
                            @include('admin.partials.donation-row', ['row' => $row])
                        @empty
                        <tr>
                            <td colspan="11" class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                No donations found.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div></div>

            @if($canEditDonation)
            @foreach($devoteeDonations as $d)
            {{-- An EFT Terminal donation can't be edited (see donation-actions.blade.php's
                 own docblock), and neither can a completed (Paid) one of any method — no
                 point rendering a form the Actions button no longer even links to. --}}
            @continue($d->payment_method === 'EFT Terminal' || $d->payment_status === 'Paid')
            <div class="modal fade" id="editDevoteeDonationModal{{ $d->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg rounded-4">
                        <form action="{{ route('admin.donations.updateDevotee', $d->id) }}" method="POST">
                            @csrf
                            <div class="modal-header border-0 pb-0">
                                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Devotee Donation</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body py-3">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Devotee</label>
                                    <input type="text" class="form-control rounded-3" value="{{ $d->devotee_name }}" disabled>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Donation Amount ({{ $temple['currency'] }})</label>
                                    <input type="number" step="0.01" name="amount" class="form-control rounded-3" value="{{ $d->amount }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Event (Optional)</label>
                                    <select name="event_id" class="form-select rounded-3">
                                        <option value="">-- General Fund --</option>
                                        @foreach($events as $event)
                                            <option value="{{ $event->event_id }}" {{ $d->event_id == $event->event_id ? 'selected' : '' }}>{{ $event->event_name }} ({{ date('d M Y', strtotime($event->event_date)) }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Payment Mode</label>
                                        <select name="payment_mode" class="form-select rounded-3" required>
                                            @foreach(\App\Services\PaymentMethods::options($d->payment_method) as $mode)
                                                <option value="{{ $mode }}" {{ $d->payment_method === $mode ? 'selected' : '' }}>{{ $mode }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Payment Status</label>
                                        <select name="payment_status" class="form-select rounded-3" required>
                                            @foreach(['Paid', 'Pending', 'Cancelled', 'Failed'] as $status)
                                                <option value="{{ $status }}" {{ $d->payment_status === $status ? 'selected' : '' }}>{{ $status }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Transaction ID / Reference</label>
                                    <input type="text" name="transaction_id" class="form-control rounded-3" value="{{ $d->transaction_id }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Donation Date</label>
                                    <input type="date" name="donation_date" class="form-control rounded-3" value="{{ $d->donation_date }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Donation Option / Purpose</label>
                                    <input type="text" name="purpose" class="form-control rounded-3" value="{{ $d->purpose }}" placeholder="e.g. Sponsorship for a Conch">
                                    @if($d->event_id && isset($eventOptionsByEventId[$d->event_id]) && count($eventOptionsByEventId[$d->event_id]))
                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        @foreach($eventOptionsByEventId[$d->event_id] as $opt)
                                        <span class="option-chip" onclick="appendOptionChip(this, 'input[name=purpose]')">{{ $opt->label }}</span>
                                        @endforeach
                                    </div>
                                    @endif
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Remarks</label>
                                    <input type="text" name="remarks" class="form-control rounded-3" value="{{ $d->remarks }}">
                                </div>
                            </div>
                            <div class="modal-footer border-0 pt-0">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @endforeach
            @foreach($guestDonations as $g)
            {{-- Same guard as the devotee edit modals above — see that loop's own comment. --}}
            @continue($g->payment_method === 'EFT Terminal' || $g->payment_status === 'Paid')
            <div class="modal fade" id="editGuestDonationModal{{ $g->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg rounded-4">
                        <form action="{{ route('admin.donations.updateGuest', $g->id) }}" method="POST">
                            @csrf
                            <div class="modal-header border-0 pb-0">
                                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Guest Donation</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body py-3">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Donor Full Name</label>
                                    <input type="text" name="donor_name" class="form-control rounded-3" value="{{ $g->donor_name }}" required>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Email</label>
                                        <input type="email" name="email" class="form-control rounded-3" value="{{ $g->email }}">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Mobile</label>
                                        <input type="text" name="mobile" class="form-control rounded-3" value="{{ $g->mobile }}">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Donation Amount ({{ $temple['currency'] }})</label>
                                        <input type="number" step="0.01" name="amount" class="form-control rounded-3" value="{{ $g->amount }}" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Donation Date</label>
                                        <input type="date" name="donation_date" class="form-control rounded-3" value="{{ $g->donation_date }}" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Purpose</label>
                                    <input type="text" name="purpose" class="form-control rounded-3" value="{{ $g->purpose }}" required>
                                    @if($g->event_id && isset($eventOptionsByEventId[$g->event_id]) && count($eventOptionsByEventId[$g->event_id]))
                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        @foreach($eventOptionsByEventId[$g->event_id] as $opt)
                                        <span class="option-chip" onclick="appendOptionChip(this, 'input[name=purpose]')">{{ $opt->label }}</span>
                                        @endforeach
                                    </div>
                                    @endif
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Event (Optional)</label>
                                    <select name="event_id" class="form-select rounded-3">
                                        <option value="">-- General Fund --</option>
                                        @foreach($events as $event)
                                            <option value="{{ $event->event_id }}" {{ $g->event_id == $event->event_id ? 'selected' : '' }}>{{ $event->event_name }} ({{ date('d M Y', strtotime($event->event_date)) }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Purpose Details / Notes</label>
                                    <input type="text" name="purpose_details" class="form-control rounded-3" value="{{ $g->purpose_details }}">
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Payment Method</label>
                                        <select name="payment_method" class="form-select rounded-3" required>
                                            @foreach(\App\Services\PaymentMethods::guestOptions($g->payment_method) as $method)
                                                <option value="{{ $method }}" {{ $g->payment_method === $method ? 'selected' : '' }}>{{ $method }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Payment Status</label>
                                        <select name="payment_status" class="form-select rounded-3" required>
                                            @foreach(['Paid', 'Pending', 'Cancelled', 'Failed'] as $status)
                                                <option value="{{ $status }}" {{ $g->payment_status === $status ? 'selected' : '' }}>{{ $status }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Transaction ID / Reference</label>
                                    <input type="text" name="transaction_id" class="form-control rounded-3" value="{{ $g->transaction_id }}">
                                </div>
                            </div>
                            <div class="modal-footer border-0 pt-0">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @endforeach
            @endif
        </div>

        <!-- e-Hundi Offerings Pane -->
        <div class="adm-pane" id="ehundi-pane" role="tabpanel">
            <div class="dash-card dash-card--flush table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Offering ID</th>
                            <th>Donor Name</th>
                            <th>Contact Details</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date / Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($ehundiDonations as $eh)
                        <tr>
                            <td><strong>EH{{ str_pad($eh->id, 5, '0', STR_PAD_LEFT) }}</strong></td>
                            <td>
                                @if($eh->devotee_id)
                                    <span class="fw-semibold text-dark">{{ $eh->devotee_name }}</span>
                                    <span class="dash-badge dash-badge--blue ms-1">Devotee</span>
                                @else
                                    <span class="text-muted fst-italic">Anonymous Guest</span>
                                @endif
                            </td>
                            <td>
                                @if($eh->devotee_id)
                                    <div class="small text-dark">{{ $eh->mobile ?? 'N/A' }}</div>
                                    <div class="small text-muted">{{ $eh->email ?? 'N/A' }}</div>
                                @else
                                    <span class="text-muted">N/A</span>
                                @endif
                            </td>
                            <td><span class="fw-bold">{{ $temple['currency'] }} {{ number_format($eh->amount, 2) }}</span></td>
                            <td><span class="dash-badge dash-badge--green">{{ $eh->payment_status }}</span></td>
                            <td>{{ date('d M Y h:i A', strtotime($eh->created_at)) }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                No e-Hundi offerings recorded yet.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Event Donations Pane -->
        <div class="adm-pane" id="event-summary-pane" role="tabpanel">
            <div class="adm-toolbar">
                <nav class="adm-pills" id="eventPills" aria-label="Events">
                    <button type="button" class="is-active" data-event-pane="event-overview-pane" data-event-id="">All events <span>{{ $eventSummary->count() }}</span></button>
                    @foreach($eventSummary as $ev)
                    <button type="button" data-event-pane="event-detail-pane-{{ $ev->event_id }}" data-event-id="{{ $ev->event_id }}">{{ $ev->event_name }} <span>{{ $dMoney($ev->paid_total) }}</span></button>
                    @endforeach
                </nav>
                <span class="adm-toolbar__spacer"></span>
                <a href="{{ route('admin.donations.export', ['fy' => $fy]) }}" id="eventExportBtn" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1"></i>Export this view</a>
            </div>

            <!-- All events: one row per event, the same figures as the summary at the top -->
            <div class="event-content-pane dash-card dash-card--flush" id="event-overview-pane">
                <div class="dash-table-wrap">
                    <table class="dash-table">
                        <thead>
                            <tr><th>Event</th><th class="num">Donations</th><th class="num">Received</th><th class="num">Owed</th><th class="num">Pending</th></tr>
                        </thead>
                        <tbody>
                            @forelse($eventSummary as $ev)
                            <tr>
                                <td><a href="#events" data-open-event="{{ $ev->event_id }}">{{ $ev->event_name }}</a></td>
                                <td class="num">{{ number_format($ev->donation_count) }}</td>
                                <td class="num"><strong>{{ $dMoney2($ev->paid_total) }}</strong></td>
                                <td class="num {{ $ev->owed_total > 0 ? '' : 'muted' }}">{{ $ev->owed_total > 0 ? $dMoney2($ev->owed_total) : '—' }}</td>
                                <td class="num {{ $ev->pending_total > 0 ? '' : 'muted' }}">{{ $ev->pending_total > 0 ? $dMoney2($ev->pending_total) : '—' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="dash-empty"><i class="bi bi-inbox"></i> No event donations in {{ $yearName }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- One donation option per column, e.g. for Vinyagar Chathurthi: Sponsorship for
                 a Conch / Participation in Homam / Donations each get their own column, with
                 the amount that donor put toward that specific option. -->
            @foreach($eventSummary as $ev)
            @php $eventOptions = $eventOptionsByEventId[$ev->event_id] ?? collect(); @endphp
            <div class="event-content-pane" id="event-detail-pane-{{ $ev->event_id }}" style="display:none;">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                    <h5 class="fw-bold mb-0 text-dark">{{ $ev->event_name }}</h5>
                    @if($canAddDonation)
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="openDonationModalForEvent('devotee', {{ $ev->event_id }})">
                            <i class="bi bi-plus-lg me-1"></i>Devotee donation
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="openDonationModalForEvent('guest', {{ $ev->event_id }})">
                            <i class="bi bi-plus-lg me-1"></i>Guest donation
                        </button>
                    </div>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Contact</th>
                                @foreach($eventOptions as $opt)
                                    <th>{{ $opt->label }}</th>
                                @endforeach
                                <th>Other</th>
                                <th>Total Amount</th>
                                <th>Payment Method</th>
                                <th>Transaction ID</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($eventDonationRows[$ev->event_id] ?? [] as $row)
                            <tr>
                                <td>
                                    @if($row->donation_type === 'devotee')
                                        <span class="dash-badge dash-badge--blue">Devotee</span>
                                    @else
                                        <span class="dash-badge dash-badge--slate">Guest</span>
                                    @endif
                                </td>
                                <td><strong>{{ $row->display_id }}</strong></td>
                                <td><span class="fw-semibold text-dark">{{ $row->display_name }}</span></td>
                                <td>
                                    <div class="small text-dark">{{ $row->mobile ?? 'No mobile' }}</div>
                                    <div class="small text-muted">{{ $row->email ?? 'No email' }}</div>
                                </td>
                                @foreach($eventOptions as $opt)
                                <td>
                                    @if(($row->option_amounts[$opt->id] ?? 0) > 0)
                                        <span class="fw-semibold text-success">{{ $temple['currency'] }} {{ number_format($row->option_amounts[$opt->id], 2) }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                @endforeach
                                <td>
                                    @if($row->other_amount > 0)
                                        <span class="fw-semibold text-dark">{{ $temple['currency'] }} {{ number_format($row->other_amount, 2) }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td><span class="fw-bold">{{ $temple['currency'] }} {{ number_format($row->amount, 2) }}</span></td>
                                <td>{{ \App\Services\PaymentMethods::label($row->payment_method) }}</td>
                                <td><code class="small text-dark d-inline-block text-truncate" style="max-width: 110px;" title="{{ $row->transaction_id }}">{{ $row->transaction_id }}</code></td>
                                <td>{{ date('d M Y', strtotime($row->donation_date)) }}</td>
                                <td>
                                    @php
                                        $rowStatusColor = ['Paid' => 'green', 'Pending' => 'amber', 'Partially Paid' => 'amber', 'Pledge' => 'violet', 'Cancelled' => 'slate', 'Failed' => 'red'][$row->payment_status] ?? 'slate';
                                    @endphp
                                    <span class="dash-badge dash-badge--{{ $rowStatusColor }}">{{ $row->payment_status === 'Partially Paid' ? 'Part paid' : $row->payment_status }}</span>
                                </td>
                                <td class="text-end">
                                    @include('admin.partials.donation-actions', ['row' => $row])
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="{{ 8 + $eventOptions->count() }}" class="text-center text-muted py-4">No donations recorded for this event yet.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @endforeach
        </div>
</div>
</div>

<!-- RECORD DEVOTEE DONATION MODAL -->
<div class="modal fade" id="recordDevoteeDonationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form action="{{ route('admin.donations.storeDevotee') }}" method="POST">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-dark"><i class="bi bi-person-check text-primary me-2"></i>Log Devotee Donation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Select Devotee</label>
                        <select name="devotee_id" class="form-select rounded-3" required>
                            <option value="">-- Choose Devotee --</option>
                            @foreach($devotees as $devotee)
                                <option value="{{ $devotee->devotee_id }}">{{ $devotee->name }} ({{ $devotee->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Event (Optional)</label>
                        <select name="event_id" id="devotee_event_id" class="form-select rounded-3 donation-event-select" data-tiers-target="devoteeEventTiers" data-manual-target="devoteeManualAmount">
                            <option value="">-- General Fund --</option>
                            @foreach($events as $event)
                                <option value="{{ $event->event_id }}">{{ $event->event_name }} ({{ date('d M Y', strtotime($event->event_date)) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="devoteeEventTiers" style="display:none;"></div>
                    <div class="mb-3" id="devoteeManualAmount">
                        <label class="form-label fw-semibold">Donation Amount ({{ $temple['currency'] }})</label>
                        <input type="number" step="0.01" name="amount" id="devotee_amount_input" class="form-control rounded-3" placeholder="e.g. 1000.00" required>
                    </div>
                    <input type="hidden" name="purpose" id="devotee_purpose_hidden">
                    <input type="hidden" name="selections_json" id="devotee_selections_json">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Payment Mode</label>
                        <select name="payment_mode" class="form-select rounded-3" required>
                            @forelse($enabledPaymentMethods as $method)
                                <option value="{{ $method }}" {{ $loop->first ? 'selected' : '' }}>{{ $method }}</option>
                            @empty
                                <option value="Cash" selected>Cash</option>
                            @endforelse
                        </select>
                        @if(empty($enabledPaymentMethods))
                        <div class="form-text text-warning">No payment methods are enabled in System Settings &rsaquo; Donations &amp; Payments — falling back to Cash.</div>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Transaction ID / Reference (Optional)</label>
                        <input type="text" name="transaction_id" class="form-control rounded-3" placeholder="e.g. TXN98234832">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-12">
                            <label class="form-label fw-semibold">Donation Date</label>
                            <input type="date" name="donation_date" class="form-control rounded-3" value="{{ date('Y-m-d') }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Remarks</label>
                        <input type="text" name="remarks" class="form-control rounded-3" placeholder="e.g. Donation for temple expansion">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Record Donation</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- RECORD GUEST DONATION MODAL -->
<div class="modal fade" id="recordGuestDonationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form action="{{ route('admin.donations.storeGuest') }}" method="POST">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-dark"><i class="bi bi-person-heart text-primary me-2"></i>Log Guest / Walk-In Donation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Donor Full Name</label>
                        <input type="text" name="donor_name" class="form-control rounded-3" placeholder="e.g. Rajesh Kumar" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Email (Optional)</label>
                            <input type="email" name="email" class="form-control rounded-3" placeholder="e.g. rajesh@example.com">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Mobile (Optional)</label>
                            <input type="text" name="mobile" class="form-control rounded-3" placeholder="e.g. 9876543210">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Event (Optional)</label>
                        <select name="event_id" id="guest_event_id" class="form-select rounded-3">
                            <option value="">-- General Fund --</option>
                            @foreach($events as $event)
                                <option value="{{ $event->event_id }}">{{ $event->event_name }} ({{ date('d M Y', strtotime($event->event_date)) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="guestEventTiers" style="display:none;"></div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6" id="guestManualAmount">
                            <label class="form-label fw-semibold">Donation Amount ({{ $temple['currency'] }})</label>
                            <input type="number" step="0.01" name="amount" id="guest_amount_input" class="form-control rounded-3" placeholder="e.g. 500.00" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Donation Date</label>
                            <input type="date" name="donation_date" class="form-control rounded-3" value="{{ date('Y-m-d') }}" required>
                        </div>
                    </div>
                    <div class="mb-3" id="guest_purpose_wrap">
                        <label class="form-label fw-semibold">Purpose</label>
                        <select name="purpose" id="guest_purpose_select" class="form-select rounded-3" required>
                            <option value="General" selected>General Donation</option>
                            <option value="Temple Expansion">Temple Expansion</option>
                            <option value="Annadanam">Annadanam (Food Offering)</option>
                            <option value="Festival Pooja">Festival Pooja</option>
                        </select>
                    </div>
                    <input type="hidden" id="guest_purpose_tier_hidden" value="">
                    <input type="hidden" name="selections_json" id="guest_selections_json">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Purpose Details / Notes</label>
                        <input type="text" name="purpose_details" class="form-control rounded-3" placeholder="e.g. In memory of parents">
                    </div>
                    @php
                        // The guest form's single "Bank" value covers both Bank Transfer and
                        // Cheque, so it's offered if either is enabled in System Settings.
                        $guestPaymentOptions = [];
                        if (in_array('Cash', $enabledPaymentMethods)) { $guestPaymentOptions['Cash'] = 'Cash'; }
                        if (in_array('Bank Transfer', $enabledPaymentMethods) || in_array('Cheque', $enabledPaymentMethods)) {
                            $guestPaymentOptions['Bank'] = in_array('Cheque', $enabledPaymentMethods) && in_array('Bank Transfer', $enabledPaymentMethods) ? 'Bank Transfer / Cheque' : (in_array('Bank Transfer', $enabledPaymentMethods) ? 'Bank Transfer' : 'Cheque');
                        }
                    @endphp
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Payment Method</label>
                        <select name="payment_method" id="guest_payment_method" class="form-select rounded-3" required>
                            @forelse($guestPaymentOptions as $value => $label)
                                <option value="{{ $value }}" {{ $loop->first ? 'selected' : '' }}>{{ $label }}</option>
                            @empty
                                <option value="Cash" selected>Cash</option>
                            @endforelse
                        </select>
                        @if(empty($guestPaymentOptions))
                        <div class="form-text text-warning">No payment methods are enabled in System Settings &rsaquo; Donations &amp; Payments — falling back to Cash.</div>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Transaction ID / Reference (Optional)</label>
                        <input type="text" name="transaction_id" class="form-control rounded-3" placeholder="e.g. CASH-2026-0045">
                    </div>

                    <!-- Bank Details Sub-form (Shown only for Bank Payment Method) -->
                    <div id="bank_details_fields" class="p-3 bg-light rounded-3 mb-3" style="display:none;">
                        <h6 class="fw-bold mb-2 small text-dark"><i class="bi bi-bank me-1"></i>Bank Deposit Details</h6>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Bank Name</label>
                                <input type="text" name="bank_name" id="bank_name" class="form-control form-control-sm rounded-3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Account No</label>
                                <input type="text" name="bank_account_no" id="bank_account_no" class="form-control form-control-sm rounded-3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1">IFSC Code</label>
                                <input type="text" name="bank_ifsc" id="bank_ifsc" class="form-control form-control-sm rounded-3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Branch Name</label>
                                <input type="text" name="bank_branch" id="bank_branch" class="form-control form-control-sm rounded-3">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Record Donation</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('page-js')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const paymentSelect = document.getElementById('guest_payment_method');
        const bankFields = document.getElementById('bank_details_fields');

        // Bank/cheque details are optional — an admin may not have every field to hand
        // when recording a donation, so this only shows/hides the sub-form, never forces it.
        function toggleBankFields() {
            bankFields.style.display = (paymentSelect.value === 'Bank') ? 'block' : 'none';
        }

        paymentSelect.addEventListener('change', toggleBankFields);
        toggleBankFields(); // Initial check
    });
</script>
<script>
    $(function () {
        // One filter state for the donations table: the view tab (all / general) plus the
        // toolbar selects. Everything is already on the page, so filtering is instant.
        const state = { view: 'all', type: '', event: '', status: '', method: '', month: '', from: '', to: '' };

        $.fn.dataTable.ext.search.push(function (settings, searchData, index) {
            if (settings.nTable.id !== 'allDonationsTable') return true;
            const row = settings.aoData[index].nTr.dataset;
            const status = String(row.status || '');
            const method = String(row.method || '');
            if (state.view === 'general' && row.event) return false;
            if (state.type && row.type !== state.type) return false;
            if (state.event && String(row.event) !== state.event) return false;
            if (state.status === 'stripe-issues') {
                if (method !== 'stripe' || !['pending', 'cancelled', 'failed'].includes(status)) return false;
            } else if (state.status && status !== state.status) return false;
            if (state.method && method !== state.method) return false;
            if (state.month && String(row.date || '').slice(0, 7) !== state.month) return false;
            if (state.from && row.date < state.from) return false;
            if (state.to && row.date > state.to) return false;
            return true;
        });

        const donationsTable = $('#allDonationsTable').DataTable({
            pageLength: 25,
            order: [],
            language: { emptyTable: 'No donations found.', search: '', searchPlaceholder: 'Search name, email, mobile…' },
            columnDefs: [{ orderable: false, targets: -1 }]
        });

        const $filters = $('#donationFilters [data-filter]');
        const refresh = function () {
            $filters.each(function () { state[this.dataset.filter] = this.value; });
            $('#donationFilters .adm-filter').each(function () { $(this).toggleClass('is-set', $(this).find('[data-filter]').toArray().some(f => f.value)); });
            $('[data-clear-filters]').prop('hidden', !$filters.toArray().some(f => f.value));
            donationsTable.draw();
        };
        // A month and a date range are the same filter: choosing one clears the other.
        $filters.on('change', function () {
            if (this.dataset.filter === 'month') $('#donationFilters [data-filter="from"], #donationFilters [data-filter="to"]').val('');
            if (this.dataset.filter === 'from' || this.dataset.filter === 'to') $('#donationFilters [data-filter="month"]').val('');
            refresh();
        });
        $('[data-clear-filters]').on('click', function (e) { e.preventDefault(); $filters.val(''); refresh(); });

        // KPI shortcut: "Awaiting approval" filters the list.
        $('[data-quick]').on('click', function (e) {
            e.preventDefault();
            showView('all');
            $('#donationFilters [data-filter="' + this.dataset.quick + '"]').val(this.dataset.value);
            refresh();
        });

        // View tabs: All / Event donations / General / e-Hundi.
        function showView(view) {
            const btn = document.querySelector('#donationViews [data-view="' + view + '"]');
            if (!btn) return;
            document.querySelectorAll('#donationViews [data-view]').forEach(b => b.classList.toggle('is-active', b === btn));
            document.querySelectorAll('#donationTabsContent > .adm-pane').forEach(p => p.classList.toggle('is-active', p.id === btn.dataset.pane));
            state.view = view;
            $('[data-hide-in="general"]').prop('hidden', view === 'general');
            if (view === 'general') { $('#donationFilters [data-filter="event"]').val(''); }
            refresh();
            history.replaceState(null, '', '#' + view);
        }
        document.querySelectorAll('#donationViews [data-view]').forEach(b => b.addEventListener('click', () => showView(b.dataset.view)));
        const initial = (location.hash || '').replace('#', '');
        if (initial && initial !== 'all') showView(initial);
    });
</script>
<script>
    // Event-scoped donation options (tiers), keyed by event_id, for the Add Donation
    // modals — lets an admin pick from the same options a donor sees on the event's own
    // donation page instead of a generic Purpose dropdown.
    const EVENT_DONATION_OPTIONS = @json($eventDonationOptionsForJs);
    const DONATION_CURRENCY = @json($temple['currency']);

    function escapeHtmlText(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    // Appends an event option's label into a nearby free-text Purpose input — used by the
    // "quick option" chips on the Edit Donation modals (kept as free text there since the
    // stored value is a comma-joined string, not a fixed set of checkboxes).
    function appendOptionChip(chipEl, selector) {
        const scope = chipEl.closest('.modal-body') || document;
        const input = scope.querySelector(selector);
        if (!input) { return; }
        const label = chipEl.textContent.trim();
        const existing = input.value.split(',').map(s => s.trim()).filter(Boolean);
        if (!existing.includes(label)) {
            existing.push(label);
        }
        input.value = existing.join(', ');
    }

    // Wires an Add Donation modal's Event dropdown to render that event's configured
    // donation options as checkboxes (mirroring the public donate-form tiers UI) in place
    // of the manual Amount field whenever the selected event has any configured. Returns
    // an `apply()` function so external code can force a re-render after setting the
    // dropdown value programmatically (see openDonationModalForEvent below).
    function initEventTierPicker(config) {
        const eventSelect = document.getElementById(config.eventSelectId);
        const tiersContainer = document.getElementById(config.tiersContainerId);
        const manualWrap = document.getElementById(config.manualWrapId);
        const amountInput = document.getElementById(config.amountInputId);

        function setPurposeMode(useTiers) {
            if (config.purposeMode !== 'select') { return; }
            const selectEl = document.getElementById(config.purposeFieldId);
            const hiddenEl = document.getElementById(config.purposeHiddenId);
            const wrap = document.getElementById(config.purposeWrapId);
            if (useTiers) {
                selectEl.removeAttribute('name');
                if (wrap) { wrap.style.display = 'none'; }
                hiddenEl.name = 'purpose';
            } else {
                selectEl.setAttribute('name', 'purpose');
                if (wrap) { wrap.style.display = ''; }
                hiddenEl.removeAttribute('name');
                hiddenEl.value = '';
            }
        }

        function apply() {
            const eventId = eventSelect.value;
            const options = EVENT_DONATION_OPTIONS[eventId] || [];

            if (!options.length) {
                tiersContainer.style.display = 'none';
                tiersContainer.innerHTML = '';
                manualWrap.style.display = '';
                amountInput.required = true;
                setPurposeMode(false);
                if (config.purposeMode === 'hidden') {
                    document.getElementById(config.purposeHiddenId).value = '';
                }
                const clearedSelectionsHidden = document.getElementById(config.selectionsHiddenId);
                if (clearedSelectionsHidden) { clearedSelectionsHidden.value = ''; }
                return;
            }

            manualWrap.style.display = 'none';
            amountInput.required = false;
            setPurposeMode(true);

            let html = '';
            options.forEach(function (opt, idx) {
                const hasAmount = opt.amount !== null;
                html += '<div class="donation-tier-option" data-idx="' + idx + '">'
                    + '<label class="d-flex align-items-center gap-2 mb-0" style="cursor:pointer; flex:1;">'
                    + '<input type="checkbox" class="tier-cb" data-idx="' + idx + '">'
                    + '<span><strong>' + escapeHtmlText(opt.label) + '</strong><br><span class="text-muted small">'
                    + (hasAmount ? (DONATION_CURRENCY + ' ' + opt.amount.toFixed(2) + (opt.allow_quantity ? ' each' : '')) : 'Any amount')
                    + '</span></span></label>'
                    + (opt.allow_quantity ? '<input type="number" min="1" value="1" class="form-control form-control-sm tier-qty" style="width:70px; display:none;">' : '')
                    + (!hasAmount ? '<input type="number" min="0" step="0.01" placeholder="Amount" class="form-control form-control-sm tier-free" style="width:110px;">' : '')
                    + '</div>';
            });
            html += '<div class="d-flex justify-content-between fw-bold small mb-3 mt-1"><span>Total</span><span class="tier-total-display">' + DONATION_CURRENCY + ' 0.00</span></div>';
            tiersContainer.innerHTML = html;
            tiersContainer.style.display = 'block';

            function recalc() {
                let total = 0;
                const labels = [];
                const selections = [];
                tiersContainer.querySelectorAll('.donation-tier-option').forEach(function (row) {
                    const idx = row.dataset.idx;
                    const cb = row.querySelector('.tier-cb');
                    const qtyInput = row.querySelector('.tier-qty');
                    const freeInput = row.querySelector('.tier-free');
                    if (qtyInput) { qtyInput.style.display = cb.checked ? 'inline-block' : 'none'; }
                    row.classList.toggle('selected', cb.checked);
                    if (!cb.checked) { return; }
                    const opt = options[idx];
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
                amountInput.value = total.toFixed(2);
                const totalDisplay = tiersContainer.querySelector('.tier-total-display');
                if (totalDisplay) { totalDisplay.textContent = DONATION_CURRENCY + ' ' + total.toFixed(2); }
                const purposeHidden = document.getElementById(config.purposeHiddenId);
                purposeHidden.value = labels.length ? labels.join(', ').substring(0, 250) : 'Event Donation';
                const selectionsHidden = document.getElementById(config.selectionsHiddenId);
                if (selectionsHidden) { selectionsHidden.value = JSON.stringify(selections); }
            }

            tiersContainer.addEventListener('change', recalc);
            tiersContainer.addEventListener('input', recalc);
            recalc();
        }

        eventSelect.addEventListener('change', apply);
        apply();
        return apply;
    }

    const applyDevoteeEventTiers = initEventTierPicker({
        eventSelectId: 'devotee_event_id',
        tiersContainerId: 'devoteeEventTiers',
        manualWrapId: 'devoteeManualAmount',
        amountInputId: 'devotee_amount_input',
        purposeMode: 'hidden',
        purposeHiddenId: 'devotee_purpose_hidden',
        selectionsHiddenId: 'devotee_selections_json',
    });

    const applyGuestEventTiers = initEventTierPicker({
        eventSelectId: 'guest_event_id',
        tiersContainerId: 'guestEventTiers',
        manualWrapId: 'guestManualAmount',
        amountInputId: 'guest_amount_input',
        purposeMode: 'select',
        purposeFieldId: 'guest_purpose_select',
        purposeWrapId: 'guest_purpose_wrap',
        purposeHiddenId: 'guest_purpose_tier_hidden',
        selectionsHiddenId: 'guest_selections_json',
    });

    // Opens the Log Devotee/Guest Donation modal with a given event pre-selected — used by
    // the "Add Donation" buttons inside each event's detail pane on the By Event tab.
    function openDonationModalForEvent(type, eventId) {
        const isDevotee = type === 'devotee';
        const select = document.getElementById(isDevotee ? 'devotee_event_id' : 'guest_event_id');
        select.value = String(eventId);
        select.dispatchEvent(new Event('change'));
        const modalEl = document.getElementById(isDevotee ? 'recordDevoteeDonationModal' : 'recordGuestDonationModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    // Event donations tab: a pill per event switches between All events (one row per
    // event) and that event's own donation table. Export follows the pill — the whole
    // year from All events, or just that event (with its option columns).
    const EVENT_EXPORT_BASE_URL = @json(route('admin.donations.export'));

    document.addEventListener('DOMContentLoaded', function () {
        const pills = document.querySelectorAll('#eventPills [data-event-pane]');
        const exportBtn = document.getElementById('eventExportBtn');
        const baseExport = exportBtn ? exportBtn.href : EVENT_EXPORT_BASE_URL;

        function showEventPane(pill) {
            pills.forEach(p => p.classList.toggle('is-active', p === pill));
            document.querySelectorAll('.event-content-pane').forEach(p => { p.style.display = p.id === pill.dataset.eventPane ? 'block' : 'none'; });
            const id = pill.dataset.eventId;
            if (exportBtn) exportBtn.href = id ? (EVENT_EXPORT_BASE_URL + '?event_id=' + id) : baseExport;
        }
        pills.forEach(p => p.addEventListener('click', () => showEventPane(p)));

        // Links in the summary tables: open the Event donations tab on that event's pill,
        // or another view (General / e-Hundi).
        document.addEventListener('click', function (e) {
            const ev = e.target.closest('[data-open-event]');
            const view = e.target.closest('[data-open-view]');
            if (!ev && !view) return;
            e.preventDefault();
            const tab = document.querySelector('#donationViews [data-view="' + (ev ? 'events' : view.dataset.openView) + '"]');
            if (tab) tab.click();
            if (ev) {
                const pill = document.querySelector('#eventPills [data-event-id="' + ev.dataset.openEvent + '"]');
                if (pill) showEventPane(pill);
            }
            document.getElementById('donationViews').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
</script>
@endsection
