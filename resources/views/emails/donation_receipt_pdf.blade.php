<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 0; font-family: 'DejaVu Sans', sans-serif; color: #111111; }

    .bg { position: absolute; top: 0; left: 0; width: 1102pt; height: 1427pt; }

    .content { position: absolute; top: 448pt; left: 78pt; width: 946pt; }

    .title {
      text-align: center;
      font-family: 'DejaVu Serif', serif;
      font-size: 32pt;
      font-weight: bold;
      color: #6B0F1A;
      letter-spacing: 1.5pt;
      margin: 0 0 12pt 0;
    }
    .subtitle-row { text-align: center; margin-bottom: 32pt; }
    .subtitle-row .line { display: inline-block; width: 70pt; border-top: 1pt solid #C89B3C; vertical-align: middle; }
    .subtitle-row .label { display: inline-block; font-size: 12pt; letter-spacing: 4pt; color: #A67C2B; font-weight: bold; padding: 0 12pt; vertical-align: middle; }

    table.meta-row { width: 100%; border-collapse: collapse; margin-bottom: 26pt; }
    table.meta-row td { vertical-align: top; }
    .meta-fields .field-row { margin-bottom: 12pt; font-size: 14pt; }
    .meta-fields .label { display: inline-block; width: 160pt; color: #111111; font-weight: bold; font-size: 12pt; letter-spacing: 0.5pt; text-transform: uppercase; }
    .meta-fields .value { font-size: 14pt; color: #111111; }
    .receipt-box { border: 1pt solid #C89B3C; background-color: #FDF6EA; text-align: center; padding: 16pt 10pt; }
    .receipt-box .label { font-size: 10pt; letter-spacing: 1pt; text-transform: uppercase; color: #444444; margin-bottom: 8pt; }
    .receipt-box .number { font-size: 22pt; font-weight: bold; color: #111111; }

    {{-- Pledge Summary — on every invoice, not just the fully-paid one, so Pledge Amount/
         Amount Due are always visible (see $outstandingBalance's own doc-comment below for
         how the three-way status strip reads these same figures). --}}
    table.pledge-summary { width: 100%; border-collapse: collapse; border: 1pt solid #C89B3C; background-color: #FDF6EA; margin-bottom: 18pt; }
    table.pledge-summary td { text-align: center; padding: 12pt 10pt; border-right: 1pt solid #e6dcc6; }
    table.pledge-summary td:last-child { border-right: none; }
    .pledge-summary .label { font-size: 9pt; letter-spacing: 1pt; text-transform: uppercase; color: #8a6d1f; }
    .pledge-summary .value { font-size: 16pt; font-weight: bold; color: #111111; margin-top: 4pt; }
    .pledge-status { text-align: center; font-weight: bold; font-size: 13pt; letter-spacing: 1pt; padding: 10pt; margin-bottom: 20pt; border-radius: 2pt; }
    .pledge-status.completed { border: 1.5pt solid #2f7a3d; background-color: #eef7f0; color: #2f7a3d; }
    .pledge-status.partial { border: 1.5pt solid #A67C2B; background-color: #FDF6EA; color: #8a6d1f; }
    .pledge-status.unpaid { border: 1.5pt solid #8a8a8a; background-color: #f3f3f1; color: #555555; }

    table.items { width: 100%; border-collapse: collapse; margin-bottom: 28pt; }
    table.items th { background-color: #F3E6CE; border: 1pt solid #C89B3C; padding: 12pt 14pt; font-size: 12pt; text-transform: uppercase; letter-spacing: 0.5pt; text-align: left; color: #111111; }
    table.items th.amount-col { text-align: right; width: 170pt; }
    table.items td { border: 1pt solid #e6dcc6; padding: 14pt; font-size: 14pt; }
    table.items td.amount { text-align: right; }
    table.items tr.total td { font-weight: bold; background-color: #FDF6EA; border-top: 2pt solid #C89B3C; font-size: 15pt; color: #111111; }

    .thankyou { text-align: center; font-family: 'DejaVu Serif', serif; font-style: italic; font-size: 24pt; color: #A67C2B; margin: 6pt 0 14pt 0; }
    .thankyou-sub { text-align: center; font-size: 13pt; color: #111111; line-height: 19pt; margin-bottom: 36pt; }

    .footer-note { font-size: 10pt; color: #333333; font-style: italic; line-height: 15pt; }

    {{-- test.hasq.org's database is a clone of real production donations — this PDF is
         generated from that data exactly like a real receipt would be, so without a loud,
         unmistakable mark it's indistinguishable from one. Drawn last (after the real
         content) so it sits on top, semi-transparent so the receipt underneath stays
         legible. --}}
    .test-watermark {
      position: absolute; top: 560pt; left: -180pt; width: 1460pt;
      text-align: center; font-family: 'DejaVu Sans', sans-serif; font-weight: bold;
      font-size: 150pt; letter-spacing: 10pt; color: rgba(185, 28, 28, 0.32);
      transform: rotate(-35deg);
    }
  </style>
</head>
<body>
  <img class="bg" src="{{ $bgImagePath }}">

  @php
    // Shared by all three donation emails (pending/invoice, partial-payment, fully-paid
    // receipt) — see DonationReceiptMail/DonationPendingMail/DonationPaymentReceiptMail's
    // own attachments(). Every caller passes these three explicitly except the original
    // fully-paid receipt path, which never had a pledge/partial concept at all — defaulting
    // pledgeAmount/totalPaid to $amount and outstandingBalance to 0 there reproduces exactly
    // what it already showed before this was added (a single amount, fully settled).
    $pledgeAmount = $pledgeAmount ?? $amount;
    $totalPaid = $totalPaid ?? $amount;
    $outstandingBalance = $outstandingBalance ?? 0;
    $titleText = $titleText ?? 'DONATION RECEIPT';
    $subtitleLabel = $subtitleLabel ?? 'WITH GRATITUDE';
  @endphp
  <div class="content">
    <div class="title">{{ $titleText }}</div>
    <div class="subtitle-row"><span class="line"></span><span class="label">{{ $subtitleLabel }}</span><span class="line"></span></div>

    <table class="pledge-summary">
      <tr>
        <td>
          <div class="label">Pledge Amount</div>
          <div class="value">{{ $currency }} {{ number_format($pledgeAmount, 2) }}</div>
        </td>
        <td>
          <div class="label">Paid So Far</div>
          <div class="value">{{ $currency }} {{ number_format($totalPaid, 2) }}</div>
        </td>
        <td>
          <div class="label">Amount Due</div>
          <div class="value">{{ $currency }} {{ number_format(max($outstandingBalance, 0), 2) }}</div>
        </td>
      </tr>
    </table>
    @if($outstandingBalance <= 0.004)
      <div class="pledge-status completed">&#10003; PLEDGE COMPLETED &mdash; PAID IN FULL</div>
    @elseif($totalPaid > 0)
      <div class="pledge-status partial">PARTIALLY PAID &mdash; BALANCE DUE</div>
    @else
      <div class="pledge-status unpaid">NOTHING PAID YET &mdash; BALANCE DUE</div>
    @endif

    <table class="meta-row">
      <tr>
        <td style="width:62%;">
          <div class="meta-fields">
            <div class="field-row"><span class="label">Received From</span><span class="value">{{ $donorName }}</span></div>
            <div class="field-row"><span class="label">Date</span><span class="value">{{ date('d/m/Y', strtotime($donationDate)) }}</span></div>
            <div class="field-row"><span class="label">Payment Method</span><span class="value">{{ $paymentMethod }}</span></div>
            @if(!empty($donorMobile))
            <div class="field-row"><span class="label">Telephone</span><span class="value">{{ $donorMobile }}</span></div>
            @endif
            @if(!empty($transactionId))
            <div class="field-row"><span class="label">Reference</span><span class="value">{{ $transactionId }}</span></div>
            @endif
          </div>
        </td>
        <td style="width:38%;">
          <div class="receipt-box">
            <div class="label">Receipt No.</div>
            <div class="number">{{ $receiptNumber }}</div>
          </div>
        </td>
      </tr>
    </table>

    <table class="items">
      <thead>
        <tr>
          <th>Description</th>
          <th class="amount-col">Amount ({{ $currency }})</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>{{ $eventName ? $eventName . ($purpose && $purpose !== 'Event Donation' ? ' — ' . $purpose : '') : ($purpose ?: 'General Donation') }}</td>
          <td class="amount">{{ number_format($amount, 2) }}</td>
        </tr>
        <tr class="total">
          <td>TOTAL</td>
          <td class="amount">{{ $currency }} {{ number_format($amount, 2) }}</td>
        </tr>
      </tbody>
    </table>

    <div class="thankyou">Thank you for your generous contribution.</div>
    <div class="thankyou-sub">
      Your support helps us continue our spiritual, cultural and community services.<br>
      May Lord Ganesha bless you and your family with health, happiness and prosperity.
    </div>

    <div class="footer-note">
      This receipt confirms a donation made to {{ rtrim($temple['legal_name'] ?: $temple['name'], '.') }}.<br>
      Please retain it for your records.
    </div>
  </div>

  @if(config('app.show_test_banner'))
  <div class="test-watermark">TEST ONLY</div>
  @endif
</body>
</html>
