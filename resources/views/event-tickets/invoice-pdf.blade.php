{{-- The booking's invoice (PDF, dompdf). "Tax invoice" with the GST amount when the temple is
     registered for GST (Setting gst_registered); otherwise an invoice stating no GST is charged.
     Needs EventTicketsMail::viewData(). --}}
@php
    $sym = ($temple['currency'] ?? 'AUD') === 'AUD' ? '$' : ($temple['currency'] ?? '') . ' ';
    $money = fn ($v) => $sym . number_format((float) $v, 2);
    $design = \App\Services\EventTicketDesign::for($settings, $event);
    $accent = $design['accent'];
    $logo = \App\Mail\EventTicketsMail::logoThumb($temple);
    $when = \App\Services\EventTicketDesign::when($event, $order->session);
    $paidAt = $order->paid_at ?: $order->created_at;
    $method = match ($order->payment_method) {
        'Stripe' => 'Card (online)',
        'EFT Terminal' => 'Card (EFTPOS)',
        null, '' => $order->channel === 'comp' ? 'Complimentary' : '—',
        default => $order->payment_method,
    };
    $legal = $temple['legal_name'] ?? $temple['name'] ?? '';
@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 34px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #1F1F1F; font-size: 10.5px; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }
    .muted { color: #6B6B6B; }
    .small { font-size: 9px; }
    .title { font-size: 24px; font-weight: bold; color: {{ $accent }}; letter-spacing: .5px; }
    .lbl { font-size: 8px; font-weight: bold; letter-spacing: 1.2px; text-transform: uppercase; color: #6B6B6B; }
    .box { border: 1px solid #E4DED5; border-radius: 6px; padding: 10px 12px; }
    .lines th { background: {{ $accent }}; color: #FFFFFF; font-size: 8.5px; letter-spacing: 1px; text-transform: uppercase; text-align: left; padding: 7px 10px; }
    .lines td { padding: 8px 10px; border-bottom: 1px solid #ECE7DF; }
    .num { text-align: right; white-space: nowrap; }
    .totals td { padding: 5px 10px; }
    .grand td { border-top: 2px solid {{ $accent }}; font-size: 13px; font-weight: bold; padding-top: 8px; }
    .paid { display: inline-block; border: 2px solid #15803D; color: #15803D; font-weight: bold; letter-spacing: 2px; padding: 3px 10px; border-radius: 4px; font-size: 11px; }
    .foot { border-top: 1px solid #E4DED5; margin-top: 26px; padding-top: 10px; }
</style>
</head>
<body>
<table>
    <tr>
        <td style="width:60%;">
            <table><tr>
                @if($logo)<td style="width:64px; padding-right:12px;"><img src="{{ $logo }}" style="height:56px; width:auto;" alt=""></td>@endif
                <td>
                    <div style="font-size:13px; font-weight:bold;">{{ $legal }}</div>
                    @if(!empty($temple['abn']))<div>ABN {{ $temple['abn'] }}</div>@endif
                    <div class="muted">{{ $temple['address'] ?? '' }}</div>
                    <div class="muted">{{ $temple['email'] ?? '' }}@if(!empty($temple['phone'])) · {{ $temple['phone'] }}@endif</div>
                </td>
            </tr></table>
        </td>
        <td style="text-align:right;">
            <div class="title">{{ strtoupper($invoice['title']) }}</div>
            <div style="margin-top:6px;"><span class="lbl">Invoice no.</span>&nbsp; <strong>{{ $order->reference }}</strong></div>
            <div><span class="lbl">Date</span>&nbsp; {{ $paidAt->format('j F Y') }}</div>
        </td>
    </tr>
</table>

<table style="margin-top:22px;">
    <tr>
        <td style="width:50%; padding-right:8px;">
            <div class="box">
                <div class="lbl">Billed to</div>
                <div style="font-weight:bold; margin-top:3px;">{{ $order->customer_name ?: '—' }}</div>
                @if($order->email)<div class="muted">{{ $order->email }}</div>@endif
                @if($order->mobile)<div class="muted">{{ $order->mobile }}</div>@endif
            </div>
        </td>
        <td style="width:50%; padding-left:8px;">
            <div class="box">
                <div class="lbl">Event</div>
                <div style="font-weight:bold; margin-top:3px;">{{ $event->event_name }}</div>
                <div class="muted">{{ $when['date'] }}@if($when['time']), {{ $when['time'] }}@endif @if($order->session) · {{ $order->session->name }}@endif</div>
                @if($event->location)<div class="muted">{{ $event->location }}</div>@endif
            </div>
        </td>
    </tr>
</table>

<table class="lines" style="margin-top:20px;">
    <tr><th>Description</th><th class="num" style="width:50px;">Qty</th><th class="num" style="width:90px;">Unit price</th><th class="num" style="width:90px;">Amount</th></tr>
    @foreach($order->items as $item)
    <tr>
        <td><strong>{{ $item->ticket_name }}</strong><div class="muted small">{{ $event->event_name }} ticket</div></td>
        <td class="num">{{ $item->quantity }}</td>
        <td class="num">{{ $money($item->unit_price) }}</td>
        <td class="num">{{ $money($item->line_total) }}</td>
    </tr>
    @endforeach
    @if($order->discount_amount > 0)
    <tr><td>Discount{{ $order->promo_code ? ' (' . $order->promo_code . ')' : '' }}</td><td></td><td></td><td class="num">− {{ $money($order->discount_amount) }}</td></tr>
    @endif
    @if($order->fee_amount > 0)
    <tr><td>{{ $settings->fee_label }}</td><td class="num">1</td><td class="num">{{ $money($order->fee_amount) }}</td><td class="num">{{ $money($order->fee_amount) }}</td></tr>
    @endif
</table>

<table style="margin-top:8px;">
    <tr>
        <td style="width:55%; padding-top:10px;">
            <span class="paid">PAID</span>
            <div style="margin-top:8px;"><span class="lbl">Payment</span>&nbsp; {{ $method }} · {{ $paidAt->format('j M Y, g:i A') }}</div>
            @if($order->transaction_id)<div class="muted small">Transaction {{ $order->transaction_id }}</div>@endif
        </td>
        <td>
            <table class="totals">
                @if($invoice['gst_registered'])
                <tr><td class="muted">Total excluding GST</td><td class="num">{{ $money($invoice['total'] - $invoice['gst']) }}</td></tr>
                <tr><td class="muted">GST (10%)</td><td class="num">{{ $money($invoice['gst']) }}</td></tr>
                @endif
                <tr class="grand"><td>Total{{ $invoice['gst_registered'] ? ' including GST' : '' }}</td><td class="num">{{ $money($invoice['total']) }}</td></tr>
                <tr><td class="muted">Amount paid</td><td class="num">{{ $money($invoice['total']) }}</td></tr>
                @if($invoice['refunded'] > 0)
                <tr><td class="muted">Refunded</td><td class="num">− {{ $money($invoice['refunded']) }}</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

@unless($invoice['gst_registered'])
<p class="muted" style="margin-top:16px;">No GST has been charged. {{ $legal }} is not registered for GST.</p>
@endunless
@if($invoice['donation'] > 0)
<p class="muted" style="margin-top:8px;">A donation of {{ $money($invoice['donation']) }} was also paid with this booking. It is not part of this invoice; a separate donation receipt has been sent.</p>
@endif

<div class="foot small muted">
    Ticket purchases are not tax-deductible donations. Booking {{ $order->reference }}.
    @if($settings->refund_policy)<br>Refunds: {{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $settings->refund_policy)), 400) }}@endif
</div>
</body>
</html>
