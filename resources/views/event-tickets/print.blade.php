@php
    $design = \App\Services\EventTicketDesign::for($settings, $event);
    $logo = \App\Services\EventTicketDesign::logoSrc($design, $temple);
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
    $format = in_array(request('format'), array_keys(\App\Services\EventTicketDesign::PRINT_FORMATS), true) ? request('format') : $design['counter_print'];
    $tickets = $order->status === 'Paid' ? \App\Services\EventTicketDesign::ticketsForOrder($order) : [];
    $title = $design['title'] !== '' ? $design['title'] : $event->event_name;
    $switch = fn ($f) => request()->fullUrlWithQuery(['format' => $f, 'auto' => null]);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tickets {{ $order->reference }}</title>
<style>
    body { margin: 0; color: #000; font-family: Arial, Helvetica, sans-serif; }
    .bar { padding: 10px; text-align: center; background: #F3F4F6; font-family: system-ui, sans-serif; border-bottom: 1px solid #E5E7EB; }
    .bar button, .bar a { font-size: 15px; padding: 8px 16px; margin: 2px 3px; border-radius: 8px; border: 1px solid #CBD5E1; background: #fff; color: #111; text-decoration: none; display: inline-block; }
    .bar .on { background: #111827; color: #fff; border-color: #111827; }
    .msg { text-align: center; font-family: sans-serif; padding: 20px; }
    @media print { .bar { display: none; } }
@if($format === 'thermal')
    @page { size: 80mm auto; margin: 3mm; }
    @include('event-tickets.partials.ticket-thermal-styles')
@else
    @page { size: A4; margin: 10mm; }
    .sheet { max-width: 190mm; margin: 6mm auto; }
    body { --etk-page: #fff; }
@endif
</style>
@if($format !== 'thermal')
@include('event-tickets.partials.ticket-card-styles', ['d' => $design, 'medium' => 'screen'])
<style>.etk-wrap { max-width: none; margin: 0 0 5mm; } .etk-wrap .etk { box-shadow: none; }</style>
@endif
</head>
<body>
<div class="bar">
    <button onclick="window.print()">Print</button>
    @foreach(\App\Services\EventTicketDesign::PRINT_FORMATS as $key => $label)
        <a href="{{ $switch($key) }}" class="{{ $format === $key ? 'on' : '' }}">{{ $label }}</a>
    @endforeach
    <button onclick="window.close()">Close</button>
</div>
@if($order->status !== 'Paid')
    <p class="msg">This booking is {{ strtolower($order->status) }}: no tickets to print.</p>
@endif
@if($format === 'thermal')
    @foreach($tickets as $t)
        @include('event-tickets.partials.ticket-thermal', ['d' => $design, 't' => $t, 'logo' => $logo])
    @endforeach
@else
    <div class="sheet">
        @foreach($tickets as $t)
            @include('event-tickets.partials.ticket-card', ['d' => $design, 't' => $t, 'logo' => $logo, 'medium' => 'screen'])
        @endforeach
    </div>
@endif
@if(request('auto'))<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>@endif
</body>
</html>
