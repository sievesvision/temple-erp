<?php

namespace Tests\Feature;

use App\Models\DonationPayment;
use App\Models\User;
use App\Services\DonationPaymentService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A pledge can never be paid past its total: pending payments hold their share when a new
 * payment is recorded, and Confirm/Approve refuse a pending payment that is no longer
 * owed. Also: donor details corrected on the POS while taking a payment are saved.
 */
class PledgeOverpaymentGuardTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function makeEvent(): int
    {
        return DB::table('events')->insertGetId([
            'event_name' => 'Overpayment Guard Event', 'slug' => 'overpay-guard-' . uniqid(),
            'event_date' => now()->addMonth()->toDateString(), 'status' => 'Upcoming',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A 4000 donation whose bank transfer is still waiting for confirmation (donation #213's shape). */
    private function pendingBankDonation(int $eventId, float $amount = 4000): array
    {
        $id = DB::table('donations_without_logins')->insertGetId([
            'event_id' => $eventId, 'donor_name' => 'kk', 'email' => 'kk@example.com', 'amount' => $amount, 'purpose' => 'General',
            'payment_method' => 'Bank', 'payment_status' => 'Pending', 'donation_status' => 'Pending',
            'donation_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $payment = DonationPaymentService::recordPayment('guest', $id, ['amount' => $amount, 'payment_method' => 'Bank', 'payment_status' => 'Pending']);

        return [$id, $payment];
    }

    public function test_cash_cannot_be_taken_against_a_pledge_already_covered_by_a_pending_bank_payment(): void
    {
        $admin = $this->admin();
        [$id] = $this->pendingBankDonation($this->makeEvent());

        $response = $this->actingAs($admin)->postJson(route('admin.donations.completeGuestPayment', $id), [
            'amount' => 501, 'payment_method' => 'Cash', 'payment_status' => 'Completed',
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('pending payment', $response->json('message'));
        $this->assertSame(1, DonationPayment::where('donation_type', 'guest')->where('donation_id', $id)->count());
    }

    public function test_a_payment_up_to_what_is_left_after_pending_payments_is_still_allowed(): void
    {
        [$id] = $this->pendingBankDonation($this->makeEvent(), 1000);
        DB::table('donations_without_logins')->where('id', $id)->update(['amount' => 1500]);

        $payment = DonationPaymentService::recordPayment('guest', $id, ['amount' => 500, 'payment_method' => 'Cash', 'payment_status' => 'Completed']);
        $this->assertEquals(500.00, (float) $payment->amount);

        $this->expectException(\RuntimeException::class);
        DonationPaymentService::recordPayment('guest', $id, ['amount' => 0.01, 'payment_method' => 'Cash', 'payment_status' => 'Completed']);
    }

    public function test_confirming_a_pending_payment_that_would_overpay_the_pledge_is_refused(): void
    {
        $admin = $this->admin();
        [$id, $pending] = $this->pendingBankDonation($this->makeEvent());
        // Money that arrived another way before the bank transfer was checked (legacy data).
        DonationPayment::create([
            'donation_type' => 'guest', 'donation_id' => $id, 'amount' => 1502,
            'payment_method' => 'Cash', 'payment_status' => 'Completed', 'received_at' => now(),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.donations.confirmPayment', $pending->id));

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('donation_payments', ['id' => $pending->id, 'payment_status' => 'Pending']);
        $this->assertEquals(1502.00, DonationPaymentService::totalPaid('guest', $id));
    }

    public function test_approve_guest_donation_is_refused_when_it_would_overpay(): void
    {
        $admin = $this->admin();
        [$id, $pending] = $this->pendingBankDonation($this->makeEvent(), 100);
        DonationPayment::create([
            'donation_type' => 'guest', 'donation_id' => $id, 'amount' => 100,
            'payment_method' => 'Cash', 'payment_status' => 'Completed', 'received_at' => now(),
        ]);
        DB::table('donations_without_logins')->where('id', $id)->update(['payment_status' => 'Pending']);

        $response = $this->actingAs($admin)->post(route('admin.donations.approveGuest', $id));

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('donation_payments', ['id' => $pending->id, 'payment_status' => 'Pending']);
    }

    public function test_a_pending_payment_can_be_cancelled_which_frees_its_share_for_the_real_payment(): void
    {
        $admin = $this->admin();
        [$id, $pending] = $this->pendingBankDonation($this->makeEvent(), 1000);

        $this->actingAs($admin)->post(route('admin.donations.cancelPendingPayment', $pending->id))->assertSessionHas('success');
        $this->assertDatabaseHas('donation_payments', ['id' => $pending->id, 'payment_status' => 'Cancelled']);

        $this->actingAs($admin)->postJson(route('admin.donations.completeGuestPayment', $id), [
            'amount' => 1000, 'payment_method' => 'Cash', 'payment_status' => 'Completed',
        ])->assertOk();
        $this->assertDatabaseHas('donations_without_logins', ['id' => $id, 'donation_status' => 'Completed']);
        $this->assertEquals(1000.00, DonationPaymentService::totalPaid('guest', $id));
    }

    public function test_the_event_console_shows_a_cancel_button_for_pending_payments(): void
    {
        $admin = $this->admin();
        $eventId = $this->makeEvent();
        [, $pending] = $this->pendingBankDonation($eventId, 1000);

        $response = $this->actingAs($admin)->get(route('admin.events.portal', $eventId));

        $response->assertOk();
        $response->assertSee(route('admin.donations.cancelPendingPayment', $pending->id), false);
    }

    public function test_donor_details_changed_on_the_pos_while_taking_a_payment_are_saved(): void
    {
        $admin = $this->admin();
        $eventId = $this->makeEvent();
        $id = DB::table('donations_without_logins')->insertGetId([
            'event_id' => $eventId, 'donor_name' => 'kk', 'email' => 'kk@example.com', 'amount' => 1001, 'purpose' => 'General',
            'payment_method' => null, 'payment_status' => 'Pledge', 'donation_status' => 'Pending',
            'donation_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->postJson(route('admin.donations.completeGuestPayment', $id), [
            'amount' => 500, 'payment_method' => 'Cash', 'payment_status' => 'Completed',
            'donor_name' => 'Kumaran K', 'email' => 'kumaran@example.com', 'mobile' => '0400111222',
        ])->assertOk();

        $this->assertDatabaseHas('donations_without_logins', [
            'id' => $id, 'donor_name' => 'Kumaran K', 'email' => 'kumaran@example.com', 'mobile' => '0400111222',
        ]);
        $this->assertDatabaseHas('audit_logs', ['event_id' => $eventId, 'action' => "Updated donor details on guest donation #{$id} from the POS: name 'kk' → 'Kumaran K', email 'kk@example.com' → 'kumaran@example.com', mobile '' → '0400111222'"]);
    }

    public function test_a_blank_name_or_a_refused_payment_does_not_change_the_donor(): void
    {
        $admin = $this->admin();
        [$id] = $this->pendingBankDonation($this->makeEvent());

        // Refused (pledge already covered by the pending bank payment): nothing changes.
        $this->actingAs($admin)->postJson(route('admin.donations.completeGuestPayment', $id), [
            'amount' => 10, 'payment_method' => 'Cash', 'payment_status' => 'Completed', 'donor_name' => 'Someone Else',
        ])->assertStatus(422);
        $this->assertDatabaseHas('donations_without_logins', ['id' => $id, 'donor_name' => 'kk']);

        DB::table('donations_without_logins')->where('id', $id)->update(['amount' => 5000]);
        $this->actingAs($admin)->postJson(route('admin.donations.completeGuestPayment', $id), [
            'amount' => 10, 'payment_method' => 'Cash', 'payment_status' => 'Completed', 'donor_name' => '',
        ])->assertOk();
        $this->assertDatabaseHas('donations_without_logins', ['id' => $id, 'donor_name' => 'kk']);
    }
}
