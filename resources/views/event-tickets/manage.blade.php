@php
    $evKey = $event->slug ?? $event->event_id;
    $cur = $temple['currency'] ?? 'AUD';
    $sym = $cur === 'AUD' ? '$' : $cur . ' ';
    $money = fn ($v) => $sym . number_format((float) $v, 2);
    $dt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('Y-m-d\TH:i') : '';
    $posCan = \App\Services\EventTicketPosNav::can($event, auth()->user());
    if (!\App\Services\EventTicketPosNav::allowedTab($tab, $posCan)) { $tab = 'dashboard'; }
    $group = \App\Services\EventTicketPosNav::groupOf($tab);
    $groupTabs = \App\Services\EventTicketPosNav::tabsFor($group, $posCan);
    $tabTitle = $groupTabs[$tab] ?? 'Dashboard';
    $tabHints = [
        'dashboard' => 'Sales, money taken and check-ins at a glance.',
        'orders' => 'Every booking: online, counter, complimentary and paper books.',
        'attendees' => 'Everyone with a ticket, one row per person.',
        'waitlist' => 'People waiting for tickets when sold out.',
        'types' => 'What people can buy: Adult, Child, Family, VIP …',
        'sessions' => 'For events that run more than once.',
        'promos' => 'Discount and unlock codes.',
        'questions' => 'Extra questions on the booking form.',
        'design' => 'How tickets look on phones, in the PDF, on counter prints and in paper books.',
        'books' => 'Numbered paper tickets for volunteers to sell.',
        'cash' => 'Hand over cash from ticket sales.',
        'settings' => 'Sales, payments, booking form and email.',
    ];
@endphp
@extends('event-tickets.layouts.pos', ['posActive' => $group, 'posView' => 'manage', 'posCan' => $posCan])
@section('title', $tabTitle)

@section('content')
<div class="tk-page">
    <div class="tk-head">
        <div><h2>{{ $tabTitle }}</h2><div class="tk-head-sub">{{ $tabHints[$tab] ?? '' }}</div></div>
    </div>
    @if(count($groupTabs) > 1)
    <nav class="tk-tabs" aria-label="{{ \App\Services\EventTicketPosNav::GROUPS[$group]['label'] }}">
        @foreach($groupTabs as $key => $label)
            <a href="?tab={{ $key }}" class="{{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @endif
    @if(session('success'))<div class="tk-alert ok">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="tk-alert err">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="tk-alert err">{{ $errors->first() }}</div>@endif

    @if($settings->stripe_test_mode)
        <div class="tk-alert warn"><strong>Test mode is on.</strong> Online ticket payments for this event go to the Stripe sandbox and no real money is taken. Turn it off in Settings before sales open.</div>
    @endif
    @if($tab === 'dashboard' && !$stripeReady)
        <div class="tk-alert warn">The Stripe account chosen for this event isn't set up on this server, so paid online tickets can't be sold yet.</div>
    @endif
    @if(!$settings->exists || !$settings->enabled)
        <div class="tk-alert warn d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div><strong>Tickets are switched off for this event.</strong> Set up your ticket types and design, then switch tickets on under Settings.</div>
            @if($canManage && $tab !== 'settings')<a class="btn btn-sm btn-maroon" href="?tab=settings">Open settings</a>@endif
        </div>
    @endif

