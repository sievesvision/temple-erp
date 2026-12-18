<?php

namespace Tests\Feature;

use App\Models\LinklyTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Portal transaction view: donor details can always be corrected on a guest donation
 * (even once paid / taken on the EFT terminal), and an approved terminal payment still
 * offers Refund.
 */
class TransactionViewDonorAndRefundTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function event(): int
    {
        return DB::table('events')->insertGetId(['event_name' => 'View Test Event', 'event_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function eftDonation(int $eventId): int
    {
        return DB::table('donations_without_logins')->insertGetId([
            'event_id' => $eventId, 'donor_name' => 'Wrong Name', 'amount' => 101, 'email' => 'wrong@example.com', 'mobile' => '0400000000',
            'payment_method' => 'EFT Terminal', 'payment_status' => 'Paid', 'donation_status' => 'Completed', 'purpose' => 'General',
            'donation_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_an_admin_can_correct_the_donor_on_a_paid_eft_donation_without_touching_the_money(): void
    {
        $eventId = $this->event();
        $id = $this->eftDonation($eventId);

        $this->actingAs($this->admin())
            ->post(route('admin.donations.updateGuestDonor', $id), ['donor_name' => 'Right Name', 'email' => 'right@example.com', 'mobile' => '0411111111'])
            ->assertRedirect();

        $this->assertDatabaseHas('donations_without_logins', [
            'id' => $id, 'donor_name' => 'Right Name', 'email' => 'right@example.com', 'mobile' => '0411111111',
            'amount' => 101, 'payment_method' => 'EFT Terminal', 'payment_status' => 'Paid',
        ]);
    }

    public function test_saving_in_the_background_returns_the_new_details_as_json(): void
    {
        $id = $this->eftDonation($this->event());

        $this->actingAs($this->admin())
            ->postJson(route('admin.donations.updateGuestDonor', $id), ['donor_name' => 'Json Name', 'email' => '', 'mobile' => '0422222222'])
            ->assertOk()
            ->assertJson(['success' => true, 'donor_name' => 'Json Name', 'email' => null, 'mobile' => '0422222222']);
    }

    public function test_a_devotee_cannot_edit_donor_details(): void
    {
        $eventId = $this->event();
        $id = $this->eftDonation($eventId);
        $devotee = User::factory()->create(['role' => 'Devotee', 'mobile' => fake()->unique()->numerify('04########')]);

        $this->actingAs($devotee)->post(route('admin.donations.updateGuestDonor', $id), ['donor_name' => 'Hacked']);

        $this->assertDatabaseHas('donations_without_logins', ['id' => $id, 'donor_name' => 'Wrong Name']);
    }

    public function test_the_view_shows_edit_donor_and_refund_for_an_approved_terminal_payment(): void
    {
        $admin = $this->admin();
        $eventId = $this->event();
        $id = $this->eftDonation($eventId);
        $txn = LinklyTransaction::create([
            'pos_txn_ref' => 'EFT-OK-001', 'client_ref' => 'client-ok-1', 'linkly_session_id' => 'session-ok-1',
            'txn_type' => 'purchase', 'event_id' => $eventId, 'eft_terminal_id' => null,
            'donation_type' => 'guest', 'donation_id' => $id, 'amount' => 101.00, 'currency_code' => 'AUD',
            'status' => 'approved', 'initiated_by' => $admin->id,
        ]);

        $html = $this->actingAs($admin)->get(route('admin.events.portal', $eventId))->assertOk()->getContent();

        $this->assertStringContainsString(route('admin.donations.updateGuestDonor', $id), $html);
        // Refund sits on the transaction's own row actions (Pledges table), not in the view.
        $this->assertSame(1, substr_count($html, 'openEftRefundModal(' . $txn->id . ','));
    }

    public function test_a_card_payment_row_in_the_payments_table_offers_refund_for_that_payment(): void
    {
        $admin = $this->admin();
        $eventId = $this->event();
        $id = $this->eftDonation($eventId);
        $txn = LinklyTransaction::create([
            'pos_txn_ref' => 'EFT-OK-002', 'client_ref' => 'client-ok-2', 'linkly_session_id' => 'session-ok-2',
            'txn_type' => 'purchase', 'event_id' => $eventId, 'eft_terminal_id' => null,
            'donation_type' => 'guest', 'donation_id' => $id, 'amount' => 101.00, 'currency_code' => 'AUD',
            'status' => 'approved', 'initiated_by' => $admin->id,
        ]);
        DB::table('donation_payments')->insert([
            'donation_type' => 'guest', 'donation_id' => $id, 'amount' => 101, 'payment_method' => 'EFT Terminal',
            'payment_status' => 'Completed', 'linkly_transaction_id' => $txn->id, 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAs($admin)->get(route('admin.events.portal', $eventId))->assertOk()->getContent();

        // Once on the pledge row (single card payment) and once on the payment row.
        $this->assertSame(2, substr_count($html, 'openEftRefundModal(' . $txn->id . ','));
    }

    public function test_a_refund_row_says_which_donation_it_refunded(): void
    {
        $admin = $this->admin();
        $eventId = $this->event();
        $id = $this->eftDonation($eventId);
        $purchase = LinklyTransaction::create([
            'pos_txn_ref' => 'EFT-PUR-9', 'client_ref' => 'client-pur-9', 'linkly_session_id' => 'session-pur-9',
            'txn_type' => 'purchase', 'event_id' => $eventId, 'donation_type' => 'guest', 'donation_id' => $id,
            'amount' => 101.00, 'currency_code' => 'AUD', 'status' => 'approved', 'initiated_by' => $admin->id,
        ]);
        $refund = LinklyTransaction::create([
            'pos_txn_ref' => 'EFT-REF-9', 'client_ref' => 'client-ref-9', 'linkly_session_id' => 'session-ref-9',
            'txn_type' => 'refund', 'event_id' => $eventId, 'original_transaction_id' => $purchase->id,
            'amount' => 101.00, 'currency_code' => 'AUD', 'status' => 'approved', 'initiated_by' => $admin->id,
        ]);

        $html = $this->actingAs($admin)->get(route('admin.events.portal', $eventId))->assertOk()->getContent();

        $displayId = 'GD' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        $this->assertStringContainsString('Refund of ' . $displayId, $html);
        $this->assertStringContainsString('id="eftDetaillinkly' . $refund->id . '"', $html);
        $this->assertStringContainsString("ecSwitchModal(this, 'donationDetailguest" . $id . "')", $html);
        $this->assertStringContainsString('EFT-PUR-9', $html);
    }
}
