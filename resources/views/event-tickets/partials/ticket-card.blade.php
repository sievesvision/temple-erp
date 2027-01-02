{{-- One ticket in the event's design. Needs: $d (EventTicketDesign::for), $t (one entry from
     EventTicketDesign::ticketsFor*/sampleTicket), $event, $temple, $sym, $logo (data: URI or
     null) and optionally $medium ('screen' | 'pdf'). Styles: partials/ticket-card-styles. --}}
@php
    $when = \App\Services\EventTicketDesign::when($event, $t['session'] ?? null);
    $title = $d['title'] !== '' ? $d['title'] : $event->event_name;
    $subtitle = $d['subtitle'] !== '' ? $d['subtitle'] : ($when['session'] ?? '');
    $facts = [];
    if ($d['show_date']) {
        $facts[] = ['Date', $when['date']];
        if ($when['time']) { $facts[] = ['Time', $when['time']]; }
    }
    if ($d['show_venue'] && $event->location) { $facts[] = ['Venue', $event->location]; }
    $details = [['Ticket', $t['type'] . ($t['seat'] ? ' · ' . $t['seat'] : '')]];
    if ($d['show_name'] && !empty($t['name'])) { $details[] = ['Name', $t['name']]; }
    elseif (!empty($paper)) { $details[] = ['Name', null]; } // printed sheets: a line to write the name on
    if ($d['show_price'] && $t['price'] !== null) { $details[] = ['Price', $t['price'] > 0 ? $sym . number_format($t['price'], 2) : 'Complimentary']; }
    $qr = \App\Services\EventTicketQr::dataUri($t['token'], 5);
    $templeName = $d['show_temple'] ? ($temple['name'] ?? '') : '';
    $screen = ($medium ?? 'screen') === 'screen';
@endphp
@if($screen)<div class="etk-wrap {{ !empty($t['checked_in_at']) ? 'is-checked' : '' }}">@endif
@if($d['template'] === 'banner')
<table class="etk etk-banner" cellspacing="0" cellpadding="0">
    <tr><td colspan="2" class="etk-band etk-bg">
        <table><tr>
            @if($logo)<td style="width:1%; padding-right:12px; vertical-align:middle;"><img class="etk-logo" src="{{ $logo }}" alt=""></td>@endif
            <td style="vertical-align:middle;">
                @if($templeName)<div class="etk-small">{{ $templeName }}</div>@endif
                <div class="etk-title" style="margin-top:2px;">{{ $title }}</div>
                @if($subtitle)<div class="etk-sub">{{ $subtitle }}</div>@endif
            </td>
            <td style="text-align:right; vertical-align:top; white-space:nowrap; width:1%;"><span class="etk-admit">{{ $t['admit'] }}</span></td>
        </tr></table>
    </td></tr>
    <tr>
        <td class="etk-body">
            @if($facts)<table class="etk-facts"><tr>@foreach($facts as [$l, $v])<td class="{{ in_array($l, ['Venue', 'Name', 'Ticket'], true) ? '' : 'etk-nw' }}"><div class="etk-lbl">{{ $l }}</div>@if($v === null)<div class="etk-write"></div>@else<div class="etk-val">{{ $v }}</div>@endif</td>@endforeach</tr></table><div class="etk-gap"></div>@endif
            <table class="etk-facts"><tr>@foreach($details as [$l, $v])<td class="{{ in_array($l, ['Venue', 'Name', 'Ticket'], true) ? '' : 'etk-nw' }}"><div class="etk-lbl">{{ $l }}</div>@if($v === null)<div class="etk-write"></div>@else<div class="etk-val">{{ $v }}</div>@endif</td>@endforeach</tr></table>
            @if(!empty($t['checked_in_at']))<span class="etk-checked">Checked in {{ $t['checked_in_at']->format('g:i A') }}</span>@endif
        </td>
        <td class="etk-qr">
            <img class="etk-qr-img" src="{{ $qr }}" alt="QR code">
            @if($t['addon'])<div class="etk-small">Show to collect</div>@endif
        </td>
    </tr>
    <tr><td colspan="2" class="etk-foot">
        <table><tr>
            <td style="vertical-align:middle;"><span class="etk-lbl">Ticket No.</span>&nbsp; <span class="etk-num">{{ $t['number'] }}</span></td>
            <td style="text-align:right; vertical-align:middle;" class="etk-small">@if($d['show_reference'])Booking {{ $t['reference'] }}@endif</td>
        </tr></table>
        @if($d['note'] !== '')<div class="etk-small" style="margin-top:3px;">{{ $d['note'] }}</div>@endif
        @if($d['fine_print'] !== '')<div class="etk-small" style="color:#6B6B6B;">{{ $d['fine_print'] }}</div>@endif
    </td></tr>
