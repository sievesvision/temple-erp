{{-- Ticket booking confirmation email. Tables and inline styles only (email clients).
     Data: EventTicketsMail::viewData(). --}}
@php
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
    $money = fn ($v) => $sym . number_format((float) $v, 2);
    $design = \App\Services\EventTicketDesign::for($settings, $event);
    $accent = $design['accent'];
    $accentDark = $design['accent_dark'];
    $soft = $design['accent_soft'];
    $onAccent = $design['on_accent'];
    $when = \App\Services\EventTicketDesign::when($event, $order->session);
    $times = \App\Services\EventTicketCalendar::times($order);
    $logo = (string) ($temple['logo'] ?? '');
    $logoUrl = $logo === '' ? null : (preg_match('#^https?://#i', $logo) ? $logo : asset(ltrim($logo, '/')));
    $paidAt = $order->paid_at ?: $order->created_at;
    $people = count(\App\Services\EventTicketDesign::ticketsForOrder($order));
    $contact = $event->donation_contact_email ?: ($temple['email'] ?? '');
    $mapUrl = $event->location ? 'https://www.google.com/maps/search/?api=1&query=' . urlencode($event->location) : null;
    $organiser = $temple['legal_name'] ?? $temple['name'] ?? '';
    $font = "'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>Your tickets · {{ $event->event_name }}</title>
