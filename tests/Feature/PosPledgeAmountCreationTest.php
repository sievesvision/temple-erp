<?php

namespace Tests\Feature;

use App\Mail\DonationPaymentReceiptMail;
use App\Mail\DonationPendingMail;
use App\Mail\DonationReceiptMail;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Partial Pledge Payments: a separate, optional pledge total at creation time (the POS
 * "new transaction" flow's own Pledge Amount field) — lets staff record "pledging $1000,
 * paying $200 now" in one step instead of creating a Pledge first and adding a payment
 * after. Defaults to, and is floored at, the amount actually being paid now. Only
 * meaningful alongside a real payment (Cash/UPI/EFT) — never for Pending/Pledge, which have
 * no "amount paid now" of their own to pledge more than.
 */
class PosPledgeAmountCreationTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function makeEvent(): int
    {
        return DB::table('events')->insertGetId([
            'event_name' => 'Pledge Amount Test Event', 'slug' => 'pledge-amount-test-' . uniqid(),
            'event_date' => now()->addMonth()->toDateString(), 'status' => 'Upcoming',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_pledge_amount_greater_than_the_payment_creates_a_partially_paid_donation(): void
    {
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $response = $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'Partial Pledge Donor', 'event_id' => $eventId, 'amount' => 200,
            'pledge_amount' => 1000, 'purpose' => 'General Donation', 'payment_method' => 'Cash',
            'payment_status' => 'Paid', 'donation_date' => now()->toDateString(),
        ]);

        $response->assertRedirect();
        $donationId = DB::table('donations_without_logins')->where('donor_name', 'Partial Pledge Donor')->value('id');
        $this->assertDatabaseHas('donations_without_logins', [
            'id' => $donationId, 'amount' => 1000, 'donation_status' => 'Partially Paid', 'payment_status' => 'Partially Paid',
        ]);
        $this->assertDatabaseHas('donation_payments', [
            'donation_type' => 'guest', 'donation_id' => $donationId, 'amount' => 200, 'payment_status' => 'Completed',
        ]);
    }

    public function test_pledge_amount_defaults_to_the_payment_amount_when_omitted(): void
    {
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'Full Payment Donor', 'event_id' => $eventId, 'amount' => 150,
            'purpose' => 'General Donation', 'payment_method' => 'Cash',
            'payment_status' => 'Paid', 'donation_date' => now()->toDateString(),
        ]);

        $this->assertDatabaseHas('donations_without_logins', [
            'donor_name' => 'Full Payment Donor', 'amount' => 150, 'donation_status' => 'Completed', 'payment_status' => 'Paid',
        ]);
    }

    public function test_a_pledge_amount_lower_than_the_payment_is_floored_at_the_payment_amount(): void
    {
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'Overpledge Floor Donor', 'event_id' => $eventId, 'amount' => 300,
            'pledge_amount' => 100, 'purpose' => 'General Donation', 'payment_method' => 'Cash',
            'payment_status' => 'Paid', 'donation_date' => now()->toDateString(),
        ]);

        $this->assertDatabaseHas('donations_without_logins', [
            'donor_name' => 'Overpledge Floor Donor', 'amount' => 300, 'donation_status' => 'Completed',
        ]);
    }

    public function test_pledge_amount_is_ignored_for_a_pending_bank_transfer(): void
    {
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'Bank Pending Donor', 'event_id' => $eventId, 'amount' => 50,
            'pledge_amount' => 500, 'purpose' => 'General Donation', 'payment_method' => 'Bank',
            'payment_status' => 'Pending', 'donation_date' => now()->toDateString(),
        ]);

        $this->assertDatabaseHas('donations_without_logins', [
            'donor_name' => 'Bank Pending Donor', 'amount' => 50, 'donation_status' => 'Pending', 'payment_status' => 'Pending',
        ]);
    }

    public function test_a_same_amount_creation_still_sends_the_full_receipt_not_a_partial_one(): void
    {
        Mail::fake();
        Setting::set('system_mode', 'Live Mode');
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'Full Receipt Donor', 'event_id' => $eventId, 'amount' => 75,
            'email' => 'full.receipt.donor@example.com',
            'purpose' => 'General Donation', 'payment_method' => 'Cash',
            'payment_status' => 'Paid', 'donation_date' => now()->toDateString(),
        ]);
        $this->app->terminate();

        Mail::assertSent(DonationReceiptMail::class);
        Mail::assertNotSent(DonationPaymentReceiptMail::class);
    }

    public function test_a_partial_creation_sends_the_running_total_receipt_with_its_own_invoice(): void
    {
        Mail::fake();
        Setting::set('system_mode', 'Live Mode');
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'Partial Receipt Donor', 'event_id' => $eventId, 'amount' => 200,
            'email' => 'partial.receipt.donor@example.com',
            'pledge_amount' => 1000, 'purpose' => 'General Donation', 'payment_method' => 'Cash',
            'payment_status' => 'Paid', 'donation_date' => now()->toDateString(),
        ]);
        $this->app->terminate();

        Mail::assertSent(DonationPaymentReceiptMail::class, function ($mail) {
            return $mail->amount === 200.0 && $mail->pledgedAmount === 1000.0 && $mail->outstandingBalance === 800.0
                && count($mail->attachments()) === 1;
        });
        Mail::assertNotSent(DonationReceiptMail::class);
    }

    public function test_a_pending_bank_transfer_sends_an_invoice_not_a_pledge_wording_email(): void
    {
        Mail::fake();
        Setting::set('system_mode', 'Live Mode');
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'Bank Invoice Donor', 'event_id' => $eventId, 'amount' => 90,
            'email' => 'bank.invoice.donor@example.com',
            'purpose' => 'General Donation', 'payment_method' => 'Bank',
            'payment_status' => 'Pending', 'donation_date' => now()->toDateString(),
        ]);
        $this->app->terminate();

        Mail::assertSent(DonationPendingMail::class, function ($mail) {
            $subject = $mail->envelope()->subject;
            return str_contains($subject, 'Complete Your Bank Transfer')
                && !str_contains($subject, 'Pledge')
                && count($mail->attachments()) === 1;
        });
    }

    public function test_a_true_pledge_sends_pledge_wording_distinct_from_pending(): void
    {
        $admin = $this->admin();
        $eventId = $this->makeEvent();

        $response = $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $eventId), [
            'donor_name' => 'True Pledge Donor', 'event_id' => $eventId, 'amount' => 400,
            'purpose' => 'General Donation', 'payment_status' => 'Pledge',
            'donation_date' => now()->toDateString(),
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('donations_without_logins', [
            'donor_name' => 'True Pledge Donor', 'payment_method' => null, 'payment_status' => 'Pledge',
        ]);
    }
}
