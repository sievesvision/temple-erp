<?php

namespace App\Services;

use App\Mail\DonationPaymentReceiptMail;
use App\Mail\DonationPendingMail;
use App\Mail\DonationReceiptMail;
use App\Models\DonationPayment;
use App\Models\Event;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class DonationReceiptService
{
    /**
     * Build the send()/sendPendingNotice() payload for a Stripe row, accounting for the
     * different column shapes between the guest ('donations_without_logins') and
     * devotee-linked ('donations') tables. Shared by the checkout success/webhook
     * handlers and the stale-pending reconciliation command.
     */
    public static function payloadForRow(string $table, $donation): array
    {
        if ($table === 'donations') {
            $devoteeUser = DB::table('devotees')
                ->join('users', 'devotees.user_id', '=', 'users.id')
                ->where('devotees.devotee_id', $donation->devotee_id)
                ->select('users.name', 'users.email', 'users.mobile')
                ->first();

            return [
                'donor_name' => $devoteeUser->name ?? 'Devotee',
                'donor_email' => $devoteeUser->email ?? null,
                'donor_mobile' => $devoteeUser->mobile ?? null,
                'amount' => $donation->amount,
                'payment_method' => 'Stripe',
                'purpose' => $donation->remarks ?: $donation->purpose,
                'event_id' => $donation->event_id,
                'donation_date' => $donation->donation_date,
                'transaction_id' => $donation->transaction_id,
                'receipt_number' => self::receiptNumber('D', $donation->id),
            ];
        }

        return [
            'donor_name' => $donation->donor_name,
            'donor_email' => $donation->email,
            'donor_mobile' => $donation->mobile ?? null,
            'amount' => $donation->amount,
            'payment_method' => 'Stripe',
            'purpose' => $donation->purpose_details ?? $donation->purpose,
            'event_id' => $donation->event_id,
            'donation_date' => $donation->donation_date,
            'transaction_id' => $donation->transaction_id,
            'receipt_number' => self::receiptNumber('G', $donation->id),
        ];
    }

    /**
     * A human-facing receipt number — there's no dedicated sequential-number column, so this
     * derives a stable one from the donation's own primary key, prefixed by which table it
     * came from (D = devotee-linked 'donations', G = guest 'donations_without_logins') since
     * both tables auto-increment independently and would otherwise collide on the same number.
     */
    public static function receiptNumber(string $prefix, $donationId): string
    {
        return $prefix . '-' . str_pad((string) $donationId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Send the official donation receipt/notification email — used once a donation is
     * confirmed 'Paid' (immediately for Stripe, or once an admin approves a Bank/Cash
     * donation). See sendPendingNotice() for the earlier, unconfirmed-donation email.
     */
    public static function send(array $donation, bool $ccCoordinators = true): void
    {
        self::dispatch($donation, function (bool $isDonorCopy, ?string $eventName) use ($donation) {
            return new DonationReceiptMail(
                donorName: $donation['donor_name'] ?? 'Devotee',
                donorMobile: $donation['donor_mobile'] ?? null,
                amount: (float) ($donation['amount'] ?? 0),
                currency: $donation['currency'] ?? Setting::get('currency_code', 'AUD'),
                paymentMethod: $donation['payment_method'] ?? 'N/A',
                purpose: $donation['purpose'] ?? null,
                eventName: $eventName,
                donationDate: $donation['donation_date'] ?? now()->toDateString(),
                transactionId: $donation['transaction_id'] ?? null,
                receiptNumber: $donation['receipt_number'] ?? null,
                isDonorCopy: $isDonorCopy,
            );
        }, $ccCoordinators);
    }

    /**
     * Sent immediately when a Bank Transfer or Cash at Temple donation is first submitted,
     * while it still sits 'Pending' — reminds the donor what to do next (bank details, or
     * visit the temple counter). The official receipt still only goes out via send() once
     * an admin confirms the money was actually received; this is a separate, earlier email.
     */
    public static function sendPendingNotice(array $donation): void
    {
        // An explicit null payment_method IS the Pledge signal (DonationPendingMail/its view
        // key the Pledge wording off === null) — `?? 'N/A'` used to swallow it, so a pledge
        // got the generic "Cash at Temple" email. Only a missing key falls back to 'N/A'.
        $paymentMethod = array_key_exists('payment_method', $donation) ? $donation['payment_method'] : 'N/A';
        $event = !empty($donation['event_id']) ? Event::find($donation['event_id']) : null;
        $bankDetails = $event ? [
            'account_name' => $event->effectiveDonationAccountName(),
            'bank_name' => $event->effectiveDonationBankName(),
            'bsb' => $event->effectiveDonationBsb(),
            'account_number' => $event->effectiveDonationAccountNumber(),
        ] : null;

        self::dispatch($donation, function (bool $isDonorCopy, ?string $eventName) use ($donation, $paymentMethod, $bankDetails) {
            return new DonationPendingMail(
                donorName: $donation['donor_name'] ?? 'Devotee',
                amount: (float) ($donation['amount'] ?? 0),
                currency: $donation['currency'] ?? Setting::get('currency_code', 'AUD'),
                paymentMethod: $paymentMethod,
                purpose: $donation['purpose'] ?? null,
                eventName: $eventName,
                donationDate: $donation['donation_date'] ?? now()->toDateString(),
                transactionId: $donation['transaction_id'] ?? null,
                isDonorCopy: $isDonorCopy,
                receiptNumber: $donation['receipt_number'] ?? null,
                bankDetails: $bankDetails,
            );
        }, true);
    }

    /**
     * Partial Pledge Payments: sent for one installment that does NOT, by itself, finish
     * paying off the pledge — amount received this time, running total paid, and what's
     * still outstanding. The payment that DOES bring the outstanding balance to zero keeps
     * using send() (today's existing full receipt) instead — see sendForInstallment()
     * below, the one place that decides which of the two a given payment gets.
     */
    public static function sendPaymentReceipt(array $payment): void
    {
        self::dispatch($payment, function (bool $isDonorCopy, ?string $eventName) use ($payment) {
            return new DonationPaymentReceiptMail(
                donorName: $payment['donor_name'] ?? 'Devotee',
                amount: (float) ($payment['amount'] ?? 0),
                currency: $payment['currency'] ?? Setting::get('currency_code', 'AUD'),
                paymentMethod: $payment['payment_method'] ?? 'N/A',
                purpose: $payment['purpose'] ?? null,
                eventName: $eventName,
                paymentDate: $payment['payment_date'] ?? now()->toDateString(),
                transactionId: $payment['transaction_id'] ?? null,
                pledgedAmount: (float) ($payment['pledged_amount'] ?? 0),
                totalPaid: (float) ($payment['total_paid'] ?? 0),
                outstandingBalance: (float) ($payment['outstanding_balance'] ?? 0),
                receiptNumber: $payment['receipt_number'] ?? null,
                isDonorCopy: $isDonorCopy,
            );
        }, true);
    }

    /**
     * The one place that decides which email a just-confirmed installment gets — the full
     * "fully paid" receipt (send(), unchanged) once it brings the outstanding balance to
     * zero, or the new running-total sendPaymentReceipt() otherwise. Shared by every entry
     * point that can confirm a payment against an existing pledge (admin portal Add
     * Payment, POS completion, the per-payment Confirm action, and the EFT Terminal
     * completion handlers in CbaSciController/DonationController) so none of them can drift
     * on which email a donor gets. A non-Completed payment (still Pending) gets neither —
     * sendPendingNotice() already covers that, called separately by whichever path records
     * a Pending payment in the first place.
     */
    public static function sendForInstallment(string $donationType, DonationPayment $payment): void
    {
        if ($payment->payment_status !== 'Completed') {
            return;
        }

        $table = $donationType === 'devotee' ? 'donations' : 'donations_without_logins';
        if ($donationType === 'devotee') {
            $donation = DB::table('donations')
                ->join('devotees', 'donations.devotee_id', '=', 'devotees.devotee_id')
                ->join('users', 'devotees.user_id', '=', 'users.id')
                ->where('donations.id', $payment->donation_id)
                ->select('donations.*', 'users.name as donor_name', 'users.email', 'users.mobile')
                ->first();
            $receiptPrefix = 'D';
        } else {
            $donation = DB::table($table)->where('id', $payment->donation_id)->first();
            $receiptPrefix = 'G';
        }
        // Checked before touching any field on $donation — a devotee donation whose
        // devotee/user record can't be joined (deleted account, bad data, or simply no
        // devotee_id, as a synthetic/test row might have) must not crash the whole request
        // over an email that was always best-effort anyway.
        if (!$donation) {
            return;
        }
        $purpose = $donationType === 'devotee'
            ? ($donation->remarks ?: ($donation->purpose ?? null))
            : ($donation->purpose_details ?? ($donation->purpose ?? null));

        $totalPaid = DonationPaymentService::totalPaid($donationType, $payment->donation_id);
        $outstanding = DonationPaymentService::outstandingBalance($donationType, $payment->donation_id);

        if ($outstanding <= 0.004) {
            self::send([
                'donor_name' => $donation->donor_name,
                'donor_email' => $donation->email,
                'donor_mobile' => $donation->mobile,
                'amount' => $donation->amount,
                'payment_method' => $donation->payment_method,
                'purpose' => $purpose,
                'event_id' => $donation->event_id,
                'donation_date' => $donation->donation_date,
                'transaction_id' => $payment->transaction_id,
                'receipt_number' => self::receiptNumber($receiptPrefix, $payment->donation_id),
            ]);
            return;
        }

        self::sendPaymentReceipt([
            'donor_name' => $donation->donor_name,
            'donor_email' => $donation->email,
            'donor_mobile' => $donation->mobile,
            'amount' => $payment->amount,
            'payment_method' => $payment->payment_method,
            'purpose' => $purpose,
            'event_id' => $donation->event_id,
            'payment_date' => $payment->received_at ? $payment->received_at->toDateString() : now()->toDateString(),
            'transaction_id' => $payment->transaction_id,
            'pledged_amount' => $donation->amount,
            'total_paid' => $totalPaid,
            'outstanding_balance' => $outstanding,
            'receipt_number' => self::receiptNumber($receiptPrefix, $payment->donation_id) . '-' . $payment->id,
        ]);
    }

    /**
     * Shared pipeline for both donation emails: resolves the donor address and the
     * event/coordinator CC list, respects the testing-mode email gate (so donations made
     * while testing don't spam real donors/coordinators), then builds and sends whichever
     * mailable the caller's factory returns. If there's no donor email at all, the
     * coordinator list (if any) becomes the primary recipient instead, so a donation
     * without a donor email still generates a notification.
     */
    private static function dispatch(array $donation, \Closure $mailableFactory, bool $ccCoordinators = true): void
    {
        $systemMode = Setting::get('system_mode', 'Testing Mode');
        $emailHandling = Setting::get('testing_email_handling', 'Do Not Send Emails');

        if ($systemMode === 'Testing Mode' && $emailHandling !== 'Send Emails') {
            return;
        }

        $donorEmail = trim((string) ($donation['donor_email'] ?? ''));
        $donorEmail = filter_var($donorEmail, FILTER_VALIDATE_EMAIL) ? $donorEmail : null;

        $eventName = null;
        $coordinatorEmails = [];

        if ($ccCoordinators) {
            if (!empty($donation['event_id'])) {
                $event = Event::find($donation['event_id']);
                if ($event) {
                    $eventName = $event->event_name;
                    $coordinatorEmails = $event->coordinatorEmailList();
                }
            }

            if (empty($coordinatorEmails)) {
                $coordinatorEmails = self::parseEmailList(Setting::get('donation_coordinator_emails', ''));
            }
        } elseif (!empty($donation['event_id'])) {
            // Still resolve the event name for the receipt body even when not CC'ing anyone.
            $eventName = Event::find($donation['event_id'])->event_name ?? null;
        }

        if (!$donorEmail && empty($coordinatorEmails)) {
            return;
        }

        $mailable = $mailableFactory((bool) $donorEmail, $eventName);

        // Deferred to run after the HTTP response is already on its way to the browser —
        // the SMTP round-trip (often 1-2s) must never make a clerk wait before the POS lets
        // them move to the next donation. No queue worker is required for this: Laravel runs
        // afterResponse() closures from the terminating-callback hook in the same request,
        // just after the response bytes are flushed to the client.
        dispatch(function () use ($donorEmail, $coordinatorEmails, $mailable) {
            try {
                if ($donorEmail) {
                    Mail::to($donorEmail)->cc($coordinatorEmails)->send($mailable);
                } else {
                    Mail::to($coordinatorEmails)->send($mailable);
                }
            } catch (\Throwable $e) {
                // A failed donation email must never block a donation — but it is logged, so
                // "the donor didn't get their receipt" can be checked instead of guessed.
                \Illuminate\Support\Facades\Log::warning('Donation email failed: ' . $e->getMessage(), [
                    'mail' => get_class($mailable),
                    'to_donor' => (bool) $donorEmail,
                    'cc_count' => count($coordinatorEmails),
                ]);
            }
        })->afterResponse();
    }

    private static function parseEmailList(?string $value): array
    {
        if (!$value) {
            return [];
        }

        return collect(explode(',', $value))
            ->map(fn ($email) => trim($email))
            ->filter(fn ($email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();
    }
}
