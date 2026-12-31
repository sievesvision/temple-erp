<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Door list · {{ $event->event_name }}</title>
<style>
    body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; margin: 12mm; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border-bottom: 1px solid #ccc; padding: 4px 6px; text-align: left; }
    th { background: #f3f4f6; }
    .box { width: 14px; height: 14px; border: 1.5px solid #000; display: inline-block; }
    .mono { font-family: 'Courier New', monospace; }
    @media print { button { display: none; } }
</style>
</head>
<body>
<button onclick="window.print()" style="float:right;padding:6px 14px;">Print</button>
<h1>{{ $event->event_name }} — door list</h1>
<div>{{ $attendees->count() }} people · printed {{ now()->format('d M Y, g:i A') }}</div>
<table>
    <thead><tr><th></th><th>Booked by</th><th>Attendee</th><th>Ticket</th><th>Type / seat</th><th>Booking</th><th>Session</th></tr></thead>
    <tbody>
    @foreach($attendees as $a)
        <tr>
            <td>@if($a->checked_in_at)✔@else<span class="box"></span>@endif</td>
            <td>{{ $a->pass->order->customer_name ?? '' }}</td>
            <td>{{ $a->attendee_name }}</td>
            <td class="mono">{{ $a->pass->pass_number }}</td>
            <td>{{ $a->pass->type->name ?? '' }}{{ $a->pass->seats > 1 ? ' · ' . ($a->seat_label ?: $a->seat_no) : '' }}</td>
            <td class="mono">{{ $a->pass->order->reference ?? '' }}</td>
            <td>{{ $a->pass->session->name ?? '' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
