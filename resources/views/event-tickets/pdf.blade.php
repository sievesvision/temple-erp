@php
    $color = $settings->ticket_color ?: ($event->theme_primary_color ?: '#7a1f1f');
    $when = $order->session ? $order->session->displayName()
        : (!$event->date_tbc && $event->event_date ? date('D j M Y', strtotime($event->event_date)) . ($event->start_time ? ', ' . date('g:i A', strtotime($event->start_time)) : '') : 'Date to be confirmed');
    $attendees = $order->passes->where('status', 'valid')->flatMap(fn ($p) => $p->attendees->map(fn ($a) => [$p, $a]));
@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; color: #25231f; font-size: 11px; }
    .ticket { border: 2px solid {{ $color }}; border-radius: 10px; margin-bottom: 18px; page-break-inside: avoid; }
    .head { background: {{ $color }}; color: #fff; padding: 10px 14px; border-radius: 7px 7px 0 0; }
    .head .ev { font-size: 15px; font-weight: bold; }
    .head .sub { font-size: 10px; opacity: .9; margin-top: 2px; }
    table.body { width: 100%; border-collapse: collapse; }
    table.body td { vertical-align: top; padding: 12px 14px; }
    .lbl { color: #716c64; font-size: 8.5px; text-transform: uppercase; letter-spacing: 1px; }
    .val { font-size: 13px; font-weight: bold; margin-bottom: 8px; }
    .mono { font-family: DejaVu Sans Mono, monospace; }
    .note { color: #716c64; font-size: 9px; }
</style>
</head>
<body>
@foreach($attendees as $i => [$pass, $attendee])
    <div class="ticket">
        <div class="head">
            <div class="ev">{{ $event->event_name }}</div>
            <div class="sub">{{ $when }}@if($event->location) · {{ $event->location }}@endif</div>
        </div>
        <table class="body"><tr>
            <td style="width:68%;">
                <div class="lbl">Ticket</div>
                <div class="val">{{ $pass->type->name ?? 'Ticket' }}@if($pass->seats > 1) — {{ $attendee->seat_label ?: 'Seat ' . $attendee->seat_no }} ({{ $attendee->seat_no }} of {{ $pass->seats }})@endif @if($pass->seats === 0)— add-on, not an entry ticket @endif</div>
                <div class="lbl">Name</div>
                <div class="val">{{ $attendee->attendee_name ?: ($order->customer_name ?: 'Guest') }}</div>
                <div class="lbl">Ticket number · Booking</div>
                <div class="val mono">{{ $pass->pass_number }} · {{ $order->reference }}</div>
                @if($settings->ticket_note)<div class="note">{{ $settings->ticket_note }}</div>@endif
                <div class="note" style="margin-top:6px;">{{ $temple['name'] ?? '' }} · One person per QR code · Ticket purchases are not tax-deductible.</div>
            </td>
            <td style="width:32%; text-align:center;">
                <img src="{{ \App\Services\EventTicketQr::dataUri($attendee->token, 5) }}" style="width:150px;height:150px;">
                <div class="note mono">{{ strtoupper(substr($attendee->token, 0, 8)) }}</div>
            </td>
        </tr></table>
    </div>
@endforeach
</body>
</html>
