{{-- One printed ticket for the A4 sheets (counter prints and paper books): the event's design
     with the QR code and ticket number inside the buyer's part, sized for a 70 mm row. Pass
     $foil (the book's label) to put a counterfoil stub on the left, kept in the book, with the
     ticket number and lines for the buyer's name and phone. Online and emailed tickets keep
     partials/ticket-card. Needs $d, $t, $event, $temple, $sym, $logo.
     Styles: partials/ticket-sheet-styles. --}}
@php
    $when = \App\Services\EventTicketDesign::when($event, $t['session'] ?? null);
    $title = $d['title'] !== '' ? $d['title'] : $event->event_name;
    $subtitle = $d['subtitle'] !== '' ? $d['subtitle'] : ($when['session'] ?? '');
    $templeName = $d['show_temple'] ? ($temple['name'] ?? '') : '';
    $qr = \App\Services\EventTicketQr::dataUri($t['token'], 6);
    $light = $d['template'] === 'minimal';
    $price = ($d['show_price'] && $t['price'] !== null) ? ($t['price'] > 0 ? $sym . number_format($t['price'], 2) : 'Complimentary') : null;
    $named = $d['show_name'] && !empty($t['name']);
    $foil = $foil ?? null;
    $fine = trim(implode(' · ', array_filter([$d['note'], $d['fine_print']], fn ($v) => $v !== '')));
@endphp
<table class="etkp-outer {{ $light ? 'etkp-light' : 'etkp-filled' }} {{ $foil !== null ? 'has-foil' : '' }}" cellspacing="0" cellpadding="0"><tr>
@if($foil !== null)
<td class="etkp-foil">
    <div class="etkp-lbl">Ticket No.</div>
    <div class="etkp-num etkp-foilnum">{{ $t['number'] }}</div>
    <div class="etkp-foil-sm">{{ $t['type'] }}@if($t['price'] !== null) · {{ $sym }}{{ number_format($t['price'], 2) }}@endif · {{ $foil }}</div>
    <div class="etkp-foil-lbl">Buyer's name</div><div class="etkp-foil-line"></div>
    <div class="etkp-foil-lbl">Phone</div><div class="etkp-foil-line"></div>
    <div class="etkp-foil-sm" style="margin-top:6px;">Paid &#9744; Cash &#9744; Other</div>
    <div class="etkp-keep">Counterfoil · keep in book</div>
</td>
@endif
<td class="etkp-buyer {{ $light ? '' : 'etk-bg' }}">
<table class="etkp" cellspacing="0" cellpadding="0">
    <tr>
        @if($light)<td class="etkp-edge" rowspan="2"></td>@endif
        <td class="etkp-main">
            <table class="etkp-row"><tr>
                @if($logo)<td style="width:1%; padding-right:8px;"><img class="etkp-logo" src="{{ $logo }}" alt=""></td>@endif
                <td class="etkp-muted etkp-xs">{{ $templeName }}</td>
                <td style="width:1%; white-space:nowrap; text-align:right;"><span class="etkp-admit">{{ $t['admit'] }}</span></td>
            </tr></table>
            <div class="etkp-title">{{ $title }}</div>
            @if($subtitle)<div class="etkp-sub etkp-muted">{{ $subtitle }}</div>@endif
            <table class="etkp-row etkp-facts"><tr>
                @if($d['show_date'])
                    <td class="nw"><div class="etkp-lbl">Date</div><div class="etkp-val">{{ $when['date'] }}</div></td>
                    @if($when['time'])<td class="nw"><div class="etkp-lbl">Time</div><div class="etkp-val">{{ $when['time'] }}</div></td>@endif
                @endif
                @if($d['show_venue'] && $event->location)<td><div class="etkp-lbl">Venue</div><div class="etkp-val etkp-clip">{{ $event->location }}</div></td>@endif
            </tr></table>
            <table class="etkp-row etkp-facts"><tr>
                <td class="nw"><div class="etkp-lbl">Ticket</div><div class="etkp-val">{{ $t['type'] }}{{ $t['seat'] ? ' · ' . $t['seat'] : '' }}</div></td>
                @if($price)<td class="nw"><div class="etkp-lbl">Price</div><div class="etkp-val">{{ $price }}</div></td>@endif
                @if($named)<td><div class="etkp-lbl">Name</div><div class="etkp-val">{{ $t['name'] }}</div></td>@else<td></td>@endif
            </tr></table>
            @unless($named)
            <table class="etkp-row etkp-namerow"><tr>
                <td class="nw" style="width:1%; vertical-align:bottom;"><span class="etkp-lbl">Name</span></td>
                <td style="vertical-align:bottom;"><div class="etkp-write"></div></td>
            </tr></table>
            @endunless
        </td>
        <td class="etkp-side" rowspan="2">
            <div class="etkp-qrbox">
                <img class="etkp-qr" src="{{ $qr }}" alt="QR code">
                <div class="etkp-lbl" style="color:#6B6B6B; margin-top:3px;">Ticket No.</div>
                <div class="etkp-num">{{ $t['number'] }}</div>
            </div>
        </td>
    </tr>
    <tr><td class="etkp-fine etkp-muted"><div>{{ implode(' · ', array_filter([$fine, $d['show_reference'] ? 'Booking ' . $t['reference'] : ''])) }}</div></td></tr>
</table>
</td></tr></table>
