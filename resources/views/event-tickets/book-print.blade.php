@php
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
    $when = $book->session ? $book->session->displayName()
        : (!$event->date_tbc && $event->event_date ? date('D j M Y', strtotime($event->event_date)) . ($event->start_time ? ', ' . date('g:i A', strtotime($event->start_time)) : '') : '');
    $design = \App\Services\EventTicketDesign::for($settings, $event);
    $logo = \App\Services\EventTicketDesign::logoSrc($design, $temple);
    $color = $design['accent'];
    $tickets = collect(\App\Services\EventTicketDesign::ticketsForBook($book))->keyBy('number');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $book->label }} · {{ $event->event_name }}</title>
<style>
    body { font-family: Arial, Helvetica, sans-serif; color: #111; }
    .bar { padding: 10px; text-align: center; background: #f3f4f6; border-bottom: 1px solid #E5E7EB; }
    .bar button { font-size: 15px; padding: 7px 16px; }
    .bar .sm { margin-left: 8px; }
    .tks-page.cover { padding: 18mm 16mm; }
    .cover .box { border: 2px solid {{ $color }}; border-radius: 8px; padding: 10mm; }
    .cover h1 { margin: 0 0 4mm; color: {{ $color }}; }
    .cover td { padding: 2mm 4mm 2mm 0; }
    .num { font-family: 'Courier New', monospace; font-weight: bold; font-size: 14px; }
    .sm { font-size: 10px; color: #444; }
    @media print { .bar { display: none; } }
</style>
@include('event-tickets.partials.ticket-card-styles', ['d' => $design, 'medium' => 'screen'])
@include('event-tickets.partials.ticket-sheet-styles', ['d' => $design])
</head>
<body>
<div class="bar"><button onclick="window.print()">Print this book</button></div>
<div class="tks-page cover"><div class="box">
    <h1>{{ $event->event_name }} — {{ $book->label }}</h1>
    <table>
        <tr><td>Tickets</td><td><strong>{{ $book->ticket_count }} × {{ $book->type->name ?? '' }}</strong> ({{ $sym }}{{ number_format($book->type->price ?? 0, 2) }} each)</td></tr>
        <tr><td>Numbers</td><td class="num">{{ $book->passes->first()->pass_number ?? '' }} – {{ $book->passes->last()->pass_number ?? '' }}</td></tr>
        <tr><td>Issued to</td><td>{{ $book->issued_to ?: '____________________________' }}</td></tr>
        <tr><td>Mobile</td><td>{{ $book->issued_to_mobile ?: '____________________________' }}</td></tr>
        <tr><td>Return by</td><td>____________________________</td></tr>
    </table>
    <p class="sm">Four tickets to a page. Cut along the dashed lines, then staple the counterfoils at the left edge to make the book.</p>
    <p class="sm">When you sell a ticket, write the buyer's name on the counterfoil and on the ticket, then tear the ticket off along the dashed line. The buyer shows the ticket's QR code at the door. Bring this book back with the cash and any unsold tickets. Unsold tickets are cancelled when the book is returned.</p>
</div></div>
@include('event-tickets.partials.ticket-sheet', ['tickets' => $book->passes->map(fn ($p) => $tickets[$p->pass_number])->all(), 'book' => $book])
</body>
</html>
