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
    .terms { page-break-before: always; font-size: 10px; line-height: 1.5; }
    .terms h2 { font-size: 14px; letter-spacing: 1px; text-transform: uppercase; color: {{ $design['accent_dark'] }}; margin: 0 0 10px; }
    .terms h3 { font-size: 10.5px; margin: 14px 0 3px; }
    .terms p { margin: 0 0 6px; }
    .terms .muted { color: #6B6B6B; }
</style>
@include('event-tickets.partials.ticket-card-styles', ['d' => $design, 'medium' => 'pdf'])
</head>
<body>
@foreach($tickets as $i => $t)
    @include('event-tickets.partials.ticket-card', ['d' => $design, 't' => $t, 'logo' => $logo, 'medium' => 'pdf'])
@endforeach
@if(empty($noTerms))
@php
    $organiser = $temple['legal_name'] ?? $temple['name'] ?? '';
    $contact = $event->donation_contact_email ?: ($temple['email'] ?? '');
@endphp
<div class="terms">
    <h2>Organiser terms and conditions</h2>
    <p><strong>{{ $event->event_name }}</strong> is organised by {{ $organiser }} @if(!empty($temple['abn']))(ABN {{ $temple['abn'] }})@endif.</p>
    <p>For anything about this event or your booking, contact the organiser @if($contact)at <strong>{{ $contact }}</strong> @endif @if(!empty($temple['phone']))or {{ $temple['phone'] }}@endif, quoting booking <strong>{{ $order->reference }}</strong>.</p>
    @if(!empty($viewUrl))<p class="muted">Your tickets online: {{ $viewUrl }}</p>@endif
    <h3>Entry</h3>
    <p>Each person needs their own QR code, shown on a phone or printed. Each QR code admits once; a copy that has already been scanned will not be admitted again.</p>
    @if($settings->terms)
        <h3>Terms</h3>
        <p>{!! nl2br(e(trim($settings->terms))) !!}</p>
    @endif
    @if($settings->refund_policy)
        <h3>Refunds</h3>
        <p>{!! nl2br(e(trim($settings->refund_policy))) !!}</p>
    @endif
    <p class="muted" style="margin-top:14px;">Ticket purchases are not tax-deductible donations.@if(!empty($invoiceUrl)) Your invoice is attached to your confirmation email.@endif</p>
</div>
@endif
</body>
</html>