</table>
@elseif($d['template'] === 'minimal')
<table class="etk etk-minimal" cellspacing="0" cellpadding="0">
    <tr>
        <td class="etk-edge"></td>
        <td class="etk-body">
            <table><tr>
                @if($logo)<td style="width:1%; padding-right:10px; vertical-align:middle;"><img class="etk-logo" style="height:34px;" src="{{ $logo }}" alt=""></td>@endif
                <td style="vertical-align:middle;" class="etk-small">{{ $templeName }}</td>
                <td style="text-align:right; vertical-align:middle; white-space:nowrap; width:1%;"><span class="etk-admit">{{ $t['admit'] }}</span></td>
            </tr></table>
            <div class="etk-title">{{ $title }}</div>
            @if($subtitle)<div class="etk-sub">{{ $subtitle }}</div>@endif
            <div class="etk-gap"></div>
            @if($facts)<table class="etk-facts"><tr>@foreach($facts as [$l, $v])<td class="{{ in_array($l, ['Venue', 'Name', 'Ticket'], true) ? '' : 'etk-nw' }}"><div class="etk-lbl">{{ $l }}</div>@if($v === null)<div class="etk-write"></div>@else<div class="etk-val">{{ $v }}</div>@endif</td>@endforeach</tr></table><div class="etk-gap"></div>@endif
            <table class="etk-facts"><tr>@foreach($details as [$l, $v])<td class="{{ in_array($l, ['Venue', 'Name', 'Ticket'], true) ? '' : 'etk-nw' }}"><div class="etk-lbl">{{ $l }}</div>@if($v === null)<div class="etk-write"></div>@else<div class="etk-val">{{ $v }}</div>@endif</td>@endforeach</tr></table>
            @if($d['note'] !== '')<div class="etk-small" style="margin-top:6px;">{{ $d['note'] }}</div>@endif
            @if($d['fine_print'] !== '')<div class="etk-small" style="margin-top:2px;">{{ $d['fine_print'] }}</div>@endif
            @if(!empty($t['checked_in_at']))<span class="etk-checked">Checked in {{ $t['checked_in_at']->format('g:i A') }}</span>@endif
        </td>
        <td class="etk-qr">
            <div class="etk-lbl">Ticket No.</div>
            <div class="etk-num">{{ $t['number'] }}</div>
            <img class="etk-qr-img" src="{{ $qr }}" alt="QR code" style="margin-top:4px;">
            @if($d['show_reference'])<div class="etk-small">Booking {{ $t['reference'] }}</div>@endif
        </td>
    </tr>
</table>
@else
<table class="etk etk-classic" cellspacing="0" cellpadding="0">
    <tr>
        <td class="etk-main etk-bg">
            <table><tr>
                @if($logo)<td style="width:1%; padding-right:12px; vertical-align:middle;"><img class="etk-logo" src="{{ $logo }}" alt=""></td>@endif
                <td style="vertical-align:middle;" class="etk-small">{{ $templeName }}</td>
                <td style="text-align:right; vertical-align:middle; white-space:nowrap; width:1%;"><span class="etk-admit">{{ $t['admit'] }}</span></td>
            </tr></table>
            <div class="etk-title">{{ $title }}</div>
            @if($subtitle)<div class="etk-sub">{{ $subtitle }}</div>@endif
            <div class="etk-gap"></div>
            @if($facts)<table class="etk-facts"><tr>@foreach($facts as [$l, $v])<td class="{{ in_array($l, ['Venue', 'Name', 'Ticket'], true) ? '' : 'etk-nw' }}"><div class="etk-lbl">{{ $l }}</div>@if($v === null)<div class="etk-write"></div>@else<div class="etk-val">{{ $v }}</div>@endif</td>@endforeach</tr></table><div class="etk-gap"></div>@endif
            <table class="etk-facts"><tr>@foreach($details as [$l, $v])<td class="{{ in_array($l, ['Venue', 'Name', 'Ticket'], true) ? '' : 'etk-nw' }}"><div class="etk-lbl">{{ $l }}</div>@if($v === null)<div class="etk-write"></div>@else<div class="etk-val">{{ $v }}</div>@endif</td>@endforeach</tr></table>
            @if($d['note'] !== '')<div class="etk-small" style="margin-top:7px;">{{ $d['note'] }}</div>@endif
            @if($d['fine_print'] !== '')<div class="etk-small" style="margin-top:2px;">{{ $d['fine_print'] }}</div>@endif
        </td>
        <td class="etk-stub">
            <div class="etk-lbl">Ticket No.</div>
            <div class="etk-num">{{ $t['number'] }}</div>
            <img class="etk-qr-img" src="{{ $qr }}" alt="QR code" style="margin-top:4px;">
            <div class="etk-val" style="font-size:11px;">{{ $t['type'] }}</div>
            @if($d['show_reference'])<div class="etk-small" style="color:#6B6B6B;">Booking {{ $t['reference'] }}</div>@endif
            @if($t['addon'])<div class="etk-small" style="color:#6B6B6B;">Show to collect</div>@endif
            @if(!empty($t['checked_in_at']))<span class="etk-checked">Checked in {{ $t['checked_in_at']->format('g:i A') }}</span>@endif
        </td>
    </tr>
</table>
@endif
@if($screen)</div>@endif
