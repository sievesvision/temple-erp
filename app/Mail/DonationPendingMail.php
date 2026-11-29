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
 * Sent immediately when a Bank Transfer or Cash at Temple donation is first submitted,
 * while it still sits unconfirmed — a reminder of what to do next (transfer to the bank
 * details, or bring the offering to the temple counter). This is distinct from
 * DonationReceiptMail, the official receipt sent only once an admin confirms the money
 * was actually received.
 */
class DonationPendingMail extends Mailable
{
    use Queueable, SerializesModels;

    public $donorName;
    public $amount;
    public $currency;
    public $paymentMethod;
    public $purpose;
    public $eventName;
    public $donationDate;
    public $transactionId;
    public $isDonorCopy;
    public $receiptNumber;
    /** Account the donor should transfer to — the event's own override when it has one. */
    public $bankDetails;

    public function __construct($donorName, $amount, $currency, $paymentMethod, $purpose, $eventName, $donationDate, $transactionId, $isDonorCopy = true, $receiptNumber = null, ?array $bankDetails = null)
    {
        $this->bankDetails = $bankDetails ?? [
            'account_name' => Setting::get('donation_account_name', ''),
            'bank_name' => Setting::get('donation_bank_name', ''),
            'bsb' => Setting::get('donation_bsb', ''),
            'account_number' => Setting::get('donation_account_number', ''),
        ];
        $this->donorName = $donorName;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->paymentMethod = $paymentMethod;
        $this->purpose = $purpose;
        $this->eventName = $eventName;
        $this->donationDate = $donationDate;
        $this->transactionId = $transactionId;
        $this->isDonorCopy = $isDonorCopy;
        $this->receiptNumber = $receiptNumber ?? DonationReceiptService::receiptNumber('P', now()->timestamp);
    }

    public function envelope(): Envelope
    {
        $templeName = Setting::get('temple_name', 'SRI SELVA VINAYAKAR KOYIL (GANESHA TEMPLE)');
        // A committed Bank/Cash amount awaiting confirmation is NOT a Pledge (which has no
        // payment method chosen at all, see $paymentMethod === null below) — the two must
        // never share wording, or a donor who transferred money reads as if nothing had
        // been promised yet.
        $subject = match (true) {
            $this->paymentMethod === 'Bank' => 'Complete Your Bank Transfer - ' . $templeName,
            $this->paymentMethod === null => 'Pledge Received - ' . $templeName,
            default => 'Donation Submitted - ' . $templeName,
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.donation_pending',
            with: [
                'temple' => Setting::templeBranding(),
                'bank' => $this->bankDetails,
            ],
        );
    }

    /**
     * Invoice attached to every transaction, not just a fully paid one — nothing has been
     * confirmed yet at this point, so Paid So Far is always 0 and Amount Due is the full
     * amount; see donation_receipt_pdf.blade.php's own shared "Pledge Summary" block for
     * how that's rendered consistently across every one of these three Mailables.
     */
    public function attachments(): array
    {
        $pdfData = [
            'temple' => Setting::templeBranding(),
            'bgImagePath' => public_path('images/donation_receipt_bg.png'),
            'titleText' => 'DONATION INVOICE',
            'subtitleLabel' => $this->paymentMethod === null ? 'PLEDGE RECEIVED' : 'AWAITING CONFIRMATION',
            'donorName' => $this->donorName,
            'donorMobile' => null,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'paymentMethod' => $this->paymentMethod === 'Bank' ? 'Bank Transfer' : ($this->paymentMethod === null ? 'Pledge — no payment method yet' : 'Cash at Temple'),
            'purpose' => $this->purpose,
            'eventName' => $this->eventName,
            'donationDate' => $this->donationDate,
            'transactionId' => $this->transactionId,
            'receiptNumber' => $this->receiptNumber,
            'pledgeAmount' => $this->amount,
            'totalPaid' => 0,
            'outstandingBalance' => $this->amount,
        ];

        $pdf = Pdf::loadView('emails.donation_receipt_pdf', $pdfData)
            ->setPaper([0, 0, 1102, 1427], 'portrait');
        $filename = 'Donation-Invoice-' . date('Ymd', strtotime($this->donationDate)) . '.pdf';

        return [
            Attachment::fromData(fn () => $pdf->output(), $filename)
                ->withMime('application/pdf'),
        ];
    }
}
