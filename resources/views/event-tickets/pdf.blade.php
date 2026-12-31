@php
    $design = \App\Services\EventTicketDesign::for($settings, $event);
    $logo = \App\Services\EventTicketDesign::logoSrc($design, $temple);
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
    $tickets = $tickets ?? \App\Services\EventTicketDesign::ticketsForOrder($order);
@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 26px 30px; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #1A1A1A; font-size: 11px; margin: 0; }
    .cut { border-top: 1px dashed #B8B2A8; margin: 0 0 16px; height: 0; }
</style>
@include('event-tickets.partials.ticket-card-styles', ['d' => $design, 'medium' => 'pdf'])
</head>
<body>
@foreach($tickets as $i => $t)
    @include('event-tickets.partials.ticket-card', ['d' => $design, 't' => $t, 'logo' => $logo, 'medium' => 'pdf'])
@endforeach
</body>
</html>
