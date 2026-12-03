<?php

namespace Tests\Feature;

use App\Models\Pooja;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The counter's navigation (Dec 2026 redesign): a navy top bar with one switch between
 * the counter's jobs — Archana & tickets, Bookings, New booking — and Till / Terminal /
 * Account on the right. Every view is a full pane swapped by the bar (no popups for Till
 * or terminal settings); the Account item is a flyout with a confirm-gated logout.
 * (File name kept from the earlier right-hand rail it replaces.)
 */
class TicketPosSideNavTest extends TestCase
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

    public function test_the_top_bar_switches_between_the_counters_jobs(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertOk();
        $response->assertSee('id="posSideNav"', false);
        $response->assertSee('data-view="archana"', false);
        $response->assertSee('data-view="bookings"', false);
        $response->assertSee('data-view="new-booking"', false);
        $response->assertSee('data-view="till"', false);
        $response->assertSee('id="posEftSettingsTopbarBtn"', false);
        $response->assertSee('id="posNavUserBtn"', false);
        $response->assertSee('id="posToCollectBadge"', false);
        $response->assertDontSee('id="settleTillModal"', false);
        $response->assertDontSee('id="posSideNavToggle"', false);
    }

    public function test_the_user_flyout_holds_a_confirm_gated_logout(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertSee('id="posUserFlyout"', false);
        $response->assertSee('id="posLogoutLink"', false);
        $response->assertSee("confirm('Log out of the POS?')", false);
    }

    public function test_the_till_view_renders_the_cash_settlement_pane_inline_not_in_a_modal(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertSee('id="posTillPane"', false);
        $response->assertSee('id="posTillPaneBody"', false);
        $response->assertSee('Last settled:');
    }

    public function test_booking_views_are_absent_without_bookings_permission(): void
    {
        foreach (['view', 'add', 'edit'] as $action) {
            RolePermission::where('role', 'Committee')->where('resource', 'bookings')->update(['can_' . $action => false]);
        }
        $committee = User::factory()->create(['role' => 'Committee', 'mobile' => fake()->unique()->numerify('04########')]);

        $response = $this->actingAs($committee)->get(route('admin.tickets.pos'));

        $response->assertOk();
        $response->assertDontSee('data-view="bookings"', false);
        $response->assertDontSee('data-view="new-booking"', false);
        $response->assertDontSee('id="bkPaySheet"', false);
    }

    public function test_the_pooja_portal_link_is_not_in_the_nav(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertDontSee('>Portal<', false);
        $response->assertDontSee('title="Pooja Portal"', false);
    }

    public function test_eft_terminal_settings_is_its_own_view_with_a_loading_spinner(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertSee('data-view="eft-settings"', false);
        $response->assertSee('id="posEftSettingsPane"', false);
        $response->assertSee('id="posEftSettingsFrame"', false);
        $response->assertSee('id="posEftSettingsLoading"', false);
        $response->assertSee('class="pos-iframe-loading active"', false);
        $response->assertSee('bi-credit-card-2-front-fill', false);
        $response->assertDontSee('id="eftSettingsModalOverlay"', false);
        $response->assertDontSee('eft_terminal_icon.png', false);
    }

    public function test_the_archana_view_has_its_title_and_a_ticket_search(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertSee('id="posViewHeaderTitle"', false);
        $response->assertSee('Archana &amp; tickets', false);
        $response->assertSee('id="posItemsSearch"', false);
        $response->assertSee('Terminal Settings');
        $response->assertSee('Transactions');
    }
}
