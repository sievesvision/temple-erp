@php
    $when = $order->session ? $order->session->displayName()
        : (!$event->date_tbc && $event->event_date ? date('D j M Y', strtotime($event->event_date)) . ($event->start_time ? ', ' . date('g:i A', strtotime($event->start_time)) : '') : '');
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Tickets {{ $order->reference }}</title>
<style>
    @page { size: 80mm auto; margin: 3mm; }
    body { font-family: Arial, Helvetica, sans-serif; margin: 0; color: #000; }
    .bar { padding: 10px; text-align: center; background: #f3f4f6; font-family: system-ui, sans-serif; }
    .bar button { font-size: 16px; padding: 8px 18px; margin: 0 4px; }
    .tk { width: 72mm; margin: 0 auto; padding: 3mm 0 4mm; border-bottom: 1px dashed #000; text-align: center; page-break-after: always; }
    .tk:last-child { page-break-after: auto; }
    .ev { font-weight: bold; font-size: 15px; }
    .sm { font-size: 11px; }
    .ty { font-weight: bold; font-size: 14px; margin-top: 4px; }
    .nm { font-size: 13px; }
    .mono { font-family: 'Courier New', monospace; font-weight: bold; }
    img { width: 44mm; height: 44mm; }
    @media print { .bar { display: none; } }
</style>
</head>
<body>
<div class="bar"><button onclick="window.print()">Print</button> <button onclick="window.close()">Close</button></div>
@if($order->status !== 'Paid')
    <p style="text-align:center;font-family:sans-serif;">This booking is {{ strtolower($order->status) }} — no tickets to print.</p>
@endif
@foreach($order->passes->where('status', 'valid') as $pass)
    @foreach($pass->attendees as $a)
    <div class="tk">
        <div class="sm">{{ $temple['name'] ?? '' }}</div>
        <div class="ev">{{ $event->event_name }}</div>
        @if($when)<div class="sm">{{ $when }}</div>@endif
        @if($event->location)<div class="sm">{{ $event->location }}</div>@endif
        <div class="ty">{{ $pass->type->name ?? 'Ticket' }}@if($pass->seats > 1) · {{ $a->seat_label ?: 'Seat ' . $a->seat_no }} ({{ $a->seat_no }}/{{ $pass->seats }})@endif @if($pass->seats === 0)· add-on, not entry @endif</div>
        @if($a->attendee_name)<div class="nm">{{ $a->attendee_name }}</div>@endif
        <img src="{{ \App\Services\EventTicketQr::dataUri($a->token, 5) }}" alt="">
        <div class="mono">{{ $pass->pass_number }}</div>
        <div class="sm">Booking {{ $order->reference }} · {{ $sym }}{{ number_format($pass->order_item_id ? optional($order->items->firstWhere('id', $pass->order_item_id))->unit_price : 0, 2) }}</div>
        @if($settings->ticket_note)<div class="sm">{{ $settings->ticket_note }}</div>@endif
        <div class="sm">One person per QR code. Not a tax receipt.</div>
    </div>
    @endforeach
@endforeach
@if(request('auto'))<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>@endif
</body>
</html>
