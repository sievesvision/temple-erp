{{-- One ticket for the 80 mm receipt printer. Needs $d, $t, $event, $temple, $logo.
     Styles: partials/ticket-thermal-styles (inside a <style> with @page 80mm). --}}
@php
    $when = \App\Services\EventTicketDesign::when($event, $t['session'] ?? null);
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
@endphp
<div class="tk">
    @if($logo)<img class="logo" src="{{ $logo }}" alt=""><br>@endif
    @if($d['show_temple'])<div class="sm">{{ $temple['name'] ?? '' }}</div>@endif
    <div class="ev">{{ $d['title'] !== '' ? $d['title'] : $event->event_name }}</div>
    @if($d['subtitle'] !== '')<div class="sm">{{ $d['subtitle'] }}</div>@endif
    @if($d['show_date'])<div class="sm">{{ $when['date'] }}{{ $when['time'] ? ', ' . $when['time'] : '' }}</div>@endif
    @if($d['show_venue'] && $event->location)<div class="sm">{{ $event->location }}</div>@endif
    <div class="ty">{{ $t['type'] }}@if($t['seat']) · {{ $t['seat'] }}@endif</div>
    <div class="sm">{{ $t['admit'] }}</div>
    @if($d['show_name'] && $t['name'])<div class="sm">{{ $t['name'] }}</div>@endif
    <img class="qr" src="{{ \App\Services\EventTicketQr::dataUri($t['token'], 5) }}" alt="QR code">
    <div class="lbl">Ticket No.</div>
    <div class="num">{{ $t['number'] }}</div>
    <div class="sm">@if($d['show_reference'])Booking {{ $t['reference'] }}@endif @if($d['show_price'] && $t['price'] !== null)· {{ $sym }}{{ number_format($t['price'], 2) }}@endif</div>
    @if($d['note'] !== '')<div class="sm">{{ $d['note'] }}</div>@endif
    @if($d['fine_print'] !== '')<div class="sm">{{ $d['fine_print'] }}</div>@endif
</div>
