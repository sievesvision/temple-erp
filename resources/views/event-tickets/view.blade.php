@php
    $currency = $temple['currency'] ?? 'AUD';
    $sym = $currency === 'AUD' ? '$' : $currency . ' ';
    $when = $order->session ? $order->session->displayName()
        : (!$event->date_tbc && $event->event_date ? date('l j F Y', strtotime($event->event_date)) . ($event->start_time ? ' · ' . date('g:i A', strtotime($event->start_time)) : '') : null);
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('event-tickets.partials.public-head')
    <title>Booking {{ $order->reference }} · {{ $event->event_name }}</title>
    <style>
        .tk { border:2px solid var(--primary); border-radius:14px; overflow:hidden; background:#fff; margin-bottom:1rem; }
        .tk-head { background:var(--primary); color:#fff; padding:.7rem 1rem; display:flex; justify-content:space-between; gap:.5rem; font-weight:700; }
        .tk-body { display:flex; gap:1rem; padding:1rem; align-items:center; flex-wrap:wrap; }
        .tk-body img { width:170px; height:170px; }
        .tk-lbl { font-size:.7rem; color:var(--muted); text-transform:uppercase; letter-spacing:.08em; }
        .tk-val { font-weight:700; margin-bottom:.4rem; }
        .mono { font-family:ui-monospace,Menlo,Consolas,monospace; }
        .tk.checked { opacity:.6; }
        @media print { .no-print { display:none !important; } body { background:#fff; } .tk { page-break-inside:avoid; } }
    </style>
</head>
<body>
<div class="hero no-print">
    <div class="container" style="max-width:860px;">
        <a class="back" href="{{ route('events.show', $event->slug) }}"><i class="bi bi-arrow-left"></i> {{ $event->event_name }}</a>
        <div class="kicker mt-3">Booking {{ $order->reference }}</div>
        <h1>{{ $event->event_name }}</h1>
        <div class="meta">@if($when)<i class="bi bi-calendar-event"></i>{{ $when }}@endif @if($event->location)&nbsp; <i class="bi bi-geo-alt"></i>{{ $event->location }}@endif</div>
    </div>
</div>
<div class="container py-4" style="max-width:860px;">
    @if(session('success'))<div class="notice n-ok no-print"><i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}</div>@endif
    @if($order->status === 'Held')
        <div class="notice n-info"><i class="bi bi-hourglass-split me-1"></i> We are waiting for your payment to be confirmed. Refresh this page in a minute. If you closed the payment page, <a href="{{ route('event-tickets.show', $event->slug) }}">start again</a>.</div>
    @elseif(in_array($order->status, ['Expired', 'Cancelled'], true))
        <div class="notice n-err">This booking was not completed (no payment was taken). <a href="{{ route('event-tickets.show', $event->slug) }}">Book again</a>.</div>
    @elseif($order->status === 'Refunded')
        <div class="notice n-err">This booking was refunded and its tickets are no longer valid.</div>
    @endif

    @if($order->status === 'Paid')
        <div class="d-flex gap-2 flex-wrap mb-3 no-print">
            <a class="btn-main" href="{{ route('event-tickets.pdf', ['reference' => $order->reference, 'token' => $token]) }}"><i class="bi bi-download"></i> Download PDF</a>
            <button class="btn-ghost" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
        </div>
        <p class="small-muted no-print">Each person has their own QR code. Show it at the door on your phone or printed.</p>
        @foreach($order->passes->where('status', 'valid') as $pass)
            @foreach($pass->attendees as $a)
            <div class="tk {{ $a->checked_in_at ? 'checked' : '' }}">
                <div class="tk-head"><span>{{ $pass->type->name ?? 'Ticket' }}@if($pass->seats > 1) · {{ $a->seat_label ?: 'Seat ' . $a->seat_no }}@endif</span><span class="mono">{{ $pass->pass_number }}</span></div>
                <div class="tk-body">
                    <img src="{{ \App\Services\EventTicketQr::dataUri($a->token, 6) }}" alt="QR code">
                    <div>
                        <div class="tk-lbl">Name</div><div class="tk-val">{{ $a->attendee_name ?: ($order->customer_name ?: 'Guest') }}</div>
                        @if($pass->seats > 1)<div class="tk-lbl">Person</div><div class="tk-val">{{ $a->seat_no }} of {{ $pass->seats }}</div>@endif
                        @if($pass->seats === 0)<div class="tk-lbl">Add-on</div><div class="tk-val">Not an entry ticket — show this QR to collect</div>@endif
                        <div class="tk-lbl">Booking</div><div class="tk-val mono">{{ $order->reference }}</div>
                        @if($a->checked_in_at)<div class="tk-val" style="color:#166534;"><i class="bi bi-check-circle-fill"></i> Checked in {{ $a->checked_in_at->format('g:i A') }}</div>@endif
                        @if($settings->ticket_note)<div class="small-muted">{{ $settings->ticket_note }}</div>@endif
                    </div>
                </div>
            </div>
            @endforeach
        @endforeach
    @endif

    <div class="card-x no-print">
        <h2 style="font-size:1.15rem;">Booking summary</h2>
        @foreach($order->items as $item)<div class="d-flex justify-content-between"><span>{{ $item->quantity }} × {{ $item->ticket_name }}</span><span>{{ $sym }}{{ number_format($item->line_total, 2) }}</span></div>@endforeach
        @if($order->discount_amount > 0)<div class="d-flex justify-content-between"><span>Discount {{ $order->promo_code }}</span><span>− {{ $sym }}{{ number_format($order->discount_amount, 2) }}</span></div>@endif
        @if($order->donation_amount > 0)<div class="d-flex justify-content-between"><span>Donation</span><span>{{ $sym }}{{ number_format($order->donation_amount, 2) }}</span></div>@endif
        @if($order->fee_amount > 0)<div class="d-flex justify-content-between"><span>{{ $settings->fee_label }}</span><span>{{ $sym }}{{ number_format($order->fee_amount, 2) }}</span></div>@endif
        <div class="d-flex justify-content-between fw-bold border-top mt-2 pt-2"><span>Total</span><span>{{ $sym }}{{ number_format($order->total_amount, 2) }}</span></div>
        <div class="small-muted mt-2">Booked by {{ $order->customer_name }} · {{ $order->email }}</div>
        @if($settings->refund_policy)<div class="small-muted mt-2" style="white-space:pre-line;"><strong>Refunds:</strong> {{ trim($settings->refund_policy) }}</div>@endif
    </div>
</div>
</body>
</html>
