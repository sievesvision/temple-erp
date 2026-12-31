@php
    $currency = $temple['currency'] ?? 'AUD';
    $color = $settings->ticket_color ?: ($event->theme_primary_color ?: '#7a1f1f');
@endphp
<!doctype html>
<html>
<body style="margin:0;background:#f4f1ec;font-family:Arial,Helvetica,sans-serif;color:#25231f;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f1ec;padding:24px 0;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;">
    <tr><td style="background:{{ $color }};color:#ffffff;padding:22px 28px;">
        <div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;opacity:.85;">Your tickets</div>
        <div style="font-size:22px;font-weight:bold;margin-top:6px;">{{ $event->event_name }}</div>
        <div style="font-size:14px;margin-top:6px;opacity:.9;">
            @if($order->session){{ $order->session->displayName() }}@elseif(!$event->date_tbc && $event->event_date){{ date('l j F Y', strtotime($event->event_date)) }}@if($event->start_time), {{ date('g:i A', strtotime($event->start_time)) }}@endif @endif
            @if($event->location) · {{ $event->location }}@endif
        </div>
    </td></tr>
    <tr><td style="padding:24px 28px;">
        <p style="margin:0 0 12px;">Hi {{ $order->customer_name ?: 'there' }},</p>
        <p style="margin:0 0 16px;line-height:1.6;">Thank you for your booking. Your tickets are attached as a PDF. Each person has their own QR code: show it on your phone or bring it printed, and it will be scanned at the door.</p>
        @if($settings->confirmation_message)
            <p style="margin:0 0 16px;line-height:1.6;">{!! nl2br(e($settings->confirmation_message)) !!}</p>
        @endif
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e9e1d5;border-radius:8px;">
            <tr><td style="padding:12px 16px;border-bottom:1px solid #e9e1d5;"><strong>Booking reference</strong></td><td align="right" style="padding:12px 16px;border-bottom:1px solid #e9e1d5;font-family:monospace;font-size:15px;">{{ $order->reference }}</td></tr>
            @foreach($order->items as $item)
            <tr><td style="padding:8px 16px;">{{ $item->quantity }} × {{ $item->ticket_name }}</td><td align="right" style="padding:8px 16px;">{{ $currency }} {{ number_format($item->line_total, 2) }}</td></tr>
            @endforeach
            @if($order->discount_amount > 0)
            <tr><td style="padding:8px 16px;">Discount{{ $order->promo_code ? ' (' . $order->promo_code . ')' : '' }}</td><td align="right" style="padding:8px 16px;">− {{ $currency }} {{ number_format($order->discount_amount, 2) }}</td></tr>
            @endif
            @if($order->donation_amount > 0)
            <tr><td style="padding:8px 16px;">Donation (separate donation receipt sent)</td><td align="right" style="padding:8px 16px;">{{ $currency }} {{ number_format($order->donation_amount, 2) }}</td></tr>
            @endif
            @if($order->fee_amount > 0)
            <tr><td style="padding:8px 16px;">{{ $settings->fee_label }}</td><td align="right" style="padding:8px 16px;">{{ $currency }} {{ number_format($order->fee_amount, 2) }}</td></tr>
            @endif
            <tr><td style="padding:12px 16px;border-top:1px solid #e9e1d5;"><strong>Total paid</strong></td><td align="right" style="padding:12px 16px;border-top:1px solid #e9e1d5;"><strong>{{ $currency }} {{ number_format($order->total_amount, 2) }}</strong></td></tr>
        </table>
        <p style="margin:20px 0;text-align:center;">
            <a href="{{ $viewUrl }}" style="display:inline-block;background:{{ $color }};color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:6px;">View my tickets</a>
        </p>
        <p style="margin:0;color:#716c64;font-size:12px;line-height:1.6;">This is a ticket purchase confirmation from {{ $temple['name'] ?? 'the temple' }}. Ticket purchases are not tax-deductible donations.</p>
        @if($settings->refund_policy)
            <p style="margin:12px 0 0;color:#716c64;font-size:12px;line-height:1.6;white-space:pre-line;"><strong>Refunds:</strong> {{ trim($settings->refund_policy) }}</p>
        @endif
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