{{-- ============================================================ DASHBOARD --}}
@if($tab === 'dashboard')
    @php
        $cap = $summary['capacity'];
        $used = $summary['seats_sold'] + $summary['seats_in_books'] + max(0, $summary['seats_held']);
        $pct = $cap ? min(100, (int) round($used / max(1, $cap) * 100)) : null;
        $inPct = $summary['seats_sold'] ? (int) round($summary['checked_in'] / $summary['seats_sold'] * 100) : 0;
    @endphp
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="kpi"><div class="l">Seats left</div><div class="v">@if($cap){{ number_format(max(0, $cap - $used)) }}<span class="muted" style="font-size:.9rem;"> / {{ number_format($cap) }}</span>@else<span style="font-size:1.1rem;">No limit</span>@endif</div>
            <div class="s">{{ number_format($summary['seats_sold']) }} sold · {{ number_format($summary['seats_in_books']) }} in paper books · {{ max(0, $summary['seats_held']) }} being paid for</div>@if($pct !== null)<div class="bar"><span style="width:{{ $pct }}%"></span></div>@endif</div></div>
        <div class="col-6 col-lg-3"><div class="kpi"><div class="l">Money taken</div><div class="v">{{ $money($summary['net']) }}</div><div class="s">{{ $summary['orders'] }} bookings · refunds {{ $money($summary['refunded']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="kpi"><div class="l">Ticket income</div><div class="v">{{ $money($summary['ticket_income']) }}</div><div class="s">Discounts {{ $money($summary['discounts']) }} · card fees {{ $money($summary['fees']) }} · donations {{ $money($summary['donations']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="kpi"><div class="l">Checked in</div><div class="v">{{ number_format($summary['checked_in']) }} <span class="muted" style="font-size:.9rem;">/ {{ number_format($summary['seats_sold']) }}</span></div><div class="bar"><span style="width:{{ $inPct }}%;background:#16a34a;"></span></div></div></div>
    </div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="et-card"><div class="hd"><h2>By ticket type</h2></div><div class="bd p-0">
                <table class="et"><thead><tr><th>Type</th><th class="text-end">Price</th><th class="text-end">Sold</th><th class="text-end">In books</th><th class="text-end">Left</th><th class="text-end">Income</th></tr></thead><tbody>
                @forelse($summary['types'] as $row)
                    <tr><td>{{ $row['type']->name }} @if($row['type']->seats() > 1)<span class="muted">· {{ $row['type']->seats() }} seats</span>@elseif($row['type']->isAddon())<span class="muted">· add-on</span>@endif @if($row['type']->status !== 'Active')<span class="pill p-off">Off</span>@endif</td>
                        <td class="text-end">{{ $money($row['type']->currentPrice()) }}</td><td class="text-end">{{ $row['sold'] }}</td><td class="text-end">{{ $row['in_books'] }}</td>
                        <td class="text-end">@if($row['type']->quantity_limit){{ $row['left'] }} <span class="muted small">/ {{ $row['type']->quantity_limit }}</span>@else<span class="muted">—</span>@endif</td><td class="text-end">{{ $money($row['revenue']) }}</td></tr>
                @empty
                    <tr><td colspan="6" class="muted text-center py-4">No ticket types yet. @if($canManage)<a href="?tab=types">Add one</a>.@endif</td></tr>
                @endforelse
                </tbody></table>
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="et-card"><div class="hd"><h2>By channel</h2></div><div class="bd p-0">
                <table class="et"><thead><tr><th>Channel</th><th class="text-end">Bookings</th><th class="text-end">Amount</th></tr></thead><tbody>
                @foreach($summary['by_channel'] as $row)<tr><td>{{ $row['label'] }}</td><td class="text-end">{{ $row['orders'] }}</td><td class="text-end">{{ $money($row['amount']) }}</td></tr>@endforeach
                </tbody></table>
            </div></div>
            @if($summary['promo_uses']->isNotEmpty())
            <div class="et-card"><div class="hd"><h2>Promo codes used</h2></div><div class="bd p-0">
                <table class="et"><thead><tr><th>Code</th><th class="text-end">Uses</th><th class="text-end">Discount</th></tr></thead><tbody>
                @foreach($summary['promo_uses'] as $p)<tr><td class="mono">{{ $p->promo_code }}</td><td class="text-end">{{ $p->uses }}</td><td class="text-end">{{ $money($p->discount) }}</td></tr>@endforeach
                </tbody></table>
            </div></div>
            @endif
        </div>
    </div>
@endif

{{-- ============================================================ ORDERS --}}
@if($tab === 'orders')
    <div class="et-card">
        <div class="hd">
            <h2>Bookings <span class="muted fw-normal">({{ $orders->count() }})</span></h2>
            <div class="filter-bar">
                <input type="search" class="form-control form-control-sm" id="orderSearch" placeholder="Search name, email, reference…">
                <select class="form-select form-select-sm" id="orderStatus"><option value="">All statuses</option>@foreach(['Paid', 'Held', 'Refunded', 'Cancelled', 'Expired'] as $s)<option>{{ $s }}</option>@endforeach</select>
                <select class="form-select form-select-sm" id="orderChannel"><option value="">All channels</option>@foreach(\App\Models\EventTicketOrder::CHANNELS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.events.tickets.export', $evKey) }}?kind=orders"><i class="bi bi-download"></i> CSV</a>
                @if($canManage)<button class="btn btn-sm btn-maroon" data-bs-toggle="modal" data-bs-target="#compModal"><i class="bi bi-gift"></i> Complimentary</button>@endif
            </div>
        </div>
        <div class="bd p-0 table-responsive">
            <table class="et" id="orderTable"><thead><tr><th>Reference</th><th>When</th><th>Name</th><th>Tickets</th><th>Channel</th><th>Payment</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($orders as $o)
                <tr data-status="{{ $o->status }}" data-channel="{{ $o->channel }}" data-search="{{ strtolower($o->reference . ' ' . $o->customer_name . ' ' . $o->email . ' ' . $o->mobile) }}">
                    <td class="mono">{{ $o->reference }}@if($o->stripe_mode === 'test') <span class="badge bg-warning text-dark">Test</span>@endif</td>
                    <td class="text-nowrap">{{ $o->created_at->format('d M, g:i A') }}</td>
                    <td>{{ $o->customer_name ?: '—' }}<div class="muted small">{{ $o->email }}</div></td>
                    <td>{{ $o->items->map(fn ($i) => $i->quantity . '× ' . $i->ticket_name)->implode(', ') }}@if($o->session)<div class="muted small">{{ $o->session->name }}</div>@endif</td>
                    <td>{{ $o->channelLabel() }}@if($o->seller)<div class="muted small">{{ $o->seller->name }}</div>@endif</td>
                    <td>{{ $o->payment_method ?: '—' }}</td>
                    <td class="text-end">{{ $money($o->total_amount) }}@if($o->refunded_amount > 0)<div class="small text-danger">−{{ $money($o->refunded_amount) }}</div>@endif</td>
                    <td><span class="pill p-{{ $o->status }}">{{ $o->status }}</span></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.events.tickets.order', [$evKey, $o->id]) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted text-center py-4">No bookings yet.</td></tr>
            @endforelse
            </tbody></table>
        </div>
    </div>
    @if($canManage)
    <div class="modal fade" id="compModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="POST" action="{{ route('admin.events.tickets.comp', $evKey) }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Issue complimentary tickets</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row g-2">
                <div class="col-12"><label class="form-label">Name</label><input class="form-control" name="customer_name" required maxlength="255"></div>
                <div class="col-md-6"><label class="form-label">Email (tickets sent here)</label><input class="form-control" type="email" name="email" maxlength="255"></div>
                <div class="col-md-6"><label class="form-label">Mobile</label><input class="form-control" name="mobile" maxlength="30"></div>
                @if($sessions->where('status', 'Active')->isNotEmpty())
                <div class="col-12"><label class="form-label">Session</label><select class="form-select" name="session_id" required>@foreach($sessions->where('status', 'Active') as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                @endif
                <div class="col-12"><label class="form-label">Tickets</label>
                    @foreach($types->where('status', 'Active') as $t)
                    <div class="d-flex justify-content-between align-items-center mb-1"><span>{{ $t->name }}</span><input class="form-control form-control-sm" style="width:90px;" type="number" min="0" max="500" name="qty[{{ $t->id }}]" value="0"></div>
                    @endforeach
                </div>
                <div class="col-12"><label class="form-label">Note (who approved it, why)</label><input class="form-control" name="notes" maxlength="1000"></div>
            </div>
        </div>
        <div class="modal-footer"><button class="btn btn-maroon">Issue tickets</button></div>
    </form></div></div>
    @endif
@endif

{{-- ============================================================ ATTENDEES --}}
@if($tab === 'attendees')
    <div class="et-card">
        <div class="hd">
            <h2>Attendees <span class="muted fw-normal">({{ $attendees->count() }} people)</span></h2>
            <div class="filter-bar">
                <input type="search" class="form-control form-control-sm" id="attSearch" placeholder="Search name, ticket number, booking…">
                <select class="form-select form-select-sm" id="attIn"><option value="">Everyone</option><option value="in">Checked in</option><option value="out">Not checked in</option></select>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.events.tickets.export', $evKey) }}?kind=attendees"><i class="bi bi-download"></i> CSV</a>
            </div>
        </div>
        <div class="bd p-0 table-responsive">
            <table class="et" id="attTable"><thead><tr><th>Ticket</th><th>Seat</th><th>Name</th><th>Type</th><th>Booking</th><th>Booked by</th><th>Checked in</th></tr></thead><tbody>
            @forelse($attendees as $a)
                <tr data-in="{{ $a->checked_in_at ? 'in' : 'out' }}" data-search="{{ strtolower($a->pass->pass_number . ' ' . $a->attendee_name . ' ' . ($a->pass->order->reference ?? '') . ' ' . ($a->pass->order->customer_name ?? '')) }}">
                    <td class="mono">{{ $a->pass->pass_number }}</td><td>{{ $a->seat_label ?: $a->seat_no }}</td><td>{{ $a->attendee_name ?: '—' }}</td>
                    <td>{{ $a->pass->type->name ?? '—' }}@if($a->pass->session)<div class="muted small">{{ $a->pass->session->name }}</div>@endif</td>
                    <td>@if($a->pass->order)<a class="mono" href="{{ route('admin.events.tickets.order', [$evKey, $a->pass->order->id]) }}">{{ $a->pass->order->reference }}</a>@endif</td>
                    <td>{{ $a->pass->order->customer_name ?? '' }}</td>
                    <td>@if($a->checked_in_at)<span class="pill p-Paid">{{ $a->checked_in_at->format('g:i A') }}</span>@else<span class="muted">—</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted text-center py-4">No tickets issued yet.</td></tr>
            @endforelse
            </tbody></table>
        </div>
    </div>
@endif

{{-- ============================================================ TICKET TYPES --}}
@if($tab === 'types' && $canManage)
    <div class="et-card">
        <div class="hd"><h2>Ticket types</h2><button class="btn btn-sm btn-maroon" data-edit-type="{}"><i class="bi bi-plus-lg"></i> Add ticket type</button></div>
        <div class="bd p-0 table-responsive">
            <table class="et"><thead><tr><th>Name</th><th class="text-end">Price</th><th>Early bird</th><th class="text-end">Seats each</th><th class="text-end">Taken</th><th class="text-end">Limit</th><th>Sold on</th><th>Session</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($types as $t)
                <tr>
                    <td><strong>{{ $t->name }}</strong>@if($t->hidden) <span class="pill p-offered">Code only</span>@endif @if($t->category)<div class="muted small">{{ $t->category }}</div>@endif</td>
                    <td class="text-end">{{ $money($t->price) }}</td>
                    <td>@if($t->early_bird_price !== null){{ $money($t->early_bird_price) }} <span class="muted small">until {{ $t->early_bird_until?->format('d M Y g:i A') }}</span>@else<span class="muted">—</span>@endif</td>
                    <td class="text-end">{{ $t->isAddon() ? 'Add-on' : $t->seats() }}@if($t->seats() > 1)<div class="muted small">{{ implode(', ', $t->seatLabelList()) }}</div>@endif</td>
                    <td class="text-end">{{ \App\Services\EventTicketService::typeTaken($t) }}<div class="muted small">incl. paper books</div></td>
                    <td class="text-end">{{ $t->quantity_limit ?: '—' }}</td>
                    <td>{{ ['both' => 'Online + counter', 'online' => 'Online only', 'counter' => 'Counter only'][$t->channel] ?? $t->channel }}</td>
                    <td>{{ $t->session->name ?? 'All' }}</td>
                    <td><span class="pill {{ $t->status === 'Active' ? 'p-on' : 'p-off' }}">{{ $t->status }}</span></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-secondary" data-edit-type="{{ json_encode(array_merge($t->only(['id', 'name', 'description', 'category', 'price', 'early_bird_price', 'seats_per_ticket', 'seat_labels', 'quantity_limit', 'min_per_order', 'max_per_order', 'channel', 'hidden', 'color', 'status', 'sort_order', 'session_id']), ['early_bird_until' => $dt($t->early_bird_until), 'sales_start_at' => $dt($t->sales_start_at), 'sales_end_at' => $dt($t->sales_end_at)])) }}">Edit</button>
                        <form method="POST" action="{{ route('admin.events.tickets.types.delete', [$evKey, $t->id]) }}" class="d-inline" onsubmit="return confirm('Delete this ticket type? If it has sales it will be switched off instead.');">@csrf<button class="btn btn-sm btn-outline-danger">Delete</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="muted text-center py-4">No ticket types yet — add Adult, Child, Family and so on.</td></tr>
            @endforelse
            </tbody></table>
        </div>
    </div>
    <div class="modal fade" id="typeModal" tabindex="-1"><div class="modal-dialog modal-lg"><form class="modal-content" method="POST" id="typeForm" data-store="{{ route('admin.events.tickets.types.store', $evKey) }}" data-update="{{ url('/admin/events/' . $evKey . '/tickets/types') }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title" id="typeModalTitle">Ticket type</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">Name</label><input class="form-control" name="name" required maxlength="255" placeholder="Adult, Child, Family, Sponsor table…"></div>
            <div class="col-md-3"><label class="form-label">Price</label><input class="form-control" type="number" step="0.01" min="0" name="price" required></div>
            <div class="col-md-3"><label class="form-label">Category</label><input class="form-control" name="category" maxlength="100" placeholder="optional"></div>
            <div class="col-12"><label class="form-label">Description (shown to buyers)</label><input class="form-control" name="description" maxlength="1000"></div>
            <div class="col-12 sec-title mb-0">Seats</div>
            <div class="col-md-3"><label class="form-label">Seats per ticket</label><input class="form-control" type="number" min="0" max="50" name="seats_per_ticket" value="1" required><div class="help">Family of 4 = 4. 0 = add-on (meal, parking) — no seat, QR is collected</div></div>
            <div class="col-md-9"><label class="form-label">What each seat is called</label><input class="form-control" name="seat_labels" maxlength="255" placeholder="e.g. Adult, Adult, Child, Child"><div class="help">Comma separated, one per seat. Shown on each person's QR ticket.</div></div>
            <div class="col-md-4"><label class="form-label">Limit for this type (tickets)</label><input class="form-control" type="number" min="1" name="quantity_limit" placeholder="no limit"></div>
            <div class="col-md-4"><label class="form-label">Min per booking</label><input class="form-control" type="number" min="1" max="100" name="min_per_order" value="1" required></div>
            <div class="col-md-4"><label class="form-label">Max per booking</label><input class="form-control" type="number" min="1" max="500" name="max_per_order" placeholder="no limit"></div>
            <div class="col-12 sec-title mb-0">Pricing and sale dates</div>
            <div class="col-md-4"><label class="form-label">Early-bird price</label><input class="form-control" type="number" step="0.01" min="0" name="early_bird_price" placeholder="none"></div>
            <div class="col-md-4"><label class="form-label">Early bird ends</label><input class="form-control" type="datetime-local" name="early_bird_until"></div>
            <div class="col-md-4"></div>
            <div class="col-md-4"><label class="form-label">On sale from</label><input class="form-control" type="datetime-local" name="sales_start_at"></div>
            <div class="col-md-4"><label class="form-label">On sale until</label><input class="form-control" type="datetime-local" name="sales_end_at"></div>
            <div class="col-12 sec-title mb-0">Where and how it is sold</div>
            <div class="col-md-4"><label class="form-label">Sold</label><select class="form-select" name="channel"><option value="both">Online and at the counter</option><option value="online">Online only</option><option value="counter">Counter only</option></select></div>
            <div class="col-md-4"><label class="form-label">Session</label><select class="form-select" name="session_id"><option value="">All sessions</option>@foreach($sessions as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Status</label><select class="form-select" name="status"><option>Active</option><option>Inactive</option></select></div>
            <div class="col-md-4"><label class="form-label">Display order</label><input class="form-control" type="number" min="0" name="sort_order" value="0"></div>
            <div class="col-md-4"><label class="form-label">Colour (counter button)</label><input class="form-control form-control-color" type="color" name="color" value="#6B0F1A"></div>
            <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="hidden" value="1" id="typeHidden"><label class="form-check-label" for="typeHidden">Hidden online — only shown with a promo code</label></div></div>
        </div></div>
        <div class="modal-footer"><button class="btn btn-maroon">Save ticket type</button></div>
    </form></div></div>
@endif

{{-- ============================================================ SESSIONS --}}
@if($tab === 'sessions' && $canManage)
    <div class="row g-3">
        <div class="col-lg-7"><div class="et-card"><div class="hd"><h2>Sessions</h2></div><div class="bd p-0">
            <table class="et"><thead><tr><th>Name</th><th>Starts</th><th class="text-end">Seats</th><th class="text-end">Sold</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($sessions as $s)
                <tr><td><strong>{{ $s->name }}</strong></td><td>{{ $s->starts_at?->format('D d M Y, g:i A') ?? '—' }}</td><td class="text-end">{{ $s->capacity ?: '—' }}</td>
                    <td class="text-end">{{ \App\Models\EventTicketPass::where('session_id', $s->id)->where('status', 'valid')->sum('seats') }}</td>
                    <td><span class="pill {{ $s->status === 'Active' ? 'p-on' : 'p-off' }}">{{ $s->status }}</span></td>
                    <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-secondary" data-edit-session="{{ json_encode(array_merge($s->only(['id', 'name', 'capacity', 'status', 'sort_order']), ['starts_at' => $dt($s->starts_at), 'ends_at' => $dt($s->ends_at)])) }}">Edit</button>
                        <form method="POST" action="{{ route('admin.events.tickets.sessions.delete', [$evKey, $s->id]) }}" class="d-inline" onsubmit="return confirm('Delete this session?');">@csrf<button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
            @empty
                <tr><td colspan="6" class="muted text-center py-4">No sessions. Leave this empty if the event runs once — buyers then don't have to choose.</td></tr>
            @endforelse
            </tbody></table>
        </div></div></div>
        <div class="col-lg-5"><div class="et-card"><div class="hd"><h2 id="sessionFormTitle">Add a session</h2></div><div class="bd">
            <form method="POST" action="{{ route('admin.events.tickets.sessions.store', $evKey) }}" id="sessionForm" class="row g-2">
                @csrf<input type="hidden" name="session_id">
                <div class="col-12"><label class="form-label">Name</label><input class="form-control" name="name" required maxlength="255" placeholder="Saturday evening"></div>
                <div class="col-md-6"><label class="form-label">Starts</label><input class="form-control" type="datetime-local" name="starts_at"></div>
                <div class="col-md-6"><label class="form-label">Ends</label><input class="form-control" type="datetime-local" name="ends_at"></div>
                <div class="col-md-6"><label class="form-label">Seats for this session</label><input class="form-control" type="number" min="1" name="capacity" placeholder="no limit"></div>
                <div class="col-md-3"><label class="form-label">Status</label><select class="form-select" name="status"><option>Active</option><option>Inactive</option></select></div>
                <div class="col-md-3"><label class="form-label">Order</label><input class="form-control" type="number" min="0" name="sort_order" value="0"></div>
                <div class="col-12"><button class="btn btn-maroon">Save session</button> <a href="?tab=sessions" class="btn btn-link">Clear</a></div>
            </form>
        </div></div></div>
    </div>
@endif

{{-- ============================================================ PROMO CODES --}}
@if($tab === 'promos' && $canManage)
    <div class="row g-3">
        <div class="col-lg-7"><div class="et-card"><div class="hd"><h2>Promo codes</h2></div><div class="bd p-0 table-responsive">
            <table class="et"><thead><tr><th>Code</th><th>Discount</th><th>Applies to</th><th class="text-end">Used</th><th>Valid</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($promos as $p)
                <tr><td class="mono"><strong>{{ $p->code }}</strong>@if($p->description)<div class="muted small" style="font-family:inherit;">{{ $p->description }}</div>@endif</td>
                    <td>{{ $p->discount_type === 'percent' ? rtrim(rtrim(number_format($p->discount_value, 2), '0'), '.') . '%' : ($p->discount_type === 'amount' ? $money($p->discount_value) . ' off' : 'No discount') }}
                        @if($p->unlocks)<div class="muted small">Unlocks: {{ $types->whereIn('id', $p->unlocks)->pluck('name')->implode(', ') }}</div>@endif</td>
                    <td>{{ $p->applies_to ? $types->whereIn('id', $p->applies_to)->pluck('name')->implode(', ') : 'All tickets' }}</td>
                    <td class="text-end">{{ $p->timesUsed() }}{{ $p->max_uses ? ' / ' . $p->max_uses : '' }}</td>
                    <td class="small">{{ $p->valid_from?->format('d M') ?? '' }}{{ $p->valid_until ? ' – ' . $p->valid_until->format('d M Y') : '' }}</td>
                    <td><span class="pill {{ $p->status === 'Active' ? 'p-on' : 'p-off' }}">{{ $p->status }}</span></td>
                    <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-secondary" data-edit-promo="{{ json_encode(array_merge($p->only(['id', 'code', 'description', 'discount_type', 'discount_value', 'max_uses', 'status']), ['applies_to' => $p->applies_to ?? [], 'unlocks' => $p->unlocks ?? [], 'valid_from' => $dt($p->valid_from), 'valid_until' => $dt($p->valid_until)])) }}">Edit</button>
                        <form method="POST" action="{{ route('admin.events.tickets.promos.delete', [$evKey, $p->id]) }}" class="d-inline" onsubmit="return confirm('Delete this code?');">@csrf<button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
            @empty
                <tr><td colspan="7" class="muted text-center py-4">No promo codes yet.</td></tr>
            @endforelse
            </tbody></table>
        </div></div></div>
        <div class="col-lg-5"><div class="et-card"><div class="hd"><h2 id="promoFormTitle">Add a promo code</h2></div><div class="bd">
            <form method="POST" action="{{ route('admin.events.tickets.promos.store', $evKey) }}" id="promoForm" class="row g-2">
                @csrf<input type="hidden" name="promo_id">
                <div class="col-md-6"><label class="form-label">Code</label><div class="input-group"><input class="form-control text-uppercase mono" name="code" required maxlength="40" pattern="[A-Za-z0-9_-]+"><button type="button" class="btn btn-outline-secondary" id="promoGenerate" title="Make a random code">Generate</button></div></div>
                <div class="col-md-6"><label class="form-label">Status</label><select class="form-select" name="status"><option>Active</option><option>Inactive</option></select></div>
                <div class="col-12"><label class="form-label">Description (for your reference)</label><input class="form-control" name="description" maxlength="255" placeholder="Committee members, sponsors…"></div>
                <div class="col-md-6"><label class="form-label">Discount</label><select class="form-select" name="discount_type"><option value="percent">Percentage off</option><option value="amount">Dollar amount off</option><option value="none">No discount (unlock only)</option></select></div>
                <div class="col-md-6"><label class="form-label">Value</label><input class="form-control" type="number" step="0.01" min="0" name="discount_value" value="0"></div>
                <div class="col-12"><label class="form-label">Discount applies to</label><div class="d-flex flex-wrap gap-2">@foreach($types as $t)<label class="form-check-label border rounded px-2 py-1"><input type="checkbox" class="form-check-input me-1" name="applies_to[]" value="{{ $t->id }}">{{ $t->name }}</label>@endforeach</div><div class="help">Tick none for all tickets.</div></div>
                <div class="col-12"><label class="form-label">Reveals hidden ticket types</label><div class="d-flex flex-wrap gap-2">@forelse($types->where('hidden', true) as $t)<label class="form-check-label border rounded px-2 py-1"><input type="checkbox" class="form-check-input me-1" name="unlocks[]" value="{{ $t->id }}">{{ $t->name }}</label>@empty<span class="help">No hidden ticket types.</span>@endforelse</div></div>
                <div class="col-md-4"><label class="form-label">Max uses</label><input class="form-control" type="number" min="1" name="max_uses" placeholder="no limit"><div class="help">Bookings, not tickets</div></div>
                <div class="col-md-4"><label class="form-label">Valid from</label><input class="form-control" type="datetime-local" name="valid_from"></div>
                <div class="col-md-4"><label class="form-label">Valid until</label><input class="form-control" type="datetime-local" name="valid_until"></div>
                <div class="col-12"><button class="btn btn-maroon">Save code</button> <a href="?tab=promos" class="btn btn-link">Clear</a></div>
            </form>
            <p class="muted small mt-3 mb-0"><strong>Sponsors:</strong> for a sponsor's seats, either issue complimentary tickets from the Orders tab (emailed straight away), or give them a code worth their seats — e.g. "Dollar amount off" $600 on VIP with max uses 1 covers 6 VIP seats; extra tickets are paid as normal.</p>
            <script>
            document.getElementById('promoGenerate').addEventListener('click', function () {
                const chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
                let code = '';
                const bytes = new Uint8Array(8);
                crypto.getRandomValues(bytes);
                bytes.forEach(function (b) { code += chars[b % chars.length]; });
                document.querySelector('#promoForm [name=code]').value = code.slice(0, 4) + '-' + code.slice(4);
            });
            </script>
        </div></div></div>
    </div>
@endif

{{-- ============================================================ QUESTIONS --}}
@if($tab === 'questions' && $canManage)
    <div class="row g-3">
        <div class="col-lg-7"><div class="et-card"><div class="hd"><h2>Booking questions</h2></div><div class="bd p-0">
            <table class="et"><thead><tr><th>Question</th><th>Type</th><th>Asked</th><th>Required</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($questions as $q)
                <tr><td>{{ $q->label }}@if($q->field_type === 'select')<div class="muted small">{{ implode(' · ', $q->optionList()) }}</div>@endif</td><td>{{ \App\Models\EventTicketQuestion::TYPES[$q->field_type] ?? $q->field_type }}</td>
                    <td>{{ $q->applies_to === 'attendee' ? 'Each person' : 'Once per booking' }}</td><td>{{ $q->required ? 'Yes' : 'No' }}</td>
                    <td><span class="pill {{ $q->status === 'Active' ? 'p-on' : 'p-off' }}">{{ $q->status }}</span></td>
                    <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-secondary" data-edit-question="{{ json_encode($q->only(['id', 'label', 'field_type', 'options', 'required', 'applies_to', 'status', 'sort_order'])) }}">Edit</button>
                        <form method="POST" action="{{ route('admin.events.tickets.questions.delete', [$evKey, $q->id]) }}" class="d-inline" onsubmit="return confirm('Delete this question?');">@csrf<button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
            @empty
                <tr><td colspan="6" class="muted text-center py-4">No questions. Add things like dietary needs or "How did you hear about us?".</td></tr>
            @endforelse
            </tbody></table>
        </div></div></div>
        <div class="col-lg-5"><div class="et-card"><div class="hd"><h2 id="questionFormTitle">Add a question</h2></div><div class="bd">
            <form method="POST" action="{{ route('admin.events.tickets.questions.store', $evKey) }}" id="questionForm" class="row g-2">
                @csrf<input type="hidden" name="question_id">
                <div class="col-12"><label class="form-label">Question</label><input class="form-control" name="label" required maxlength="255"></div>
                <div class="col-md-6"><label class="form-label">Answer type</label><select class="form-select" name="field_type">@foreach(\App\Models\EventTicketQuestion::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label">Ask</label><select class="form-select" name="applies_to"><option value="booking">Once per booking</option><option value="attendee">For each person</option></select></div>
                <div class="col-12"><label class="form-label">Choices (one per line, for a choice list)</label><textarea class="form-control" name="options" rows="3"></textarea></div>
                <div class="col-md-4"><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="required" value="1" id="qReq"><label class="form-check-label" for="qReq">Required</label></div></div>
                <div class="col-md-4"><select class="form-select" name="status"><option>Active</option><option>Inactive</option></select></div>
                <div class="col-md-4"><input class="form-control" type="number" min="0" name="sort_order" value="0" title="Display order"></div>
                <div class="col-12"><button class="btn btn-maroon">Save question</button> <a href="?tab=questions" class="btn btn-link">Clear</a></div>
            </form>
        </div></div></div>
    </div>
@endif

{{-- ============================================================ BOOKS --}}
@if($tab === 'books' && $canCoordinate)
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="et-card"><div class="hd"><h2>Paper ticket books</h2></div><div class="bd p-0 table-responsive">
                <table class="et"><thead><tr><th>Book</th><th>Tickets</th><th>Issued to</th><th class="text-end">Sold</th><th class="text-end">Unsold</th><th class="text-end">Expected</th><th class="text-end">Received</th><th>Status</th><th></th></tr></thead><tbody>
                @forelse($books as $b)
                    @php $expected = \App\Services\EventTicketService::bookExpected($b); @endphp
                    <tr>
                        <td><strong>{{ $b->label }}</strong></td>
                        <td>{{ $b->ticket_count }} × {{ $b->type->name ?? '—' }}<div class="muted small mono">{{ optional($b->passes()->first())->pass_number }} – {{ optional($b->passes()->reorder('id', 'desc')->first())->pass_number }}</div></td>
                        <td>{{ $b->issued_to ?: '—' }}@if($b->issued_to_mobile)<div class="muted small">{{ $b->issued_to_mobile }}</div>@endif @if($b->issued_at)<div class="muted small">{{ $b->issued_at->format('d M') }}</div>@endif</td>
                        <td class="text-end">{{ $b->sold_count }}</td><td class="text-end">{{ $b->unsold_count }}</td>
                        <td class="text-end">{{ $b->status === 'returned' ? $money($expected) : '—' }}</td>
                        <td class="text-end">{{ $b->status === 'returned' ? $money($b->cash_received) : '—' }}@if($b->status === 'returned' && abs((float) $b->cash_received - $expected) >= 0.01)<div class="small text-danger">{{ (float) $b->cash_received - $expected > 0 ? '+' : '' }}{{ $money((float) $b->cash_received - $expected) }}</div>@endif</td>
                        <td><span class="pill p-{{ $b->status }}">{{ ucfirst($b->status) }}</span></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('admin.events.tickets.books.print', [$evKey, $b->id]) }}"><i class="bi bi-printer"></i></a>
                            @if($b->status !== 'returned')
                            <button class="btn btn-sm btn-outline-primary" data-issue-book="{{ json_encode(['id' => $b->id, 'label' => $b->label, 'issued_to' => $b->issued_to, 'issued_to_mobile' => $b->issued_to_mobile]) }}">{{ $b->issued_to ? 'Reissue' : 'Issue' }}</button>
                            <button class="btn btn-sm btn-maroon" data-return-book="{{ json_encode(['id' => $b->id, 'label' => $b->label, 'price' => (float) ($b->type->price ?? 0), 'passes' => $b->passes->where('status', 'unsold')->map(fn ($p) => ['id' => $p->id, 'n' => $p->pass_number])->values()]) }}">Return</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="muted text-center py-4">No ticket books yet.</td></tr>
                @endforelse
                </tbody></table>
            </div></div>
            <p class="muted small">How it works: create books, print them (each ticket has its own number and QR code), issue each book to a volunteer, then record its return — tick the tickets that were sold and enter the cash handed in. Unsold tickets are cancelled and can't be used at the door. Tickets in an issued book hold their seats until the book comes back.</p>
        </div>
        @if($canManage)
        <div class="col-xl-4"><div class="et-card"><div class="hd"><h2>Create books</h2></div><div class="bd">
            <form method="POST" action="{{ route('admin.events.tickets.books.store', $evKey) }}" class="row g-2">
                @csrf
                <div class="col-12"><label class="form-label">Ticket type</label><select class="form-select" name="ticket_type_id" required>@foreach($types->where('status', 'Active') as $t)<option value="{{ $t->id }}">{{ $t->name }} ({{ $money($t->price) }})</option>@endforeach</select></div>
                @if($sessions->where('status', 'Active')->isNotEmpty())
                <div class="col-12"><label class="form-label">Session</label><select class="form-select" name="session_id" required>@foreach($sessions->where('status', 'Active') as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                @endif
                <div class="col-6"><label class="form-label">Number of books</label><input class="form-control" type="number" name="books" min="1" max="200" value="10" required></div>
                <div class="col-6"><label class="form-label">Tickets per book</label><input class="form-control" type="number" name="per_book" min="1" max="200" value="25" required></div>
                <div class="col-12"><label class="form-label">Book name</label><input class="form-control" name="label" value="Book" maxlength="40"><div class="help">Books are numbered on: Book 1, Book 2…</div></div>
                <div class="col-12"><button class="btn btn-maroon w-100">Create books</button></div>
            </form>
        </div></div></div>
        @endif
    </div>
    <div class="modal fade" id="issueModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="POST" id="issueForm">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Issue <span id="issueLabel"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-2"><div class="col-12"><label class="form-label">Volunteer name</label><input class="form-control" name="issued_to" required maxlength="255"></div><div class="col-12"><label class="form-label">Mobile</label><input class="form-control" name="issued_to_mobile" maxlength="30"></div></div>
        <div class="modal-footer"><button class="btn btn-maroon">Issue book</button></div>
    </form></div></div>
    <div class="modal fade" id="returnModal" tabindex="-1"><div class="modal-dialog modal-lg"><form class="modal-content" method="POST" id="returnForm">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Return <span id="returnLabel"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="d-flex justify-content-between align-items-center mb-2"><strong>Tick the tickets that were sold</strong><span><button type="button" class="btn btn-sm btn-outline-secondary" id="retAll">All sold</button> <button type="button" class="btn btn-sm btn-outline-secondary" id="retNone">None</button></span></div>
            <div id="returnPasses" class="d-flex flex-wrap gap-2 mb-3"></div>
            <div class="row g-2">
                <div class="col-md-4"><label class="form-label">Expected</label><div class="form-control-plaintext fw-bold" id="retExpected"></div></div>
                <div class="col-md-4"><label class="form-label">Cash handed in</label><input class="form-control" type="number" step="0.01" min="0" name="cash_received" id="retCash" required></div>
                <div class="col-md-4"><label class="form-label">Note</label><input class="form-control" name="note" maxlength="500"></div>
            </div>
            <div class="help mt-2">Unticked tickets are cancelled. This can't be undone.</div>
        </div>
        <div class="modal-footer"><button class="btn btn-maroon">Record return</button></div>
    </form></div></div>
@endif

{{-- ============================================================ WAITLIST --}}
@if($tab === 'waitlist' && $canCoordinate)
    <div class="et-card"><div class="hd"><h2>Waitlist</h2><span class="muted small">{{ $settings->sold_out_action === 'waitlist' ? 'Buyers can join when tickets are sold out.' : 'The waitlist is off — turn it on in Settings (when sold out: waitlist).' }}</span></div><div class="bd p-0 table-responsive">
        <table class="et"><thead><tr><th>#</th><th>Name</th><th>Contact</th><th class="text-end">Wants</th><th>Joined</th><th>Status</th><th></th></tr></thead><tbody>
        @forelse($waitlist as $i => $w)
            <tr><td>{{ $i + 1 }}</td><td>{{ $w->name }}</td><td>{{ $w->email }}<div class="muted small">{{ $w->mobile }}</div></td><td class="text-end">{{ $w->quantity }}</td>
                <td>{{ $w->created_at->format('d M, g:i A') }}</td><td><span class="pill p-{{ $w->status }}">{{ ucfirst($w->status) }}</span>@if($w->offered_at)<div class="muted small">offered {{ $w->offered_at->format('d M') }}</div>@endif</td>
                <td class="text-end text-nowrap">
                    @foreach(['offer' => 'Email offer', 'booked' => 'Booked', 'removed' => 'Remove'] as $act => $lbl)
                    <form method="POST" action="{{ route('admin.events.tickets.waitlist', [$evKey, $w->id]) }}" class="d-inline">@csrf<input type="hidden" name="action" value="{{ $act }}"><button class="btn btn-sm {{ $act === 'offer' ? 'btn-maroon' : 'btn-outline-secondary' }}">{{ $lbl }}</button></form>
                    @endforeach
                </td></tr>
        @empty
            <tr><td colspan="7" class="muted text-center py-4">Nobody is waiting.</td></tr>
        @endforelse
        </tbody></table>
    </div></div>
@endif

{{-- ============================================================ CASH --}}
@if($tab === 'cash' && $canCoordinate)
    @php $expectedCash = round((float) $unsettledCash->sum('total_amount'), 2); @endphp
    <div class="row g-3">
        <div class="col-lg-5"><div class="et-card"><div class="hd"><h2>Hand over ticket cash</h2></div><div class="bd">
            <p class="muted">Cash from ticket sales (counter and paper books) not yet handed over. This is separate from the donation till.</p>
            <div class="kpi mb-3"><div class="l">Cash expected</div><div class="v">{{ $money($expectedCash) }}</div><div class="s">{{ $unsettledCash->count() }} cash bookings</div></div>
            <form method="POST" action="{{ route('admin.events.tickets.settle', $evKey) }}" class="row g-2" onsubmit="return confirm('Record this hand-over?');">
                @csrf
                <div class="col-6"><label class="form-label">Cash counted</label><input class="form-control" type="number" step="0.01" min="0" name="counted_cash" value="{{ number_format($expectedCash, 2, '.', '') }}" required></div>
                <div class="col-6"><label class="form-label">Banked</label><input class="form-control" type="number" step="0.01" min="0" name="amount_banked"></div>
                <div class="col-12"><label class="form-label">Note</label><input class="form-control" name="note" maxlength="1000"></div>
                <div class="col-12"><button class="btn btn-maroon w-100" {{ $unsettledCash->isEmpty() ? 'disabled' : '' }}>Record hand-over</button></div>
            </form>
        </div></div></div>
        <div class="col-lg-7"><div class="et-card"><div class="hd"><h2>Past hand-overs</h2></div><div class="bd p-0">
            <table class="et"><thead><tr><th>When</th><th>By</th><th class="text-end">Bookings</th><th class="text-end">Expected</th><th class="text-end">Counted</th><th class="text-end">Difference</th><th class="text-end">Banked</th></tr></thead><tbody>
            @forelse($settlements as $s)
                <tr><td>{{ $s->created_at->format('d M Y, g:i A') }}</td><td>{{ $s->performer->name ?? '—' }}</td><td class="text-end">{{ $s->order_count }}</td><td class="text-end">{{ $money($s->expected_cash) }}</td><td class="text-end">{{ $money($s->counted_cash) }}</td>
                    <td class="text-end {{ abs((float) $s->variance) >= 0.01 ? 'text-danger fw-bold' : '' }}">{{ $money($s->variance) }}</td><td class="text-end">{{ $money($s->amount_banked) }}</td></tr>
                @if($s->note)<tr><td colspan="7" class="muted small pt-0">{{ $s->note }}</td></tr>@endif
            @empty
                <tr><td colspan="7" class="muted text-center py-4">No hand-overs yet.</td></tr>
            @endforelse
            </tbody></table>
        </div></div></div>
    </div>
@endif

{{-- ============================================================ DESIGN --}}
@if($tab === 'design' && $canManage)
    @include('event-tickets.partials.design-tab')
@endif

{{-- ============================================================ SETTINGS --}}
@if($tab === 'settings' && $canManage)
    <form method="POST" action="{{ route('admin.events.tickets.settings', $evKey) }}">
        @csrf
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="et-card"><div class="hd"><h2>Sales</h2></div><div class="bd row g-3">
                    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="enabled" value="1" id="sEnabled" @checked($settings->enabled)><label class="form-check-label fw-bold" for="sEnabled">Tickets on for this event</label></div><div class="help">Adds a "Buy tickets" button to the event page and a Tickets button on the donation counter.</div></div>
                    <div class="col-md-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="online_sales" value="1" id="sOnline" @checked($settings->online_sales)><label class="form-check-label" for="sOnline">Sell online</label></div></div>
                    <div class="col-md-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="counter_sales" value="1" id="sCounter" @checked($settings->counter_sales)><label class="form-check-label" for="sCounter">Sell at the counter</label></div></div>
                    <div class="col-md-6"><label class="form-label">Sales open</label><input class="form-control" type="datetime-local" name="sales_open_at" value="{{ $dt($settings->sales_open_at) }}"><div class="help">Empty = open now</div></div>
                    <div class="col-md-6"><label class="form-label">Sales close</label><input class="form-control" type="datetime-local" name="sales_close_at" value="{{ $dt($settings->sales_close_at) }}"><div class="help">Empty = no closing time</div></div>
                    <div class="col-md-6"><label class="form-label">Total seats for the event</label><input class="form-control" type="number" min="1" name="capacity" value="{{ $settings->capacity }}" placeholder="no limit"><div class="help">A family ticket of 4 uses 4 seats.</div></div>
                    <div class="col-md-6"><label class="form-label">When sold out</label><select class="form-select" name="sold_out_action"><option value="closed" @selected($settings->sold_out_action === 'closed')>Show "Sold out"</option><option value="waitlist" @selected($settings->sold_out_action === 'waitlist')>Let people join a waitlist</option></select></div>
                    <div class="col-md-6"><label class="form-label">Most tickets per online booking</label><input class="form-control" type="number" min="1" max="500" name="max_per_order" value="{{ $settings->max_per_order }}" required></div>
                    <div class="col-md-6"><label class="form-label">Hold seats while paying (minutes)</label><input class="form-control" type="number" min="30" max="1440" name="hold_minutes" value="{{ $settings->hold_minutes }}" required><div class="help">At least 30 (Stripe's minimum).</div></div>
                </div></div>
                @php($stripeAccounts = \App\Services\StripeConfigService::accounts())
                @php($stripeChosen = \App\Services\EventTicketStripe::accountFor($settings))
                <div class="et-card"><div class="hd"><h2>Online payments</h2></div><div class="bd">
                    <label class="form-label">Stripe account for online ticket sales</label>
                    <select class="form-select" name="stripe_account">
                        @foreach($stripeAccounts as $key => $label)
                            @php($ready = (bool) \App\Services\StripeConfigService::secretFor($key))
                            <option value="{{ $key }}" @selected($stripeChosen === $key)>{{ $label }}{{ $ready ? '' : ' (not set up on this server)' }}</option>
                        @endforeach
                    </select>
                    <div class="help">Card payments for this event's tickets are paid into this account (and so into its bank account). Bookings already paid stay with the account they were paid on, so refunds go back through it. Donations always use the main account. Site-wide Stripe mode: {{ \App\Services\StripeConfigService::isLive() ? 'Live' : 'Test' }}.</div>
                    @php($canTestMode = \App\Services\EventTicketAccess::activeRole(auth()->user()) === 'Admin')
                    <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="stripe_test_mode" value="1" id="sTest" @checked($settings->stripe_test_mode) @disabled(!$canTestMode)><label class="form-check-label" for="sTest">Test mode: take ticket payments in the Stripe sandbox</label></div>
                    <div class="help">For trying the whole booking with Stripe's test card before sales go live. Only this event's ticket sales switch; donations stay as they are. Test bookings are marked "Test" and still use seats and ticket numbers, so cancel them before opening sales.@unless($canTestMode) Only a system admin can change this.@endunless</div>
                </div></div>
                <div class="et-card"><div class="hd"><h2>Card fee (online)</h2></div><div class="bd row g-3">
                    <div class="col-12"><select class="form-select" name="fee_mode"><option value="buyer" @selected($settings->fee_mode !== 'absorb')>Buyer pays the card fee</option><option value="absorb" @selected($settings->fee_mode === 'absorb')>Temple absorbs the card fee</option></select></div>
                    <div class="col-md-4"><label class="form-label">Percentage</label><div class="input-group"><input class="form-control" type="number" step="0.01" min="0" max="20" name="fee_percent" value="{{ $settings->fee_percent }}" required><span class="input-group-text">%</span></div></div>
                    <div class="col-md-4"><label class="form-label">Plus fixed</label><div class="input-group"><span class="input-group-text">{{ $sym }}</span><input class="form-control" type="number" step="0.01" min="0" max="50" name="fee_fixed" value="{{ $settings->fee_fixed }}" required></div></div>
                    <div class="col-md-4"><label class="form-label">Shown as</label><input class="form-control" name="fee_label" value="{{ $settings->fee_label }}" maxlength="60" required></div>
                    <div class="col-12 help">Counter card payments: any surcharge is applied by the EFTPOS terminal itself under your bank merchant settings.</div>
                </div></div>
                <div class="et-card"><div class="hd"><h2>Counter</h2></div><div class="bd">
                    <label class="form-label">Payment methods at the ticket counter</label>
                    <div class="d-flex gap-3">@foreach(\App\Models\EventTicketSetting::COUNTER_METHODS as $m)<div class="form-check"><input class="form-check-input" type="checkbox" name="counter_payment_methods[]" value="{{ $m }}" id="cm{{ $loop->index }}" @checked(in_array($m, $settings->counterMethods(), true))><label class="form-check-label" for="cm{{ $loop->index }}">{{ $m === 'EFT Terminal' ? 'Card (EFTPOS terminal)' : $m }}</label></div>@endforeach</div>
                    <div class="help">Uses this event's paired EFTPOS terminals.</div>
                </div></div>
            </div>
            <div class="col-lg-6">
                <div class="et-card"><div class="hd"><h2>Booking form</h2></div><div class="bd row g-3">
                    <div class="col-md-6"><label class="form-label">Attendee names</label><select class="form-select" name="attendee_names"><option value="booking" @selected($settings->attendee_names !== 'each')>Booker's name only</option><option value="each" @selected($settings->attendee_names === 'each')>A name for every person</option></select></div>
                    <div class="col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="require_mobile" value="1" id="sMob" @checked($settings->require_mobile)><label class="form-check-label" for="sMob">Mobile number required</label></div></div>
                    <div class="col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="donation_addon" value="1" id="sDon" @checked($settings->donation_addon)><label class="form-check-label" for="sDon">Offer "add a donation"</label></div></div>
                    <div class="col-md-6"><label class="form-label">Donation heading</label><input class="form-control" name="donation_addon_label" value="{{ $settings->donation_addon_label }}" maxlength="120" placeholder="Add a donation (optional)"></div>
                    <div class="col-md-6"><label class="form-label">Donation link (when the add-on is off)</label><input class="form-control" name="donation_link" value="{{ $settings->donation_link }}" maxlength="500" placeholder="/events/kumbabishekam-2027"><div class="help">Shows a "Donate" button on the ticket page that opens this page. A site path or an https:// address.</div></div>
                    <div class="col-12 help">A donation added to a ticket booking is recorded as a normal donation for this event, with its own donation receipt.</div>
                    <div class="col-12"><label class="form-label">Refund policy (shown at checkout and on tickets)</label><textarea class="form-control" name="refund_policy" rows="5" maxlength="3000">{{ $settings->refund_policy }}</textarea></div>
                    <div class="col-12"><label class="form-label">Terms and conditions (buyer must accept; empty = none)</label><textarea class="form-control" name="terms" rows="4" maxlength="6000">{{ $settings->terms }}</textarea></div>
                </div></div>
                <div class="et-card"><div class="hd"><h2>Tickets and email</h2></div><div class="bd row g-3">
                    <div class="col-12"><label class="form-label">Message in the confirmation email</label><textarea class="form-control" name="confirmation_message" rows="3" maxlength="3000" placeholder="Parking, dress code, what to bring…">{{ $settings->confirmation_message }}</textarea></div>
                    <div class="col-md-6"><label class="form-label">Ticket design</label><div><a class="btn btn-outline-secondary btn-sm" href="?tab=design"><i class="bi bi-palette"></i> Open ticket design</a></div><div class="help">Template, colours, logo, background and the note printed on each ticket.</div></div>
                    <div class="col-md-6"><label class="form-label">Booking reference prefix</label><input class="form-control text-uppercase" name="reference_prefix" value="{{ $settings->reference_prefix }}" maxlength="8" placeholder="{{ $settings->prefix() }}"></div>
                    @php($isSysAdmin = \App\Services\EventTicketAccess::activeRole(auth()->user()) === 'Admin')
                    @php($gst = \App\Mail\EventTicketsMail::gstRegistered())
                    <div class="col-md-6">
                        <label class="form-label">Invoice</label>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="gst_registered" value="1" id="sGst" @checked($gst) @disabled(!$isSysAdmin)><label class="form-check-label" for="sGst">Registered for GST (send a tax invoice)</label></div>
                        <div class="help">Applies to every event. On: a "Tax invoice" showing the GST in the price. Off: an "Invoice" stating no GST is charged.@unless($isSysAdmin) Only a system admin can change this.@endunless</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Wallet passes</label>
                        <div class="small">Apple Wallet: <strong class="{{ \App\Services\EventTicketWallet::appleReady() ? 'text-success' : 'text-muted' }}">{{ \App\Services\EventTicketWallet::appleReady() ? 'on' : 'not set up' }}</strong></div>
                        <div class="small">Google Wallet: <strong class="{{ \App\Services\EventTicketWallet::googleReady() ? 'text-success' : 'text-muted' }}">{{ \App\Services\EventTicketWallet::googleReady() ? 'on' : 'not set up' }}</strong></div>
                        <div class="help">The "Add to wallet" buttons appear in the email and on the buyer's ticket page once the keys are on the server.</div>
                    </div>
                    <div class="col-12 help">Seating: general entry, limited by seat counts. A seat/table map can be added later without changing existing bookings.</div>
                </div></div>
            </div>
        </div>
        <div class="text-end mb-4"><button class="btn btn-maroon btn-lg px-4">Save settings</button></div>
    </form>
@endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    function tableFilter(searchId, tableId, extra) {
        const input = document.getElementById(searchId);
        if (!input) { return; }
        const rows = document.querySelectorAll('#' + tableId + ' tbody tr[data-search]');
        const run = function () {
            const q = input.value.trim().toLowerCase();
            rows.forEach(function (r) { r.style.display = (!q || r.dataset.search.indexOf(q) !== -1) && (!extra || extra(r)) ? '' : 'none'; });
        };
        input.addEventListener('input', run);
        return run;
    }
    const st = document.getElementById('orderStatus'), ch = document.getElementById('orderChannel');
    const runOrders = tableFilter('orderSearch', 'orderTable', function (r) { return (!st.value || r.dataset.status === st.value) && (!ch.value || r.dataset.channel === ch.value); });
    if (st) { st.addEventListener('change', runOrders); ch.addEventListener('change', runOrders); }
    const attIn = document.getElementById('attIn');
    const runAtt = tableFilter('attSearch', 'attTable', function (r) { return !attIn.value || r.dataset.in === attIn.value; });
    if (attIn) { attIn.addEventListener('change', runAtt); }

    function fill(form, data) {
        Object.keys(data).forEach(function (k) {
            const val = data[k];
            if (Array.isArray(val)) {
                form.querySelectorAll('[name="' + k + '[]"]').forEach(function (cb) { cb.checked = val.map(String).indexOf(cb.value) !== -1; });
                return;
            }
            const el = form.querySelector('[name="' + k + '"]');
            if (!el) { return; }
            if (el.type === 'checkbox') { el.checked = !!val && val !== '0'; } else { el.value = val == null ? '' : val; }
        });
    }

    const typeForm = document.getElementById('typeForm');
    document.querySelectorAll('[data-edit-type]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const d = JSON.parse(btn.dataset.editType || '{}');
            typeForm.reset();
            typeForm.action = d.id ? typeForm.dataset.update + '/' + d.id : typeForm.dataset.store;
            document.getElementById('typeModalTitle').textContent = d.id ? 'Edit ' + d.name : 'Add ticket type';
            if (!d.color) { d.color = '#6B0F1A'; }
            fill(typeForm, d);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('typeModal')).show();
        });
    });
    [['data-edit-session', 'sessionForm', 'session_id', 'sessionFormTitle', 'Edit session'], ['data-edit-promo', 'promoForm', 'promo_id', 'promoFormTitle', 'Edit promo code'], ['data-edit-question', 'questionForm', 'question_id', 'questionFormTitle', 'Edit question']].forEach(function (cfg) {
        document.querySelectorAll('[' + cfg[0] + ']').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const d = JSON.parse(btn.getAttribute(cfg[0]));
                const form = document.getElementById(cfg[1]);
                form.reset();
                d[cfg[2]] = d.id;
                fill(form, d);
                document.getElementById(cfg[3]).textContent = cfg[4];
                form.scrollIntoView({ behavior: 'smooth' });
            });
        });
    });

    const base = @json(url('/admin/events/' . $evKey . '/tickets/books'));
    document.querySelectorAll('[data-issue-book]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const d = JSON.parse(btn.dataset.issueBook);
            const f = document.getElementById('issueForm');
            f.action = base + '/' + d.id + '/issue';
            document.getElementById('issueLabel').textContent = d.label;
            f.issued_to.value = d.issued_to || '';
            f.issued_to_mobile.value = d.issued_to_mobile || '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('issueModal')).show();
        });
    });
    const sym = @json($sym);
    document.querySelectorAll('[data-return-book]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const d = JSON.parse(btn.dataset.returnBook);
            const f = document.getElementById('returnForm');
            f.action = base + '/' + d.id + '/return';
            document.getElementById('returnLabel').textContent = d.label;
            const wrap = document.getElementById('returnPasses');
            wrap.innerHTML = d.passes.map(function (p) {
                return '<label class="border rounded px-2 py-1 mono small"><input type="checkbox" class="form-check-input me-1 ret-cb" name="sold[]" value="' + p.id + '" checked>' + p.n + '</label>';
            }).join('');
            const recalc = function () {
                const n = wrap.querySelectorAll('.ret-cb:checked').length;
                document.getElementById('retExpected').textContent = n + ' sold · ' + sym + (n * d.price).toFixed(2);
                document.getElementById('retCash').value = (n * d.price).toFixed(2);
            };
            wrap.onchange = recalc;
            document.getElementById('retAll').onclick = function () { wrap.querySelectorAll('.ret-cb').forEach(function (c) { c.checked = true; }); recalc(); };
            document.getElementById('retNone').onclick = function () { wrap.querySelectorAll('.ret-cb').forEach(function (c) { c.checked = false; }); recalc(); };
            recalc();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('returnModal')).show();
        });
    });
})();
</script>
@endpush
