@php
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
    $when = $book->session ? $book->session->displayName()
        : (!$event->date_tbc && $event->event_date ? date('D j M Y', strtotime($event->event_date)) . ($event->start_time ? ', ' . date('g:i A', strtotime($event->start_time)) : '') : '');
    $color = $settings->ticket_color ?: ($event->theme_primary_color ?: '#6B0F1A');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $book->label }} · {{ $event->event_name }}</title>
<style>
    @page { size: A4; margin: 10mm; }
    body { font-family: Arial, Helvetica, sans-serif; margin: 0; color: #111; }
    .bar { padding: 10px; text-align: center; background: #f3f4f6; }
    .bar button { font-size: 15px; padding: 7px 16px; }
    .cover { border: 2px solid {{ $color }}; border-radius: 8px; padding: 10mm; margin: 6mm 0; page-break-after: always; }
    .cover h1 { margin: 0 0 4mm; color: {{ $color }}; }
    .cover td { padding: 2mm 4mm 2mm 0; }
    .row { display: flex; border: 1.5px solid {{ $color }}; border-radius: 6px; margin-bottom: 4mm; page-break-inside: avoid; height: 48mm; }
    .stub { width: 50mm; border-right: 2px dashed #999; padding: 3mm; font-size: 10px; }
    .stub .line { border-bottom: 1px solid #bbb; height: 6mm; margin-bottom: 1mm; }
    .main { flex: 1; display: flex; padding: 3mm 4mm; gap: 4mm; align-items: center; }
    .main .info { flex: 1; }
    .ev { font-weight: bold; font-size: 15px; color: {{ $color }}; }
    .num { font-family: 'Courier New', monospace; font-weight: bold; font-size: 14px; }
    .sm { font-size: 10px; color: #444; }
    .main img { width: 38mm; height: 38mm; }
    @media print { .bar { display: none; } }
</style>
</head>
<body>
<div class="bar"><button onclick="window.print()">Print this book</button></div>
<div class="cover">
    <h1>{{ $event->event_name }} — {{ $book->label }}</h1>
    <table>
        <tr><td>Tickets</td><td><strong>{{ $book->ticket_count }} × {{ $book->type->name ?? '' }}</strong> ({{ $sym }}{{ number_format($book->type->price ?? 0, 2) }} each)</td></tr>
        <tr><td>Numbers</td><td class="num">{{ $book->passes->first()->pass_number ?? '' }} – {{ $book->passes->last()->pass_number ?? '' }}</td></tr>
        <tr><td>Issued to</td><td>{{ $book->issued_to ?: '____________________________' }}</td></tr>
        <tr><td>Mobile</td><td>{{ $book->issued_to_mobile ?: '____________________________' }}</td></tr>
        <tr><td>Return by</td><td>____________________________</td></tr>
    </table>
    <p class="sm">Write the buyer's name on each stub. Bring this book back with the cash and any unsold tickets. Unsold tickets are cancelled when the book is returned.</p>
</div>
@foreach($book->passes as $pass)
<div class="row">
    <div class="stub">
        <div class="num">{{ $pass->pass_number }}</div>
        <div class="sm">{{ $book->type->name ?? '' }} · {{ $sym }}{{ number_format($book->type->price ?? 0, 2) }}</div>
        <div class="sm" style="margin-top:2mm;">Name</div><div class="line"></div>
        <div class="sm">Phone</div><div class="line"></div>
        <div class="sm">Paid ☐ Cash ☐ Other</div>
    </div>
    <div class="main">
        <div class="info">
            <div class="sm">{{ $temple['name'] ?? '' }}</div>
            <div class="ev">{{ $event->event_name }}</div>
            @if($when)<div class="sm">{{ $when }}</div>@endif
            @if($event->location)<div class="sm">{{ $event->location }}</div>@endif
            <div style="margin-top:2mm;font-weight:bold;">{{ $book->type->name ?? 'Ticket' }}@if($pass->seats > 1) — admits {{ $pass->seats }}@endif</div>
            <div>{{ $sym }}{{ number_format($book->type->price ?? 0, 2) }}</div>
            <div class="num" style="margin-top:2mm;">{{ $pass->pass_number }}</div>
            @if($settings->ticket_note)<div class="sm">{{ $settings->ticket_note }}</div>@endif
            <div class="sm">Present this ticket at the door. Not a tax receipt.</div>
        </div>
        <img src="{{ \App\Services\EventTicketQr::dataUri($pass->token, 5) }}" alt="">
    </div>
</div>
@endforeach
</body>
</html>
