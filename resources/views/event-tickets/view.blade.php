@php
    $currency = $temple['currency'] ?? 'AUD';
    $sym = $currency === 'AUD' ? '$' : $currency . ' ';
    $when = $order->session ? $order->session->displayName()
        : (!$event->date_tbc && $event->event_date ? date('l j F Y', strtotime($event->event_date)) . ($event->start_time ? ' · ' . date('g:i A', strtotime($event->start_time)) : '') : null);
    $design = \App\Services\EventTicketDesign::for($settings, $event);
    $logo = \App\Services\EventTicketDesign::logoSrc($design, $temple);
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('event-tickets.partials.public-head')
    <title>Booking {{ $order->reference }} · {{ $event->event_name }}</title>
    <style>
        @media print { .no-print { display:none !important; } body { background:#fff; --etk-page:#fff; } }
        .btn-wallet { display:inline-flex; align-items:center; gap:8px; background:#000; color:#fff; border-radius:10px; padding:5px 14px; text-decoration:none; font-weight:700; line-height:1.1; }
        .btn-wallet:hover { color:#fff; background:#222; }
        .btn-wallet i { font-size:1.3rem; }
        .btn-wallet small { display:block; font-size:.68rem; font-weight:500; opacity:.85; }
    </style>
    @include('event-tickets.partials.ticket-card-styles', ['d' => $design, 'medium' => 'screen'])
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
    @if(session('error'))<div class="notice n-err no-print"><i class="bi bi-exclamation-circle-fill me-1"></i> {{ session('error') }}</div>@endif
    @if($order->status === 'Held')
        <div class="notice n-info"><i class="bi bi-hourglass-split me-1"></i> We are waiting for your payment to be confirmed. Refresh this page in a minute. If you closed the payment page, <a href="{{ route('event-tickets.show', $event->slug) }}">start again</a>.</div>
    @elseif(in_array($order->status, ['Expired', 'Cancelled'], true))
        <div class="notice n-err">This booking was not completed (no payment was taken). <a href="{{ route('event-tickets.show', $event->slug) }}">Book again</a>.</div>
    @elseif($order->status === 'Refunded')
        <div class="notice n-err">This booking was refunded and its tickets are no longer valid.</div>
    @endif

    @if($order->status === 'Paid')
        <div class="d-flex gap-2 flex-wrap mb-3 no-print">
            @php $links = \App\Mail\EventTicketsMail::viewData($order); @endphp
            <a class="btn-main" href="{{ route('event-tickets.pdf', ['reference' => $order->reference, 'token' => $token]) }}"><i class="bi bi-download"></i> Download PDF</a>
            @if($links['invoiceUrl'])<a class="btn-ghost" href="{{ $links['invoiceUrl'] }}"><i class="bi bi-receipt"></i> {{ $links['invoice']['title'] }}</a>@endif
            @if($links['calendar'])<a class="btn-ghost" href="{{ $links['calendar']['apple'] }}"><i class="bi bi-calendar-plus"></i> Add to calendar</a>@endif
            <button class="btn-ghost" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
            @if($links['appleWalletUrl'])<a class="btn-wallet" href="{{ $links['appleWalletUrl'] }}"><i class="bi bi-apple"></i> <span><small>Add to</small>Apple Wallet</span></a>@endif
            @if($links['googleWalletUrl'])<a class="btn-wallet" href="{{ $links['googleWalletUrl'] }}"><i class="bi bi-google"></i> <span><small>Add to</small>Google Wallet</span></a>@endif
        </div>
        <p class="small-muted no-print">Each person has their own QR code. Show it at the door on your phone or printed.</p>
        @foreach(\App\Services\EventTicketDesign::ticketsForOrder($order) as $t)
            @include('event-tickets.partials.ticket-card', ['d' => $design, 't' => $t, 'logo' => $logo, 'medium' => 'screen'])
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
