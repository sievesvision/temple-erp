{{-- Ticket POS → Design: the sample ticket shown in the preview frame. --}}
@php
    $logo = \App\Services\EventTicketDesign::logoSrc($design, $temple);
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    body { margin: 0; padding: 22px 18px; background: #F6F4F1; font-family: 'Inter', system-ui, sans-serif; }
@if($medium === 'thermal')
    .paper { width: 80mm; margin: 0 auto; background: #fff; padding: 2mm 0; box-shadow: 0 6px 18px rgba(15,23,42,.12); color: #000; font-family: Arial, Helvetica, sans-serif; }
    @include('event-tickets.partials.ticket-thermal-styles')
@endif
</style>
@if($medium !== 'thermal')
@include('event-tickets.partials.ticket-card-styles', ['d' => $design, 'medium' => 'screen'])
@endif
</head>
<body>
@if($medium === 'thermal')
    <div class="paper">@include('event-tickets.partials.ticket-thermal', ['d' => $design, 't' => $ticket, 'logo' => $logo])</div>
@else
    @include('event-tickets.partials.ticket-card', ['d' => $design, 't' => $ticket, 'logo' => $logo, 'medium' => 'screen'])
@endif
</body>
</html>
