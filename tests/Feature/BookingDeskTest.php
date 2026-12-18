<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Pooja;
use App\Models\Priest;
use App\Models\User;
use App\Services\BookingSlots;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The counter's booking flow (Dec 2026 redesign): a booking is either confirmed on the
 * spot (the priest agreed in person or by phone) and paid straight away, or held as
 * Pending until the priest/office confirms; payment is only taken on a confirmed booking.
 * The counter can change or cancel a Pending booking, never a confirmed one. Slots come
 * from the office's weekly pattern and blocks (Operations › Slots & blocks).
 */
class BookingDeskTest extends TestCase
{
    private User $admin;
    private Pooja $pooja;
    private Priest $priest;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
        $this->pooja = Pooja::create(['pooja_name' => 'Desk Test Poojai', 'pooja_fee' => 101, 'duration' => '60', 'status' => 'Active', 'online_allowed' => false, 'category' => 'Sponsored Poojas']);
        $priestUser = User::factory()->create(['role' => 'Priest', 'name' => 'Desk Priest', 'mobile' => fake()->unique()->numerify('04########')]);
        $this->priest = Priest::create(['priest_id' => 'DESKP1', 'user_id' => $priestUser->id, 'employment_status' => 'Active']);
        $this->date = now()->next('Tuesday')->toDateString();
    }

    private function asAdmin()
    {
        return $this->actingAs($this->admin)->withSession(['active_role' => 'Admin']);
    }

    private function book(array $overrides = [])
    {
        return $this->asAdmin()->postJson(route('admin.booking-desk.store'), array_merge([
            'pooja_id' => $this->pooja->pooja_id,
            'booking_date' => $this->date,
            'booking_time' => '10:00',
            'priest_id' => $this->priest->priest_id,
            'confirm' => 'later',
            'devotee_name' => 'Devi Murugan',
            'devotee_mobile' => '0412345671',
            'devotee_email' => 'devi@example.com',
        ], $overrides));
    }

    public function test_ask_later_holds_the_booking_as_pending_and_unpaid(): void
    {
        $this->book()->assertOk()->assertJsonPath('booking.status', 'awaiting');

        $booking = Booking::firstOrFail();
        $this->assertSame('Pending', $booking->booking_status);
        $this->assertSame('Pending', $booking->payment_status);
        $this->assertSame('DESKP1', $booking->priest_id);
    }

    public function test_priest_agreed_confirms_now_and_needs_a_named_priest(): void
    {
        $this->book(['confirm' => 'now', 'priest_id' => null])->assertStatus(422);

        $this->book(['confirm' => 'now'])->assertOk()->assertJsonPath('booking.status', 'to_collect');
        $booking = Booking::firstOrFail();
        $this->assertSame('Confirmed', $booking->booking_status);
        $this->assertStringContainsString('confirmed verbally with Desk Priest', DB::table('booking_status_logs')->where('booking_id', $booking->booking_id)->value('remarks'));
    }

    public function test_payment_is_only_taken_on_a_confirmed_booking(): void
    {
        $this->book();
        $booking = Booking::firstOrFail();

        $this->asAdmin()->postJson(route('admin.booking-desk.pay', $booking->booking_id), ['payment_method' => 'Cash'])
            ->assertStatus(422)->assertJsonFragment(['success' => false]);

        $this->asAdmin()->postJson(route('admin.booking-desk.confirm', $booking->booking_id))->assertOk();
        $this->asAdmin()->postJson(route('admin.booking-desk.pay', $booking->booking_id), ['payment_method' => 'Cash'])
            ->assertOk()->assertJsonPath('booking.status', 'paid');

        $booking->refresh();
        $this->assertSame('Paid', $booking->payment_status);
        $this->assertSame('Cash', $booking->payment_method);
        $this->assertSame('Paid', DB::table('booking_payments')->where('booking_id', $booking->booking_id)->value('status'));
    }

    public function test_the_counter_can_change_or_cancel_a_pending_booking_but_not_a_confirmed_one(): void
    {
        $this->book();
        $booking = Booking::firstOrFail();

        $this->asAdmin()->postJson(route('admin.booking-desk.update', $booking->booking_id), ['booking_date' => $this->date, 'booking_time' => '14:00', 'participant_details' => 'Kasyapa gothram'])
            ->assertOk();
        $booking->refresh();
        $this->assertSame('14:00:00', $booking->booking_time);
        $this->assertSame('Kasyapa gothram', $booking->participant_details);

        $this->asAdmin()->postJson(route('admin.booking-desk.confirm', $booking->booking_id))->assertOk();
        $this->asAdmin()->postJson(route('admin.booking-desk.update', $booking->booking_id), ['booking_time' => '15:00'])->assertStatus(422);
        $this->asAdmin()->postJson(route('admin.booking-desk.cancel', $booking->booking_id))->assertStatus(422);
        $this->assertSame('Confirmed', $booking->fresh()->booking_status);
    }

    public function test_cancelling_a_pending_booking(): void
    {
        $this->book();
        $booking = Booking::firstOrFail();
        $this->asAdmin()->postJson(route('admin.booking-desk.cancel', $booking->booking_id))->assertOk();
        $this->assertSame('Cancelled', $booking->fresh()->booking_status);
    }

    public function test_closed_weekdays_and_office_blocks_cannot_be_booked(): void
    {
        $weekly = BookingSlots::weekly();
        $weekly[2] = []; // Tuesdays closed
        BookingSlots::saveWeekly($weekly);
        $this->book()->assertStatus(422)->assertJsonFragment(['success' => false]);

        $weekly[2] = BookingSlots::DEFAULT_TIMES;
        BookingSlots::saveWeekly($weekly);
        DB::table('booking_blocks')->insert(['start_date' => $this->date, 'end_date' => $this->date, 'start_time' => '09:30:00', 'end_time' => '10:30:00', 'reason' => 'Festival', 'created_at' => now(), 'updated_at' => now()]);
        $this->book()->assertStatus(422)->assertJsonPath('message', 'Blocked by the office: Festival.');

        $this->book(['booking_time' => '11:00'])->assertOk();
    }

    public function test_the_day_shows_slot_states_and_who_is_free(): void
    {
        DB::table('booking_blocks')->insert(['start_date' => $this->date, 'end_date' => $this->date, 'start_time' => '12:00:00', 'end_time' => '13:00:00', 'reason' => 'Lunch', 'created_at' => now(), 'updated_at' => now()]);
        $this->book(['confirm' => 'now']);

        $slots = collect($this->asAdmin()->getJson(route('admin.booking-desk.day', ['date' => $this->date, 'pooja_id' => $this->pooja->pooja_id]))->assertOk()->json('slots'))->keyBy('time');
        $this->assertSame('full', $slots['10:00']['state']);
        $this->assertSame('blocked', $slots['12:00']['state']);
        $this->assertSame('Lunch', $slots['12:00']['note']);
        $this->assertSame('few', $slots['14:00']['state']);
        $this->assertSame('free', $slots['14:00']['priests'][0]['state']);
    }

    public function test_the_week_groups_bookings_by_counter_status(): void
    {
        $this->book();
        $this->book(['booking_time' => '14:00', 'confirm' => 'now']);

        $res = $this->asAdmin()->getJson(route('admin.booking-desk.week', ['start' => $this->date]))->assertOk();
        $res->assertJsonPath('counts.awaiting', 1)->assertJsonPath('counts.to_collect', 1);
        $this->assertCount(7, $res->json('days'));
    }

    public function test_a_card_payment_on_an_existing_booking_marks_it_paid_instead_of_creating_one(): void
    {
        $this->book(['confirm' => 'now']);
        $booking = Booking::firstOrFail();

        $id = app(\App\Http\Controllers\BookingController::class)->createBookingFromLedgerMeta([
            'record_type' => 'pooja_booking', 'existing_booking_id' => $booking->booking_id, 'created_by_user_id' => $this->admin->id,
        ], 'RRN123');

        $this->assertSame($booking->booking_id, $id);
        $this->assertSame(1, Booking::count());
        $this->assertSame('Paid', $booking->fresh()->payment_status);
        $this->assertSame('EFT Terminal', $booking->fresh()->payment_method);
    }

    public function test_slots_page_saves_the_weekly_pattern_and_lists_conflicts_before_blocking(): void
    {
        $this->asAdmin()->get(route('admin.booking-slots.index'))->assertOk()->assertSee('Weekly slots')->assertSee('Block a date or time');

        $this->asAdmin()->post(route('admin.booking-slots.weekly'), [
            'slots' => ['1' => ['09:00', '10:00']],
            'slot_minutes' => 60, 'min_notice_hours' => 2, 'max_days_ahead' => 30,
        ])->assertRedirect(route('admin.booking-slots.index'));
        $this->assertSame(['09:00', '10:00'], BookingSlots::weekly()[1]);
        $this->assertSame([], BookingSlots::weekly()[2]);
        $this->assertSame(30, BookingSlots::maxDaysAhead());

        BookingSlots::saveWeekly([2 => BookingSlots::DEFAULT_TIMES]);
        $this->book();
        $this->asAdmin()->post(route('admin.booking-slots.blocks.store'), ['start_date' => $this->date, 'all_day' => 1, 'reason' => 'Festival'])
            ->assertSessionHas('block_conflicts');
        $this->assertSame(0, DB::table('booking_blocks')->count());

        $this->asAdmin()->post(route('admin.booking-slots.blocks.store'), ['start_date' => $this->date, 'all_day' => 1, 'reason' => 'Festival', 'confirm_conflicts' => 1]);
        $this->assertSame(1, DB::table('booking_blocks')->count());
    }

    public function test_the_counter_has_bookings_and_new_booking_views_and_no_ticket_categories(): void
    {
        $res = $this->asAdmin()->get(route('admin.tickets.pos'))->assertOk();
        $res->assertSee('data-view="bookings"', false)
            ->assertSee('data-view="new-booking"', false)
            ->assertSee('id="posNewBookingPane"', false)
            ->assertSee('id="bkPaySheet"', false)
            ->assertSee('Priest agreed just now')
            ->assertSee('Ask the priest later')
            ->assertSee('Desk Test Poojai')
            ->assertDontSee('pos-category-tabs" data-menu="archana"', false);
    }

    public function test_the_portal_opens_on_the_week_view_with_a_list_alternative(): void
    {
        $this->asAdmin()->get(route('admin.bookings.index'))->assertOk()->assertSee('id="pbWeek"', false)->assertDontSee('id="bookingsTable"', false);
        $this->asAdmin()->get(route('admin.bookings.index', ['view' => 'list']))->assertOk()->assertSee('id="bookingsTable"', false);
    }

    public function test_signed_in_pages_carry_the_session_timer_and_keep_alive_works(): void
    {
        $this->asAdmin()->get(route('admin.bookings.index'))->assertSee('session-timeout.js', false);
        $this->asAdmin()->getJson(route('session.keep-alive'))->assertOk()->assertJson(['ok' => true]);
    }

    public function test_an_expired_session_gets_401_on_background_requests(): void
    {
        $this->getJson(route('session.keep-alive'))->assertStatus(401);
        $this->getJson(route('admin.booking-desk.week'))->assertStatus(401);
    }
}
