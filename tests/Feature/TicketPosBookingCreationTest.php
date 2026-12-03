<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Pooja;
use App\Models\Priest;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Phase E of the Pooja Bookings plan: Archana tickets and pooja bookings each get their
 * own main-menu panel on the Ticket POS (never mixed in one grid), each with its own
 * category tabs grouping its items into labeled sections. Tapping a pooja tile opens a
 * booking-details popup (date/time/priest/devotee/payment); tapping an Archana ticket
 * tile still opens the existing quantity popup. Both post through admin.bookings.store /
 * the ticket order endpoint respectively. See the plan's own Tests section.
 */
class TicketPosBookingCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function activePooja(): Pooja
    {
        return Pooja::create([
            'pooja_name' => 'POS Test Archana',
            'pooja_fee' => 45,
            'duration' => '15',
            'status' => 'Active',
            'online_allowed' => false,
        ]);
    }

    private function activePriest(): Priest
    {
        $user = User::factory()->create(['role' => 'Priest']);

        return Priest::create([
            'priest_id' => 'PRIEST' . $user->id,
            'user_id' => $user->id,
            'employment_status' => 'Active',
        ]);
    }

    public function test_archana_and_new_booking_are_separate_views_in_the_top_bar(): void
    {
        $admin = $this->admin();
        $pooja = $this->activePooja();

        $response = $this->actingAs($admin)->get(route('admin.tickets.pos'));

        $response->assertOk();
        $response->assertDontSee('posBookPoojaBtn', false);
        $response->assertSee('data-view="archana"', false);
        $response->assertSee('data-view="new-booking"', false);
        $response->assertSee('data-menu="archana"', false);
        $response->assertSee('id="posNewBookingPane"', false);
        $response->assertSee('class="nb-pooja"', false);
        $response->assertSee($pooja->pooja_name);
    }

    public function test_the_pooja_list_is_grouped_by_category_with_search_and_a_custom_option(): void
    {
        $admin = $this->admin();
        $pooja = $this->activePooja();
        foreach (['Festivals', 'Sponsored Abishekams'] as $i => $category) {
            Pooja::create(['pooja_name' => 'Cat Pooja ' . $i, 'category' => $category, 'pooja_fee' => 10, 'status' => 'Active', 'online_allowed' => false]);
        }

        $response = $this->actingAs($admin)->get(route('admin.tickets.pos'));

        $response->assertOk();
        $response->assertSee('id="nbPoojaSearch"', false);
        $response->assertSee('data-cat="Festivals"', false);
        $response->assertSee('data-cat="Sponsored Abishekams"', false);
        $response->assertSee('Custom pooja');
        $response->assertSee($pooja->pooja_name);
    }

    public function test_pooja_tiles_and_the_custom_pooja_tile_are_hidden_without_bookings_add_permission(): void
    {
        RolePermission::where('role', 'Committee')->where('resource', 'bookings')->update(['can_add' => false]);
        $committee = User::factory()->create(['role' => 'Committee', 'mobile' => fake()->unique()->numerify('04########')]);
        $this->activePooja();

        $response = $this->actingAs($committee)->get(route('admin.tickets.pos'));

        $response->assertOk();
        // Bare substrings like 'pos-item-tile-pooja' or 'Custom Pooja' would also match the
        // page's own static CSS rule / JS comments (always present, regardless of whether
        // any tile uses them) — check for actual rendered tile markup instead.
        $response->assertDontSee('id="posNewBookingPane"', false);
        $response->assertDontSee('data-view="new-booking"', false);
        $response->assertDontSee('class="nb-pooja"', false);
    }

    public function test_the_ticket_pos_booking_form_creates_a_confirmed_booking_via_ajax(): void
    {
        $admin = $this->admin();
        $this->activePriest();
        $pooja = $this->activePooja();

        $response = $this->actingAs($admin)->postJson(route('admin.bookings.store'), [
            'pooja_id' => $pooja->pooja_id,
            'booking_date' => now()->addDay()->toDateString(),
            'booking_time' => '10:00:00',
            'devotee_name' => 'POS Devotee',
            'devotee_mobile' => '0488112233',
            'devotee_email' => 'pos.devotee@example.com',
            'payment_method' => 'Cash',
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
        $booking = Booking::first();
        $this->assertNotNull($booking);
        $this->assertSame('Confirmed', $booking->booking_status);
    }

    public function test_the_booking_form_has_a_participant_details_field_and_it_is_saved(): void
    {
        $admin = $this->admin();
        $this->activePriest();
        $pooja = $this->activePooja();

        $response = $this->actingAs($admin)->get(route('admin.tickets.pos'));
        $response->assertOk();
        $response->assertSee('id="nbNotes"', false);

        $response = $this->actingAs($admin)->postJson(route('admin.bookings.store'), [
            'pooja_id' => $pooja->pooja_id,
            'booking_date' => now()->addDay()->toDateString(),
            'booking_time' => '10:00:00',
            'devotee_name' => 'POS Devotee',
            'devotee_mobile' => '0488112244',
            'devotee_email' => 'pos.devotee2@example.com',
            'payment_method' => 'Cash',
            'participant_details' => "Ravi Kumar — Bharadwaja gothram, Rohini nakshatram\nMeena Kumar — same gothram, Chitra nakshatram",
        ]);

        $response->assertOk();
        $booking = Booking::first();
        $this->assertNotNull($booking);
        $this->assertStringContainsString('Bharadwaja gothram', $booking->participant_details);
        $this->assertStringContainsString('Chitra nakshatram', $booking->participant_details);
    }
}
