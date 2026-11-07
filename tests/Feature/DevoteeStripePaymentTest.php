<?php

namespace Tests\Feature;

use App\Http\Controllers\DevoteeController;
use App\Models\Devotee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * UPI removal: the devotee pooja-booking "Pay Now" and membership "Subscribe Now" flows
 * used to be a UPI QR code page that trusted the devotee's own "I've paid" click with no
 * actual payment verification — replaced with real Stripe Checkout. These tests cover what
 * doesn't require a live Stripe connection: the booking-creation payment_method validator,
 * the graceful fallback when Stripe isn't configured (as in this test environment), and
 * confirmDevoteeStripePayment() — the authoritative confirmation shared by the success page
 * and the Stripe webhook — called directly with synthetic metadata, the same way Stripe
 * itself would deliver it.
 */
class DevoteeStripePaymentTest extends TestCase
{
    private function devoteeUser(): array
    {
        $user = User::factory()->create(['role' => 'Devotee', 'mobile' => fake()->unique()->numerify('04########')]);
        $devotee = Devotee::create(['user_id' => $user->id, 'verified' => 1]);
        return [$user, $devotee];
    }

    private function activePooja(): int
    {
        return DB::table('poojas')->insertGetId([
            'pooja_name' => 'Stripe Test Pooja', 'pooja_fee' => 100, 'status' => 'Active',
            'online_allowed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_booking_payment_method_no_longer_accepts_upi_or_razorpay(): void
    {
        [$user, $devotee] = $this->devoteeUser();
        $poojaId = $this->activePooja();

        $response = $this->actingAs($user)->post(route('devotee.book-pooja.post'), [
            'bookings' => [[
                'pooja_id' => $poojaId, 'booking_date' => now()->addDay()->toDateString(),
                'booking_time' => '10:00:00', 'booking_type' => 'Offline', 'priest_option' => 'auto',
            ]],
            'payment_method' => 'UPI',
        ]);

        $response->assertSessionHasErrors('payment_method');
    }

    public function test_booking_payment_method_accepts_stripe_and_redirects_to_payment(): void
    {
        [$user, $devotee] = $this->devoteeUser();
        $poojaId = $this->activePooja();

        $response = $this->actingAs($user)->post(route('devotee.book-pooja.post'), [
            'bookings' => [[
                'pooja_id' => $poojaId, 'booking_date' => now()->addDay()->toDateString(),
                'booking_time' => '10:00:00', 'booking_type' => 'Offline', 'priest_option' => 'auto',
            ]],
            'payment_method' => 'Stripe',
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('/devotee/payment', $response->headers->get('Location'));
        $this->assertDatabaseHas('pooja_bookings', [
            'devotee_id' => $devotee->devotee_id, 'payment_method' => 'Stripe',
            'payment_status' => 'Pending', 'booking_status' => 'Pending',
        ]);
    }

    public function test_payment_page_rejects_a_booking_that_is_already_paid(): void
    {
        [$user, $devotee] = $this->devoteeUser();
        $bookingId = DB::table('pooja_bookings')->insertGetId([
            'devotee_id' => $devotee->devotee_id, 'pooja_id' => $this->activePooja(),
            'booking_date' => now()->addDay()->toDateString(), 'booking_time' => '10:00:00',
            'booking_type' => 'Offline', 'amount' => 100, 'total_amount' => 100,
            'payment_method' => 'Stripe', 'payment_status' => 'Paid', 'booking_status' => 'Confirmed',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Guards against a stale "Pay Now" link / back-button navigation starting a second
        // charge for a booking that's already settled.
        $response = $this->actingAs($user)->get(route('devotee.payment', ['type' => 'pooja', 'booking_ids' => $bookingId]));

        $response->assertRedirect(route('devotee.dashboard'));
        $response->assertSessionHas('error');
    }

    public function test_confirm_devotee_stripe_payment_marks_the_booking_paid_and_confirmed(): void
    {
        [$user, $devotee] = $this->devoteeUser();
        $bookingId = DB::table('pooja_bookings')->insertGetId([
            'devotee_id' => $devotee->devotee_id, 'pooja_id' => $this->activePooja(),
            'booking_date' => now()->addDay()->toDateString(), 'booking_time' => '10:00:00',
            'booking_type' => 'Offline', 'amount' => 100, 'total_amount' => 100,
            'payment_method' => 'Stripe', 'payment_status' => 'Pending', 'booking_status' => 'Pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('booking_payments')->insert([
            'booking_id' => $bookingId, 'payment_method' => 'Stripe', 'transaction_id' => 'TESTSESSION1',
            'amount' => 100, 'status' => 'Pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $metadata = ['flow' => 'devotee_payment', 'devotee_payment_type' => 'pooja', 'booking_ids' => (string) $bookingId, 'devotee_id' => (string) $devotee->devotee_id, 'devotee_user_id' => (string) $user->id];
        $result = app(DevoteeController::class)->confirmDevoteeStripePayment($metadata, 'cs_test_session_123');

        $this->assertTrue($result['success']);
        $this->assertDatabaseHas('pooja_bookings', ['booking_id' => $bookingId, 'payment_status' => 'Paid', 'booking_status' => 'Confirmed']);
        $this->assertDatabaseHas('booking_payments', ['booking_id' => $bookingId, 'status' => 'Paid']);
        $this->assertDatabaseHas('booking_status_logs', ['booking_id' => $bookingId, 'status_to' => 'Confirmed']);
    }

    public function test_confirm_devotee_stripe_payment_is_idempotent_for_the_same_session(): void
    {
        [$user, $devotee] = $this->devoteeUser();
        $bookingId = DB::table('pooja_bookings')->insertGetId([
            'devotee_id' => $devotee->devotee_id, 'pooja_id' => $this->activePooja(),
            'booking_date' => now()->addDay()->toDateString(), 'booking_time' => '10:00:00',
            'booking_type' => 'Offline', 'amount' => 100, 'total_amount' => 100,
            'payment_method' => 'Stripe', 'payment_status' => 'Pending', 'booking_status' => 'Pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $metadata = ['flow' => 'devotee_payment', 'devotee_payment_type' => 'pooja', 'booking_ids' => (string) $bookingId, 'devotee_id' => (string) $devotee->devotee_id];
        app(DevoteeController::class)->confirmDevoteeStripePayment($metadata, 'cs_test_session_dup');
        app(DevoteeController::class)->confirmDevoteeStripePayment($metadata, 'cs_test_session_dup');

        // Exactly one "Confirmed" status log — the second call (e.g. the webhook firing
        // after the success page already processed it) must not double up.
        $this->assertSame(1, DB::table('booking_status_logs')->where('booking_id', $bookingId)->where('status_to', 'Confirmed')->count());
    }

    public function test_confirm_devotee_stripe_payment_activates_a_membership_using_the_real_price_column(): void
    {
        [$user, $devotee] = $this->devoteeUser();
        $membershipId = DB::table('memberships')->insertGetId([
            'membership_name' => 'Gold', 'price' => 250, 'status' => 'Active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $metadata = ['flow' => 'devotee_payment', 'devotee_payment_type' => 'membership', 'membership_id' => (string) $membershipId, 'devotee_id' => (string) $devotee->devotee_id];
        $result = app(DevoteeController::class)->confirmDevoteeStripePayment($metadata, 'cs_test_membership_1');

        $this->assertTrue($result['success']);
        $this->assertDatabaseHas('devotees', ['devotee_id' => $devotee->devotee_id, 'membership_id' => $membershipId]);
    }
}
