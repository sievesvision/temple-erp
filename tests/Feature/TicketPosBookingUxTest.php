<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The counter's booking screens (Dec 2026 redesign): New booking in three steps with the
 * "priest agreed now / ask later" choice, the Bookings week with its status filters, the
 * payment sheet (cash with change and keypad, card on the terminal, bank transfer), and a
 * real success popup rather than the corner toast.
 */
class TicketPosBookingUxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function page()
    {
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        return $this->actingAs($admin)->get(route('admin.tickets.pos'));
    }

    public function test_new_booking_has_the_three_steps_and_the_priest_choice(): void
    {
        $response = $this->page();

        $response->assertOk();
        $response->assertSee('id="nbMonth"', false);
        $response->assertSee('id="nbSlots"', false);
        $response->assertSee('id="nbPriests"', false);
        $response->assertSee('id="nbDevoteeSearch"', false);
        $response->assertSee('name="nbConfirm" value="now"', false);
        $response->assertSee('name="nbConfirm" value="later"', false);
        $response->assertDontSee('id="bookPoojaModal"', false);
    }

    public function test_the_bookings_week_has_status_filters_and_a_details_panel(): void
    {
        $response = $this->page();

        $response->assertSee('id="bkWeek"', false);
        $response->assertSee('data-filter="awaiting"', false);
        $response->assertSee('data-filter="to_collect"', false);
        $response->assertSee('data-filter="paid"', false);
        $response->assertSee('id="bkPanel"', false);
        $response->assertSee('id="bkEditSheet"', false);
    }

    public function test_the_payment_sheet_offers_cash_card_and_bank_with_a_keypad(): void
    {
        $response = $this->page();

        $response->assertSee('id="bkPaySheet"', false);
        $response->assertSee('data-method="Cash"', false);
        $response->assertSee('data-method="EFT Terminal"', false);
        $response->assertSee('data-method="Bank Transfer"', false);
        $response->assertSee('id="bkKeypad"', false);
        $response->assertSee('Change to give');
        // Card pays the existing booking on the terminal rather than creating a new one.
        $response->assertSee("body.set('existing_booking_id', b.id)", false);
    }

    public function test_the_ticket_method_buttons_use_card_cash_bank_terms_in_one_row(): void
    {
        $response = $this->page();

        $response->assertSee("Cash: 'Cash', 'Bank Transfer': 'Bank', 'EFT Terminal': 'Card'", false);
        $response->assertSee('class="pos-method-row pos-method-row-equal" id="posMethodRow"', false);
        $response->assertDontSee('<select name="payment_method"', false);
    }

    public function test_finishing_shows_a_dismissible_popup_not_just_the_corner_toast(): void
    {
        $response = $this->page();

        $response->assertSee('id="bookingSuccessModal"', false);
        $response->assertSee('id="bookingSuccessMessage"', false);
        $response->assertSee('id="bookingSuccessReceipt"', false);
        $response->assertDontSee('id="bookingSuccessModal" data-bs-backdrop="static"', false);
    }
}
