@extends('admin.layouts.app')

@section('title','Pooja bookings')

@section('page-css')
<link href="{{ asset('css/booking-desk.css') }}?v={{ @filemtime(public_path('css/booking-desk.css')) }}" rel="stylesheet">
<style>
    /* Week view (default) */
    .pb-switch { display: inline-flex; padding: 3px; background: #f1f5f9; border-radius: 10px; }
    .pb-switch a { min-height: 34px; padding: 0 14px; border-radius: 8px; display: inline-flex; align-items: center; font-size: 13px; font-weight: 600; color: #475569; text-decoration: none; }
    .pb-switch a.is-active { background: #fff; color: #0f172a; font-weight: 700; box-shadow: 0 1px 2px rgba(15,23,42,.1); }
    .pb-week { display: flex; gap: 16px; min-height: 640px; }
    .pb-week__main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 12px; }
    .pb-week__bar { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .pb-week__bar strong { margin: 0 auto 0 8px; font-size: 15px; }
    .pb-week__bar .btn { min-height: 36px; }
    .pb-week .bd-week-scroll { flex: 1; max-height: 72vh; }
    .pb-week .bd-panel { width: 340px; flex: none; }
    .pb-kpis { display: flex; gap: 18px; font-size: 12.5px; color: #475569; }
    .pb-kpis strong { font-size: 15px; color: #0f172a; }
    @media (max-width: 1100px) { .pb-week { flex-direction: column; } .pb-week .bd-panel { width: auto; } }

    /* Page Header */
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

    /* Cards */
    .stat-card {
        background: white;
        border-radius: 12px;
        padding: 20px 24px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.02);
        border: 1px solid rgba(37, 99, 235, 0.06);
        height: 100%;
    }
    .stat-card .stat-label {
        font-size: 0.85rem;
        text-transform: uppercase;
        color: #475569;
        font-weight: 600;
    }
    .stat-card .stat-number {
        font-size: 1.8rem;
        font-weight: 700;
        color: #0f172a;
        margin-top: 4px;
    }

    /* Table Card */
    .table-card {
        background: white;
        border-radius: 12px;
        border: 1px solid rgba(37, 99, 235, 0.06);
        box-shadow: 0 8px 24px rgba(0,0,0,0.02);
        overflow: hidden;
        padding: 0;
    }
    .table-card .card-header {
        background: transparent;
        border-bottom: 1px solid #e2e8f0;
        padding: 18px 24px;
        font-weight: 600;
        font-size: 1.05rem;
        color: #0f172a;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }
    .table-card .table {
        margin: 0;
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
        transition: 0.2s;
    }

    /* Status Badges */
    .badge-status {
        padding: 6px 16px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.75rem;
        text-transform: capitalize;
    }
    .badge-status.confirmed {
        background: #d1fae5;
        color: #065f46;
    }
    .badge-status.pending {
        background: #fef3c7;
        color: #92400e;
    }
    .badge-status.completed {
        background: #dbeafe;
        color: #1e40af;
    }
    .badge-status.cancelled {
        background: #fee2e2;
        color: #991b1b;
    }

    .badge-pay {
        font-size: 0.7rem;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 8px;
    }
    .badge-pay.paid {
        background: #e6f9f0;
        color: #1f9d6a;
    }
    .badge-pay.pending {
        background: #eff6ff;
        color: #f59e0b;
    }
    .badge-pay.refunded {
        background: #eef2f6;
        color: #4b5563;
    }
    .badge-pay.failed {
        background: #fef2f2;
        color: #ef4444;
    }

    /* Action Buttons */
    .btn-action {
        padding: 6px 12px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.75rem;
        transition: all 0.3s;
        margin: 2px;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        cursor: pointer;
        border: none;
    }
    .btn-action.assign {
        background: #e0f2fe;
        color: #0369a1;
    }
    .btn-action.assign:hover {
        background: #bae6fd;
        transform: translateY(-1px);
    }
    .btn-action.reschedule {
        background: #fef3c7;
        color: #d97706;
    }
    .btn-action.reschedule:hover {
        background: #fde68a;
        transform: translateY(-1px);
    }
    .btn-action.status {
        background: #f3e8ff;
        color: #6b21a8;
    }
    .btn-action.status:hover {
        background: #e9d5ff;
        transform: translateY(-1px);
    }

    /* Modal Styles */
    .modal-content {
        border-radius: 12px;
        border: none;
        box-shadow: 0 24px 48px rgba(0,0,0,0.08);
    }
    .modal-header {
        border-bottom: 1px solid #e2e8f0;
        padding: 20px 24px;
    }
    .modal-header .modal-title {
        font-weight: 700;
        color: #0f172a;
    }
    .modal-body {
        padding: 24px;
    }
    .modal-body label {
        font-weight: 600;
        font-size: 0.85rem;
        color: #334155;
        margin-bottom: 4px;
    }
    .modal-body .form-control,
    .modal-body .form-select {
        border-radius: 12px;
        border: 1px solid #e5e7eb;
        padding: 10px 14px;
        background: #f8fafc;
    }
    .close-btn {
        background: #2563eb;
        color: white;
        border: none;
        border-radius: 50%;
        width: 35px;
        height: 35px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
</style>
@endsection

@section('appbar-tools')
    <div class="pb-switch" role="tablist" aria-label="View">
        <a href="{{ route('admin.bookings.index') }}" class="{{ $view === 'week' ? 'is-active' : '' }}">Week</a>
        <a href="{{ route('admin.bookings.index', ['view' => 'list']) }}" class="{{ $view === 'list' ? 'is-active' : '' }}">List</a>
    </div>
    <a href="{{ route('admin.booking-slots.index') }}" class="btn btn-outline-secondary"><i class="bi bi-calendar2-range me-1"></i>Slots &amp; blocks</a>
    <a href="{{ route('admin.bookings.report') }}" class="btn btn-outline-secondary"><i class="bi bi-bar-chart me-1"></i>Report</a>
    @if($canAddBookings)
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createBookingModal"><i class="bi bi-plus-lg me-1"></i>New booking</button>
    @endif
@endsection

@section('content')
<!-- ===== MESSAGES ===== -->
@if(session('success'))
<div class="alert alert-success alert-dismissible fade show alert-custom mx-4 mt-4 mb-0 animate__animated animate__fadeIn" 
     style="background: #d1fae5; color: #065f46; border-left: 4px solid #059669; border-radius:12px;">
    <i class="bi bi-check-circle-fill me-2"></i>
    <strong>Success!</strong> {{ session('success') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show alert-custom mx-4 mt-4 mb-0 animate__animated animate__fadeIn"
     style="background: #fee2e2; color: #991b1b; border-left: 4px solid #dc3545; border-radius:12px;">
    <i class="bi bi-exclamation-circle-fill me-2"></i>
    <strong>Error!</strong> {{ session('error') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show alert-custom mx-4 mt-4 mb-0 animate__animated animate__fadeIn"
     style="background: #fee2e2; color: #991b1b; border-left: 4px solid #dc3545; border-radius:12px;">
    <i class="bi bi-exclamation-circle-fill me-2"></i>
    <strong>Please check the Create Booking form:</strong>
    <ul class="mb-0 mt-1">
        @foreach($errors->all() as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<div class="container-fluid px-4 py-4">

    @if($view === 'week')
    {{-- Week view — every booking for the week by day and slot, the office's own
         closures shaded. Selecting a booking opens it on the right with everything the
         office can do to it (confirmed bookings are changed here, not at the counter). --}}
    <div class="adm-toolbar mb-3">
        <div class="adm-filter"><label for="pbPriest">Priest</label>
            <select id="pbPriest" class="form-select"><option value="">All priests</option>
                @foreach($priests as $priest)<option value="{{ $priest->priest_id }}">{{ $priest->name }}</option>@endforeach
            </select></div>
        <div class="adm-filter"><label for="pbPooja">Pooja</label>
            <select id="pbPooja" class="form-select"><option value="">All poojas</option>
                @foreach($poojas as $pooja)<option value="{{ $pooja->pooja_id }}">{{ $pooja->pooja_name }}</option>@endforeach
            </select></div>
        <div class="adm-filter"><label>Status</label>
            <div class="bd-filters" id="pbFilters">
                <button type="button" class="bd-filter is-active" data-filter="all"><i></i>All <span data-count="all"></span></button>
                <button type="button" class="bd-filter" data-filter="awaiting"><i></i>Awaiting priest <span data-count="awaiting"></span></button>
                <button type="button" class="bd-filter" data-filter="to_collect"><i></i>To collect <span data-count="to_collect"></span></button>
                <button type="button" class="bd-filter" data-filter="paid"><i></i>Paid <span data-count="paid"></span></button>
            </div></div>
    </div>
    <div class="pb-week">
        <div class="pb-week__main">
            <div class="pb-week__bar">
                <button type="button" class="btn btn-outline-secondary" id="pbPrev" aria-label="Previous week"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" id="pbToday">This week</button>
                <button type="button" class="btn btn-outline-secondary" id="pbNext" aria-label="Next week"><i class="bi bi-chevron-right"></i></button>
                <strong id="pbTitle">This week</strong>
                <span class="text-muted small">Greyed slots are closed; striped ones are blocked — see <a href="{{ route('admin.booking-slots.index') }}">Slots &amp; blocks</a>.</span>
            </div>
            <div class="bd-week-scroll" id="pbWeek"><p class="bd-empty">Loading the week…</p></div>
        </div>
        <aside class="bd-panel" id="pbPanel" aria-live="polite">
            <p class="bd-panel__empty">Select a booking to see it here.<br><br>Awaiting priest → confirm &amp; notify the devotee.<br>To collect → take the payment.</p>
        </aside>
    </div>
    @else
    <!-- FILTER SECTION -->
    <div class="table-card mb-4 p-4 animate__animated animate__fadeIn">
        <form method="GET" action="{{ route('admin.bookings.index') }}">
            <input type="hidden" name="view" value="list">
            <div class="row g-3 align-items-end">
                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-bold">Search Devotee / Priest</label>
                    <input type="text" name="search" class="form-control rounded-pill px-3" value="{{ request('search') }}" placeholder="Search name or mobile...">
                </div>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-bold">Booking Status</label>
                    <select name="booking_status" class="form-select rounded-pill px-3">
                        <option value="">All Statuses</option>
                        <option value="Pending" {{ request('booking_status') === 'Pending' ? 'selected' : '' }}>Pending</option>
                        <option value="Confirmed" {{ request('booking_status') === 'Confirmed' ? 'selected' : '' }}>Confirmed</option>
                        <option value="Completed" {{ request('booking_status') === 'Completed' ? 'selected' : '' }}>Completed</option>
                        <option value="Cancelled" {{ request('booking_status') === 'Cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label fw-bold">Pooja Mode</label>
                    <select name="booking_type" class="form-select rounded-pill px-3">
                        <option value="">All Modes</option>
                        <option value="Offline" {{ request('booking_type') === 'Offline' ? 'selected' : '' }}>Temple</option>
                        <option value="Online" {{ request('booking_type') === 'Online' ? 'selected' : '' }}>Online</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label fw-bold">Booking Date</label>
                    <input type="date" name="date" class="form-control rounded-pill px-3" value="{{ request('date') }}">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-warning w-100 rounded-pill fw-bold">
                        <i class="bi bi-filter"></i> Filter
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- BOOKINGS TABLE -->
    <div class="table-card animate__animated animate__fadeInUp">
        <div class="card-header">
            <span><i class="bi bi-table me-2" style="color:#2563eb;"></i> Booking Records</span>
        </div>
        <div style="padding: 0 20px 20px 20px; overflow-x: auto;">
            <table class="table table-striped" id="bookingsTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Devotee Details</th>
                        <th>Pooja Name</th>
                        <th>Schedule</th>
                        <th>Mode</th>
                        <th>Assigned Priest</th>
                        <th>Amount</th>
                        <th>Booking/Pay Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($bookings as $booking)
                    <tr>
                        <td><strong>BK{{ str_pad($booking->booking_id, 5, '0', STR_PAD_LEFT) }}</strong></td>
                        <td>
                            <div class="fw-bold">{{ $booking->devotee_name }}</div>
                            <div class="small text-muted">{{ $booking->devotee_mobile }}</div>
                            @if($booking->participant_details)
                            <div class="small text-muted mt-1" style="max-width:220px; white-space:pre-wrap;" title="{{ $booking->participant_details }}">
                                <i class="bi bi-people-fill me-1"></i>{{ \Illuminate\Support\Str::limit($booking->participant_details, 60) }}
                            </div>
                            @endif
                        </td>
                        <td>{{ $booking->custom_pooja_label ?: $booking->pooja_name }}</td>
                        <td>
                            <div>{{ date('d M Y', strtotime($booking->booking_date)) }}</div>
                            <div class="small text-muted">{{ date('h:i A', strtotime($booking->booking_time)) }}</div>
                        </td>
                        <td>
                            @if($booking->booking_type === 'Online')
                                <span class="badge bg-info bg-opacity-10 text-info">Online</span>
                            @else
                                <span class="badge bg-secondary bg-opacity-10 text-secondary">Temple</span>
                            @endif
                        </td>
                        <td>
                            @if($booking->priest_name)
                            <div><i class="bi bi-person-heart text-warning"></i> {{ $booking->priest_name }}</div>
                            @else
                            <div class="text-muted small"><i class="bi bi-person-dash"></i> Not yet assigned</div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-bold">{{ $temple['currency'] }} {{ number_format($booking->total_amount, 2) }}</div>
                            <div class="small text-muted">Base: {{ $temple['currency'] }} {{ number_format($booking->amount) }}</div>
                        </td>
                        <td>
                            <span class="badge-status {{ strtolower($booking->booking_status) }}">{{ $booking->booking_status }}</span>
                            <div class="mt-1">
                                <span class="badge-pay {{ strtolower($booking->payment_status) }}">{{ $booking->payment_status }}</span>
                            </div>
                        </td>
                        <td>
                            <button class="btn-action assign assignBtn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#assignPriestModal"
                                    data-id="{{ $booking->booking_id }}"
                                    data-pooja-name="{{ $booking->pooja_name }}"
                                    data-date="{{ $booking->booking_date }}"
                                    data-time="{{ $booking->booking_time }}"
                                    data-current-priest="{{ $booking->priest_name }}"
                                    data-priest-id="{{ $booking->priest_id }}">
                                <i class="bi bi-person-gear"></i> Priest
                            </button>

                            <button class="btn-action reschedule rescheduleBtn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#rescheduleModal"
                                    data-id="{{ $booking->booking_id }}"
                                    data-pooja-name="{{ $booking->pooja_name }}"
                                    data-date="{{ $booking->booking_date }}"
                                    data-time="{{ $booking->booking_time }}">
                                <i class="bi bi-clock-history"></i> Reschedule
                            </button>

                            <button class="btn-action status statusBtn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#statusModal"
                                    data-id="{{ $booking->booking_id }}"
                                    data-booking-status="{{ $booking->booking_status }}"
                                    data-payment-status="{{ $booking->payment_status }}">
                                <i class="bi bi-sliders"></i> Status
                            </button>

                            @if($booking->booking_status === 'Pending')
                            <form method="POST" action="{{ route('admin.bookings.confirm-notify', $booking->booking_id) }}" style="display:inline;" onsubmit="return confirm('Confirm this booking and email the devotee the confirmation?');">
                                @csrf
                                <button type="submit" class="btn-action confirm" style="background:#d1fae5; color:#065f46;">
                                    <i class="bi bi-envelope-check"></i> Confirm &amp; Send Email
                                </button>
                            </form>
                            @endif

                            <a href="{{ route('devotee.bookings.receipt', $booking->booking_id) }}" class="btn-action view text-decoration-none">
                                <i class="bi bi-file-earmark-arrow-down"></i> Receipt
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>

<!-- 1. ASSIGN PRIEST OVERRIDE MODAL -->
<div class="modal fade" id="assignPriestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="assignForm" method="POST" action="">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-person-gear me-2 text-warning"></i> Reassign Priest</h5>
                    <button type="button" class="close-btn" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Booking Pooja</label>
                        <input type="text" id="assign_pooja" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Current Assigned Priest</label>
                        <input type="text" id="assign_current" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Choose New Active Priest</label>
                        <select name="priest_id" id="assign_new_priest" class="form-select" required>
                            <option value="">Select priest</option>
                            @foreach($priests as $priest)
                                <option value="{{ $priest->priest_id }}">{{ $priest->name }} ({{ $priest->specialization }})</option>
                            @endforeach
                        </select>
                        <div class="small text-muted mt-2">
                            <i class="bi bi-info-circle"></i> Showing active priests. System will check for capacity constraints.
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">Confirm Reassign</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. RESCHEDULE MODAL -->
<div class="modal fade" id="rescheduleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="rescheduleForm" method="POST" action="">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-clock-history me-2 text-warning"></i> Reschedule Pooja</h5>
                    <button type="button" class="close-btn" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Booking Pooja</label>
                        <input type="text" id="resched_pooja" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">New Date</label>
                        <input type="date" name="booking_date" id="resched_date" class="form-control" min="{{ date('Y-m-d') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">New Time Slot</label>
                        <select name="booking_time" id="resched_time" class="form-select" required>
                            @foreach(\App\Services\BookingSlots::allTimes() as $t)
                            <option value="{{ $t }}:00">{{ \App\Services\BookingSlots::label($t) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">Confirm Reschedule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 3. UPDATE STATUS MODAL -->
<div class="modal fade" id="statusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="statusForm" method="POST" action="">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-sliders me-2 text-warning"></i> Update Booking Status</h5>
                    <button type="button" class="close-btn" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Booking Status</label>
                        <select name="booking_status" id="stat_booking" class="form-select">
                            <option value="Pending">Pending</option>
                            <option value="Confirmed">Confirmed</option>
                            <option value="Completed">Completed</option>
                            <option value="Cancelled">Cancelled</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Payment Status</label>
                        <select name="payment_status" id="stat_payment" class="form-select">
                            <option value="Pending">Pending</option>
                            <option value="Paid">Paid</option>
                            <option value="Failed">Failed</option>
                            <option value="Refunded">Refunded</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Change Remarks / Audit Note</label>
                        <textarea name="remarks" class="form-control" rows="2" placeholder="Describe the reason for status change..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">Update Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if($canAddBookings)
<!-- 4. CREATE BOOKING MODAL (Phase D — Pooja Portal / Phase E — Ticket POS share this form) -->
<div class="modal fade" id="createBookingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="createBookingForm" method="POST" action="{{ route('admin.bookings.store') }}">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2 text-warning"></i> Create Pooja Booking</h5>
                    <button type="button" class="close-btn" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold mb-0">Pooja</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="cb_is_custom" name="custom_pooja" value="1">
                                <label class="form-check-label small text-muted" for="cb_is_custom">Custom pooja (not in the list)</label>
                            </div>
                        </div>
                        <select name="pooja_id" id="cb_pooja_id" class="form-select" required>
                            <option value="" selected disabled>Select pooja</option>
                            @foreach($poojas->groupBy(fn($p) => $p->category ?: 'General') as $categoryName => $categoryPoojas)
                                <optgroup label="{{ $categoryName }}">
                                    @foreach($categoryPoojas as $pooja)
                                        <option value="{{ $pooja->pooja_id }}">{{ $pooja->pooja_name }} — {{ $temple['currency'] }} {{ number_format($pooja->pooja_fee, 2) }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div id="cb_custom_fields" class="d-none mt-2">
                            <input type="text" name="custom_pooja_label" id="cb_custom_label" class="form-control mb-2" placeholder="Describe the pooja...">
                            <input type="number" name="custom_fee" id="cb_custom_fee" class="form-control" placeholder="Fee ({{ $temple['currency'] }})" step="0.01" min="0">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Booking Date</label>
                            <input type="date" name="booking_date" class="form-control" min="{{ date('Y-m-d') }}" max="{{ date('Y-m-d', strtotime('+10 days')) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Time Slot</label>
                            <select name="booking_time" class="form-select" required>
                                <option value="" selected disabled>Select</option>
                                <option value="06:00:00">06:00 AM</option>
                                <option value="07:00:00">07:00 AM</option>
                                <option value="08:00:00">08:00 AM</option>
                                <option value="09:00:00">09:00 AM</option>
                                <option value="10:00:00">10:00 AM</option>
                                <option value="11:00:00">11:00 AM</option>
                                <option value="12:00:00">12:00 PM</option>
                                <option value="14:00:00">02:00 PM</option>
                                <option value="15:00:00">03:00 PM</option>
                                <option value="16:00:00">04:00 PM</option>
                                <option value="17:00:00">05:00 PM</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Priest <span class="text-muted fw-normal">(optional)</span></label>
                        <select name="priest_option" id="cb_priest_option" class="form-select">
                            <option value="auto" selected>Auto-assign (workload balanced)</option>
                            <option value="preferred">Choose a specific priest</option>
                        </select>
                        <div class="small text-muted mt-1">If no priest is available for this slot, the booking is still created unassigned — you can assign one later.</div>
                    </div>
                    <div class="mb-3 d-none" id="cb_preferred_priest_wrapper">
                        <label class="form-label fw-bold">Preferred Priest</label>
                        <select name="preferred_priest_id" class="form-select">
                            <option value="">Select priest</option>
                            @foreach($priests as $priest)
                                <option value="{{ $priest->priest_id }}">{{ $priest->name }} ({{ $priest->specialization }})</option>
                            @endforeach
                        </select>
                    </div>
                    <hr>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Devotee Name</label>
                            <input type="text" name="devotee_name" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold">Mobile</label>
                            <input type="text" name="devotee_mobile" class="form-control" pattern="[0-9]{10}" placeholder="10 digits" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold">Email</label>
                            <input type="email" name="devotee_email" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Participant Details <span class="text-muted fw-normal">(optional)</span></label>
                        <textarea name="participant_details" class="form-control" rows="2" maxlength="2000" placeholder="Names, gothram, nakshatram for everyone this booking covers, and anything else the priest should know"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Payment Method</label>
                        <select name="payment_method" class="form-select" required>
                            <option value="Cash" selected>Cash at Temple</option>
                            <option value="Counter">Office Counter</option>
                            <option value="Bank">Bank Transfer (pay later)</option>
                        </select>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-info-circle"></i> This booking will be auto-Confirmed, and a confirmation email will be sent to the devotee.
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">Create Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@section('page-js')
@if($view === 'week')
@php
    $pbUrls = [
        'week' => route('admin.booking-desk.week'),
        'booking' => url('/admin/booking-desk/bookings'),
        'receipt' => url('/devotee/booking/receipt'),
        'confirm' => url('/admin/bookings/confirm-notify'),
    ];
@endphp
<script src="{{ asset('js/booking-desk.js') }}?v={{ @filemtime(public_path('js/booking-desk.js')) }}"></script>
<script>
(function () {
    const BD = window.BookingDesk, esc = BD.esc;
    const URLS = @json($pbUrls);
    const CUR = @json($temple['currency'] ?? '');
    const CAN_EDIT = @json($canEditBookings);
    const CSRF = @json(csrf_token());
    const TODAY = @json(now()->toDateString());
    const st = { start: null, filter: 'all', selected: null, data: null };
    const weekEl = document.getElementById('pbWeek');
    const panel = document.getElementById('pbPanel');

    function addDays(date, n) { const d = new Date(date + 'T00:00:00'); d.setDate(d.getDate() + n); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function monday(date) { const d = new Date(date + 'T00:00:00'); return addDays(date, -((d.getDay() + 6) % 7)); }

    function load(start) {
        st.start = monday(start || st.start || TODAY);
        const q = new URLSearchParams({ start: st.start });
        const priest = document.getElementById('pbPriest').value, pooja = document.getElementById('pbPooja').value;
        if (priest) q.set('priest_id', priest);
        if (pooja) q.set('pooja_id', pooja);
        BD.api(URLS.week + '?' + q.toString()).then(function (data) {
            st.data = data;
            document.getElementById('pbTitle').textContent = data.title;
            document.querySelectorAll('#pbFilters [data-count]').forEach(function (el) { el.textContent = data.counts[el.dataset.count] ? '· ' + data.counts[el.dataset.count] : ''; });
            draw();
        }).catch(function (e) { weekEl.innerHTML = '<p class="bd-empty">' + esc(e.message) + '</p>'; });
    }
    function draw() {
        BD.renderWeek(weekEl, st.data, { filter: st.filter, selectedId: st.selected, showPriest: true, onSelect: open });
    }
    function open(id) {
        st.selected = String(id);
        BD.api(URLS.booking + '/' + id).then(function (d) { render(d.booking); })
            .catch(function (e) { panel.innerHTML = '<p class="bd-panel__empty">' + esc(e.message) + '</p>'; });
    }
    function render(b) {
        const money = function (n) { return BD.money(n, CUR); };
        const pooja = esc(b.pooja), when = esc(b.date_label) + ' · ' + esc(b.time_label);
        let html = '<div class="bd-panel__head"><span class="bd-pill bd-pill--' + b.status + '" style="align-self:flex-start">' + esc(b.status_label) + '</span>' +
            '<h3>' + pooja + '</h3><p>' + when + ' · ' + esc(b.priest || 'No priest yet') + '</p></div>' +
            '<div class="bd-panel__body">' +
            '<dl><dt>Devotee</dt><dd><strong>' + esc(b.devotee) + '</strong></dd><dd>' + esc([b.mobile, b.email].filter(Boolean).join(' · ')) + '</dd></dl>' +
            (b.notes ? '<dl><dt>For the priest</dt><dd>' + esc(b.notes) + '</dd></dl>' : '') +
            '<dl><dt>Amount</dt><dd><strong>' + money(b.amount) + '</strong> · ' + (b.payment_status === 'Paid' ? 'Paid by ' + esc(b.payment_method) : 'not paid yet') + '</dd></dl>' +
            '<dl><dt>History</dt><dd><ul class="bd-history">' + (b.history || []).map(function (h) { return '<li>' + esc(h.text) + ' <small>· ' + esc(h.at) + (h.by ? ' · ' + esc(h.by) : '') + '</small></li>'; }).join('') + '</ul></dd></dl>' +
            '</div><div class="bd-panel__foot">';
        const data = ' data-id="' + b.id + '" data-pooja-name="' + pooja + '" data-date="' + esc(b.date) + '" data-time="' + esc(b.time) + ':00"';
        if (CAN_EDIT) {
            if (b.status === 'awaiting') {
                html += '<form method="POST" action="' + URLS.confirm + '/' + b.id + '" onsubmit="return confirm(\'Confirm this booking and email the devotee?\');"><input type="hidden" name="_token" value="' + CSRF + '"><button type="submit" class="bd-btn bd-btn--primary w-100">Confirm &amp; notify devotee</button></form>';
            }
            if (b.can.pay) {
                html += '<label class="small fw-bold text-muted mb-0" for="pbPayMethod">Paid by</label><select class="form-select" id="pbPayMethod"><option value="Cash">Cash</option><option value="Bank Transfer">Bank transfer (received)</option></select>' +
                    '<button type="button" class="bd-btn bd-btn--primary" id="pbPayBtn">Take payment · ' + money(b.amount) + '</button>';
            }
            if (b.status !== 'cancelled' && b.status !== 'completed') {
                html += '<div class="bd-btn-row">' +
                    '<button type="button" class="bd-btn rescheduleBtn" data-bs-toggle="modal" data-bs-target="#rescheduleModal"' + data + '>Reschedule</button>' +
                    '<button type="button" class="bd-btn assignBtn" data-bs-toggle="modal" data-bs-target="#assignPriestModal"' + data + ' data-current-priest="' + esc(b.priest || '') + '" data-priest-id="' + esc(b.priest_id || '') + '">Change priest</button></div>';
            }
            html += '<div class="bd-btn-row">' +
                '<button type="button" class="bd-btn statusBtn" data-bs-toggle="modal" data-bs-target="#statusModal" data-id="' + b.id + '" data-booking-status="' + esc(b.booking_status) + '" data-payment-status="' + esc(b.payment_status) + '">Status…</button>' +
                '<a class="bd-btn" href="' + URLS.receipt + '/' + b.id + '" target="_blank">Receipt</a></div>';
        } else {
            html += '<a class="bd-btn" href="' + URLS.receipt + '/' + b.id + '" target="_blank">Receipt</a>';
        }
        html += '<div class="text-danger small d-none" id="pbPanelError"></div></div>';
        panel.innerHTML = html;
        const payBtn = document.getElementById('pbPayBtn');
        if (payBtn) payBtn.addEventListener('click', function () {
            payBtn.disabled = true;
            BD.api(URLS.booking + '/' + b.id + '/pay', { method: 'POST', body: { payment_method: document.getElementById('pbPayMethod').value } })
                .then(function () { load(); open(b.id); })
                .catch(function (e) { payBtn.disabled = false; const er = document.getElementById('pbPanelError'); er.textContent = e.message; er.classList.remove('d-none'); });
        });
    }

    document.querySelectorAll('#pbFilters .bd-filter').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#pbFilters .bd-filter').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
            st.filter = btn.dataset.filter; draw();
        });
    });
    document.getElementById('pbPriest').addEventListener('change', function () { load(); });
    document.getElementById('pbPooja').addEventListener('change', function () { load(); });
    document.getElementById('pbPrev').addEventListener('click', function () { load(addDays(st.start, -7)); });
    document.getElementById('pbNext').addEventListener('click', function () { load(addDays(st.start, 7)); });
    document.getElementById('pbToday').addEventListener('click', function () { load(TODAY); });
    load(@json(request('week', now()->toDateString())));
})();
</script>
@endif
<script>
    $(document).ready(function() {
        // Embed approved leaves
        const approvedLeaves = {!! json_encode($leaves) !!};

        // Capture all original options from the priest select dropdown
        const allPriestOptions = [];
        $('#assign_new_priest option').each(function() {
            allPriestOptions.push({
                value: $(this).val(),
                text: $(this).text()
            });
        });

        // Initialize DataTable (List view only)
        if ($('#bookingsTable').length) $('#bookingsTable').DataTable({
            pageLength: 10,
            responsive: true,
            order: [[3, 'desc']],
            columnDefs: [
                { orderable: false, targets: 8 }
            ],
            language: {
                emptyTable: "No booking records found."
            }
        });

        // Auto-hide alerts
        setTimeout(function() {
            $('.alert-success, .alert-danger').fadeOut('slow');
        }, 4000);

        // Create Booking modal: toggle the preferred-priest select
        $('#cb_priest_option').on('change', function() {
            $('#cb_preferred_priest_wrapper').toggleClass('d-none', $(this).val() !== 'preferred');
        });

        // Create Booking modal: toggle between the catalog select and custom pooja fields
        $('#cb_is_custom').on('change', function() {
            const custom = $(this).is(':checked');
            $('#cb_pooja_id').toggleClass('d-none', custom).prop('required', !custom);
            $('#cb_custom_fields').toggleClass('d-none', !custom);
            $('#cb_custom_label, #cb_custom_fee').prop('required', custom);
        });

        // Populate Assign modal
        $(document).on('click', '.assignBtn', function() {
            const data = $(this).data();
            $('#assign_pooja').val(data.poojaName);
            $('#assign_current').val(data.currentPriest);
            
            const bookingDate = data.date;
            const selectEl = $('#assign_new_priest');
            selectEl.empty();
            
            allPriestOptions.forEach(opt => {
                if (opt.value === '') {
                    selectEl.append($('<option>', { value: '', text: opt.text }));
                    return;
                }
                
                // Check if this priest is on approved leave on the booking date
                const onLeave = approvedLeaves.some(leave => {
                    return leave.priest_id == opt.value && 
                           leave.start_date <= bookingDate && 
                           leave.end_date >= bookingDate;
                });
                
                if (!onLeave) {
                    selectEl.append($('<option>', { value: opt.value, text: opt.text }));
                }
            });

            selectEl.val(data.priestId);
            $('#assignForm').attr('action', `/admin/bookings/override-priest/${data.id}`);
        });

        // Populate Reschedule modal
        $(document).on('click', '.rescheduleBtn', function() {
            const data = $(this).data();
            $('#resched_pooja').val(data.poojaName);
            $('#resched_date').val(data.date);
            $('#resched_time').val(data.time);
            $('#rescheduleForm').attr('action', `/admin/bookings/reschedule/${data.id}`);
        });

        // Populate Status modal
        $(document).on('click', '.statusBtn', function() {
            const data = $(this).data();
            $('#stat_booking').val(data.bookingStatus);
            $('#stat_payment').val(data.paymentStatus);
            $('#statusForm').attr('action', `/admin/bookings/status/${data.id}`);
        });
    });
</script>
@endsection
