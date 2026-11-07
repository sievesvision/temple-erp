<?php

namespace App\Mail;

use App\Models\Setting;
use App\Services\DonationReceiptService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Partial Pledge Payments: sent for one installment that does NOT, by itself, finish
 * paying off a pledge — distinct from DonationReceiptMail (the "fully paid" receipt, sent
 * instead once an installment brings the outstanding balance to zero — see
 * DonationReceiptService::sendForInstallment()). Carries its own PDF invoice (every
 * transaction gets one, not just the final one) showing this payment's own amount plus the
 * running Pledge Amount/Paid So Far/Amount Due — see attachments() and the shared
 * donation_receipt_pdf.blade.php view's "Pledge Summary" block.
 */
class DonationPaymentReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public $donorName;
    public $amount;
    public $currency;
    public $paymentMethod;
    public $purpose;
    public $eventName;
    public $paymentDate;
    public $transactionId;
    public $pledgedAmount;
    public $totalPaid;
    public $outstandingBalance;
    public $receiptNumber;
    public $isDonorCopy;

    public function __construct($donorName, $amount, $currency, $paymentMethod, $purpose, $eventName, $paymentDate, $transactionId, $pledgedAmount, $totalPaid, $outstandingBalance, $isDonorCopy = true, $receiptNumber = null)
    {
        $this->donorName = $donorName;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->paymentMethod = $paymentMethod;
        $this->purpose = $purpose;
        $this->eventName = $eventName;
        $this->paymentDate = $paymentDate;
        $this->transactionId = $transactionId;
        $this->pledgedAmount = $pledgedAmount;
        $this->totalPaid = $totalPaid;
        $this->outstandingBalance = $outstandingBalance;
        $this->receiptNumber = $receiptNumber ?? DonationReceiptService::receiptNumber('P', now()->timestamp);
        $this->isDonorCopy = $isDonorCopy;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Payment Received Toward Your Pledge - ' . Setting::get('temple_name', 'SRI SELVA VINAYAKAR KOYIL (GANESHA TEMPLE)'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.donation_payment_receipt',
            with: [
                'temple' => Setting::templeBranding(),
            ],
        );
    }

    /**
     * Invoice attached to every transaction, not just the completing one — see
     * DonationReceiptMail::attachments()' identical pattern. $amount here is deliberately
     * just THIS payment (the item line), while pledgeAmount/totalPaid/outstandingBalance
     * carry the running pledge totals into the shared "Pledge Summary" block.
     */
    public function attachments(): array
    {
        $pdfData = [
            'temple' => Setting::templeBranding(),
            'bgImagePath' => public_path('images/donation_receipt_bg.png'),
            'titleText' => 'DONATION INVOICE',
            'subtitleLabel' => 'PAYMENT RECEIVED — BALANCE DUE',
            'donorName' => $this->donorName,
            'donorMobile' => null,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'paymentMethod' => $this->paymentMethod,
            'purpose' => $this->purpose,
            'eventName' => $this->eventName,
            'donationDate' => $this->paymentDate,
            'transactionId' => $this->transactionId,
            'receiptNumber' => $this->receiptNumber,
            'pledgeAmount' => $this->pledgedAmount,
            'totalPaid' => $this->totalPaid,
            'outstandingBalance' => $this->outstandingBalance,
        ];

        $pdf = Pdf::loadView('emails.donation_receipt_pdf', $pdfData)
            ->setPaper([0, 0, 1102, 1427], 'portrait');
        $filename = 'Donation-Invoice-' . date('Ymd', strtotime($this->paymentDate)) . '.pdf';

        return [
            Attachment::fromData(fn () => $pdf->output(), $filename)
                ->withMime('application/pdf'),
        ];
    }
}