</head>
<body style="margin:0; padding:0; background:#F3F1ED; font-family:{!! $font !!}; color:#1F1F1F; -webkit-text-size-adjust:100%;">
<div style="display:none; max-height:0; overflow:hidden; opacity:0;">Booking {{ $order->reference }} confirmed · {{ $people }} {{ \Illuminate\Support\Str::plural('ticket', $people) }} for {{ $event->event_name }}, {{ $when['date'] }}.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F1ED;">
<tr><td align="center" style="padding:28px 12px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px; width:100%;">

    {{-- Brand --}}
    <tr><td style="padding:0 4px 14px;">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            @if($logoUrl)<td style="padding-right:10px; vertical-align:middle;"><img src="{{ $logoUrl }}" alt="" height="40" style="display:block; height:40px; width:auto; border:0;"></td>@endif
            <td style="vertical-align:middle; font-size:13px; font-weight:600; color:#3A3A3A; letter-spacing:.3px;">{{ $temple['name'] ?? '' }}</td>
        </tr></table>
    </td></tr>

    <tr><td style="background:#FFFFFF; border-radius:14px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.06);">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">

        {{-- Header --}}
        <tr><td style="background:{{ $accent }}; color:{{ $onAccent }}; padding:26px 30px 24px;">
            <div style="font-size:11px; font-weight:700; letter-spacing:2px; text-transform:uppercase; opacity:.85;">&#10003;&nbsp; Booking confirmed</div>
            <div style="font-size:24px; font-weight:700; line-height:1.25; margin-top:8px;">{{ $event->event_name }}</div>
            <div style="font-size:14px; margin-top:6px; opacity:.92;">{{ $when['date'] }}@if($when['time']) · {{ $when['time'] }}@endif @if($order->session) · {{ $order->session->name }}@endif</div>
        </td></tr>

        {{-- Greeting --}}
        <tr><td style="padding:26px 30px 6px; font-size:15px; line-height:1.6;">
            <p style="margin:0 0 10px;">Hi {{ $order->customer_name ?: 'there' }},</p>
            <p style="margin:0;">Your booking is confirmed. Your {{ \Illuminate\Support\Str::plural('ticket', $people) }}@if($invoiceUrl) and {{ strtolower($invoice['title']) }}@endif {{ $people === 1 && !$invoiceUrl ? 'is' : 'are' }} attached to this email. Each person has their own QR code, scanned at the door: show it on your phone or bring it printed.</p>
        </td></tr>

        {{-- Booking facts --}}
        <tr><td style="padding:18px 30px 4px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $soft }}; border-radius:10px;">
                <tr>
                    <td style="padding:14px 18px; width:50%; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#6B6B6B;">Booking reference</div>
                        <div style="font-family:Consolas, Menlo, monospace; font-size:17px; font-weight:700; color:{{ $accentDark }}; margin-top:3px;">{{ $order->reference }}</div>
                    </td>
                    <td style="padding:14px 18px; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#6B6B6B;">Date booked</div>
                        <div style="font-size:14px; font-weight:600; margin-top:4px;">{{ $paidAt->format('j F Y, g:i A') }}</div>
                    </td>
                </tr>
            </table>
        </td></tr>

        {{-- Event --}}
        <tr><td style="padding:22px 30px 0;">
            <div style="font-size:10px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#6B6B6B;">Event</div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px;">
                <tr><td style="padding:6px 0; width:28px; vertical-align:top; font-size:16px;">&#128197;</td>
                    <td style="padding:6px 0; font-size:14px; line-height:1.5;"><strong>{{ $when['date'] }}</strong>@if($times && !$times['all_day'])<br><span style="color:#555;">{{ $times['start']->format('g:i A') }} – {{ $times['end']->format('g:i A') }}</span>@elseif($when['time'])<br><span style="color:#555;">{{ $when['time'] }}</span>@endif</td></tr>
                @if($event->location)
                <tr><td style="padding:6px 0; vertical-align:top; font-size:16px;">&#128205;</td>
                    <td style="padding:6px 0; font-size:14px; line-height:1.5;">{{ $event->location }}@if($mapUrl)<br><a href="{{ $mapUrl }}" style="color:{{ $accentDark }}; font-weight:600; text-decoration:none;">Get directions &rsaquo;</a>@endif</td></tr>
                @endif
            </table>
            @if($calendar)
            <div style="margin-top:8px; font-size:13px; color:#555;">Add to calendar:&nbsp;
                <a href="{{ $calendar['google'] }}" style="color:{{ $accentDark }}; font-weight:600; text-decoration:none;">Google</a>&nbsp;·&nbsp;
                <a href="{{ $calendar['outlook'] }}" style="color:{{ $accentDark }}; font-weight:600; text-decoration:none;">Outlook</a>&nbsp;·&nbsp;
                <a href="{{ $calendar['apple'] }}" style="color:{{ $accentDark }}; font-weight:600; text-decoration:none;">Apple</a>
            </div>
            @endif
        </td></tr>

        {{-- Order summary --}}
        <tr><td style="padding:24px 30px 0;">
            <div style="font-size:10px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#6B6B6B;">Order summary</div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px; font-size:14px;">
                @foreach($order->items as $item)
                <tr><td style="padding:9px 0; border-bottom:1px solid #EEEAE3;">{{ $item->quantity }} × {{ $item->ticket_name }}</td><td align="right" style="padding:9px 0; border-bottom:1px solid #EEEAE3; white-space:nowrap;">{{ $money($item->line_total) }}</td></tr>
                @endforeach
                @if($order->discount_amount > 0)
                <tr><td style="padding:9px 0; border-bottom:1px solid #EEEAE3;">Discount{{ $order->promo_code ? ' (' . $order->promo_code . ')' : '' }}</td><td align="right" style="padding:9px 0; border-bottom:1px solid #EEEAE3;">− {{ $money($order->discount_amount) }}</td></tr>
                @endif
                @if($order->fee_amount > 0)
                <tr><td style="padding:9px 0; border-bottom:1px solid #EEEAE3;">{{ $settings->fee_label }}</td><td align="right" style="padding:9px 0; border-bottom:1px solid #EEEAE3;">{{ $money($order->fee_amount) }}</td></tr>
                @endif
                @if($order->donation_amount > 0)
                <tr><td style="padding:9px 0; border-bottom:1px solid #EEEAE3;">Donation <span style="color:#6B6B6B; font-size:12px;">(receipt sent separately)</span></td><td align="right" style="padding:9px 0; border-bottom:1px solid #EEEAE3;">{{ $money($order->donation_amount) }}</td></tr>
                @endif
                <tr><td style="padding:12px 0 0; font-size:16px; font-weight:700;">Total paid</td><td align="right" style="padding:12px 0 0; font-size:16px; font-weight:700; white-space:nowrap;">{{ $money($order->total_amount) }}</td></tr>
                @if($invoice['gst_registered'] && $invoice['gst'] > 0)
                <tr><td colspan="2" align="right" style="padding:2px 0 0; font-size:12px; color:#6B6B6B;">Includes GST of {{ $money($invoice['gst']) }}</td></tr>
                @endif
            </table>
        </td></tr>

        {{-- Actions --}}
        <tr><td align="center" style="padding:28px 30px 6px;">
            <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                <td style="border-radius:8px; background:{{ $accent }};"><a href="{{ $viewUrl }}" style="display:inline-block; padding:13px 26px; font-size:15px; font-weight:700; color:{{ $onAccent }}; text-decoration:none; border-radius:8px;">View my tickets</a></td>
                <td style="width:10px;"></td>
                <td style="border-radius:8px; border:1.5px solid {{ $accent }};"><a href="{{ $pdfUrl }}" style="display:inline-block; padding:12px 20px; font-size:15px; font-weight:700; color:{{ $accentDark }}; text-decoration:none; border-radius:8px;">Download PDF</a></td>
            </tr></table>
        </td></tr>
        @if($appleWalletUrl || $googleWalletUrl)
        <tr><td align="center" style="padding:14px 30px 0;">
            <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                @if($appleWalletUrl)
                <td style="border-radius:9px; background:#000000;"><a href="{{ $appleWalletUrl }}" style="display:inline-block; padding:9px 16px; color:#FFFFFF; text-decoration:none; font-size:12px; line-height:1.2; border-radius:9px;"><span style="font-size:10px; opacity:.85;">Add to</span><br><strong style="font-size:15px;">Apple Wallet</strong></a></td>
                @endif
                @if($appleWalletUrl && $googleWalletUrl)<td style="width:10px;"></td>@endif
                @if($googleWalletUrl)
                <td style="border-radius:9px; background:#000000;"><a href="{{ $googleWalletUrl }}" style="display:inline-block; padding:9px 16px; color:#FFFFFF; text-decoration:none; font-size:12px; line-height:1.2; border-radius:9px;"><span style="font-size:10px; opacity:.85;">Add to</span><br><strong style="font-size:15px;">Google Wallet</strong></a></td>
                @endif
            </tr></table>
        </td></tr>
        @endif

        @if($settings->confirmation_message)
        <tr><td style="padding:24px 30px 0;">
            <div style="border-left:3px solid {{ $accent }}; background:#FAF8F5; padding:12px 16px; font-size:14px; line-height:1.6; border-radius:0 8px 8px 0;">{!! nl2br(e($settings->confirmation_message)) !!}</div>
        </td></tr>
        @endif

        {{-- Organiser --}}
        <tr><td style="padding:28px 30px 28px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #EEEAE3;">
                <tr><td align="center" style="padding-top:22px;">
                    <div style="font-size:16px; font-weight:700;">Questions about the event or your booking?</div>
                    <div style="font-size:13px; color:#6B6B6B; margin-top:4px;">The organiser is {{ rtrim($organiser, '.') }}. Please quote {{ $order->reference }}.</div>
                    @if($contact)
                    <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:14px;"><tr>
                        <td style="border-radius:8px; background:#1F1F1F;"><a href="mailto:{{ $contact }}?subject={{ rawurlencode('Booking ' . $order->reference . ' · ' . $event->event_name) }}" style="display:inline-block; padding:11px 22px; font-size:14px; font-weight:700; color:#FFFFFF; text-decoration:none; border-radius:8px;">Contact the organiser</a></td>
                    </tr></table>
                    @endif
                </td></tr>
            </table>
        </td></tr>
    </table>
    </td></tr>

    {{-- Footer --}}
    <tr><td style="padding:20px 18px 0; font-size:11.5px; line-height:1.6; color:#7A756D; text-align:center;">
        @if($settings->refund_policy)<div style="margin-bottom:8px;"><strong>Refunds:</strong> {{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $settings->refund_policy)), 300) }}</div>@endif
        <div>Ticket purchases are not tax-deductible donations. The full terms are on the last page of your tickets PDF.</div>
        <div style="margin-top:8px;">{{ $organiser }}@if(!empty($temple['abn'])) · ABN {{ $temple['abn'] }}@endif</div>
        <div>{{ $temple['address'] ?? '' }}</div>
        <div style="margin-top:8px;">You received this email because a booking for {{ $event->event_name }} was made with {{ $order->email }}.</div>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
