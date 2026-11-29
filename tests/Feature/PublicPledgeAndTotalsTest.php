<?php

namespace Tests\Feature;

use App\Mail\DonationPendingMail;
use App\Models\Setting;
use App\Models\User;
use App\Services\CashSettlementService;
use App\Services\DonationPaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * v3.7.0 — the public donation pages record a Pledge (paid later by bank transfer or at the
 * POS), with online Stripe payment offered alongside only when enabled; and every report
 * counts a Pledge / Partially Paid donation correctly (App\Services\DonationTotals):
 * received money in "paid", what's still owed in "pending".
 */
class PublicPledgeAndTotalsTest extends TestCase
{
    private function makeEvent(array $extra = []): int
    {
        return DB::table('events')->insertGetId($extra + [
            'event_name' => 'Pledge Totals Event', 'slug' => 'pledge-totals-' . uniqid(),
            'event_date' => now()->addMonth()->toDateString(), 'status' => 'Upcoming',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function guestRow(int $eventId, string $status, float $amount, ?string $method): int
    {
        $id = DB::table('donations_without_logins')->insertGetId([
            'event_id' => $eventId, 'donor_name' => "Donor $status $amount", 'amount' => $amount, 'purpose' => 'General',
            'payment_method' => $method, 'payment_status' => $status === 'Pledge' ? 'Pledge' : $status,
            'donation_status' => $status === 'Paid' ? 'Completed' : 'Pending',
            'donation_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($status === 'Paid') {
            DonationPaymentService::recordPayment('guest', $id, ['amount' => $amount, 'payment_method' => $method, 'payment_status' => 'Completed']);
        } elseif ($status === 'Pending') {
            DonationPaymentService::recordPayment('guest', $id, ['amount' => $amount, 'payment_method' => $method, 'payment_status' => 'Pending']);
        }
        return $id;
    }

    public function test_a_public_pledge_is_stored_as_a_pledge_with_no_payment(): void
    {
        $eventId = $this->makeEvent();

        $this->post(route('donate.without.login'), [
            'donor_name' => 'Web Pledger', 'event_id' => $eventId, 'amount' => 300,
            'purpose' => 'General Donation', 'payment_method' => 'Pledge',
        ])->assertRedirect()->assertSessionHas('success_donation');

        $row = DB::table('donations_without_logins')->where('donor_name', 'Web Pledger')->first();
        $this->assertSame('Pledge', $row->payment_status);
        $this->assertNull($row->payment_method);
        $this->assertSame('Pending', $row->donation_status);
        $this->assertSame('public', $row->source_channel);
        $this->assertSame(0, DB::table('donation_payments')->where('donation_type', 'guest')->where('donation_id', $row->id)->count());
    }

    public function test_the_pledge_email_uses_pledge_wording_and_the_events_own_bank_account(): void
    {
        Mail::fake();
        Setting::set('system_mode', 'Live Mode');
        Setting::set('donation_bsb', '064 000');
        $eventId = $this->makeEvent(['donation_bsb' => '064 173', 'donation_account_number' => '10858022']);

        $this->post(route('donate.without.login'), [
            'donor_name' => 'Mail Pledger', 'email' => 'mail.pledger@example.com', 'event_id' => $eventId,
            'amount' => 120, 'purpose' => 'General Donation', 'payment_method' => 'Pledge',
        ]);
        $this->app->terminate();

        Mail::assertSent(DonationPendingMail::class, function ($mail) {
            return $mail->paymentMethod === null
                && $mail->bankDetails['bsb'] === '064 173'
                && $mail->bankDetails['account_number'] === '10858022'
                && str_contains($mail->envelope()->subject, 'Pledge Received');
        });
    }

    public function test_public_event_page_is_pledge_only_when_stripe_is_off(): void
    {
        Setting::set('stripe_enabled', '0');
        $slug = DB::table('events')->where('event_id', $this->makeEvent())->value('slug');

        $html = $this->get('/events/' . $slug)->assertOk()->getContent();

        $this->assertStringContainsString('Record my pledge', $html);
        $this->assertMatchesRegularExpression('/name="payment_method"[^>]*value="Pledge"/', $html);
        $this->assertStringNotContainsString('data-method="Bank"', $html);
        $this->assertStringNotContainsString('data-method="Cash"', $html);
        $this->assertStringNotContainsString('data-method="Stripe"', $html);
    }

    public function test_public_event_page_offers_pledge_or_stripe_when_stripe_is_on(): void
    {
        Setting::set('stripe_enabled', '1');
        $slug = DB::table('events')->where('event_id', $this->makeEvent())->value('slug');

        $html = $this->get('/events/' . $slug)->assertOk()->getContent();

        $this->assertStringContainsString('data-method="Pledge"', $html);
        $this->assertStringContainsString('data-method="Stripe"', $html);
        $this->assertStringNotContainsString('data-method="Bank"', $html);
    }

    public function test_an_eft_overpayment_raises_the_pledge_so_every_report_agrees(): void
    {
        $eventId = $this->makeEvent();
        $id = $this->guestRow($eventId, 'Pledge', 100, null);
        DonationPaymentService::recordPayment('guest', $id, ['amount' => 130, 'payment_method' => 'EFT Terminal', 'payment_status' => 'Completed'], true);

        $row = DB::table('donations_without_logins')->find($id);
        $this->assertEqualsWithDelta(130, $row->amount, 0.001);
        $this->assertSame('Paid', $row->payment_status);

        $summary = $this->actingAs($this->admin())->get(route('admin.events.portal', $eventId))->assertOk()->viewData('summary');
        $settle = CashSettlementService::paymentMethodBreakdown('event', $eventId);
        $this->assertEqualsWithDelta(130, $summary['paid_total'], 0.001);
        $this->assertEqualsWithDelta(130, $summary['method_totals']['EFT Terminal'], 0.001);
        $this->assertEqualsWithDelta(130, $settle['total'], 0.001);
        $this->assertEqualsWithDelta(0, $summary['pending_total'], 0.001);
    }

    public function test_console_totals_count_received_and_outstanding_for_pledges(): void
    {
        $eventId = $this->makeEvent();
        $this->guestRow($eventId, 'Paid', 100, 'Cash');            // received 100 cash
        $this->guestRow($eventId, 'Pending', 50, 'Bank');          // owed 50
        $this->guestRow($eventId, 'Pledge', 200, null);            // owed 200
        $partial = $this->guestRow($eventId, 'Pledge', 300, null); // becomes partially paid
        DonationPaymentService::recordPayment('guest', $partial, ['amount' => 120, 'payment_method' => 'Bank', 'payment_status' => 'Completed']);
        $this->assertSame('Partially Paid', DB::table('donations_without_logins')->find($partial)->payment_status);

        $summary = $this->actingAs($this->admin())->get(route('admin.events.portal', $eventId))->assertOk()->viewData('summary');

        $this->assertEqualsWithDelta(220, $summary['paid_total'], 0.001);      // 100 + 120
        $this->assertSame(2, $summary['paid_count']);
        $this->assertEqualsWithDelta(430, $summary['pending_total'], 0.001);   // 50 + 200 + 180
        $this->assertSame(3, $summary['pending_count']);
        $this->assertEqualsWithDelta(100, $summary['method_totals']['Cash'], 0.001);
        $this->assertEqualsWithDelta(120, $summary['method_totals']['Bank Transfer'], 0.001);

        $pending = CashSettlementService::pendingSummary('event', $eventId, CashSettlementService::currentPeriodTransactions('event', $eventId));
        $this->assertSame(3, $pending['count']);
        $this->assertEqualsWithDelta(430, $pending['total'], 0.001);
    }
}
