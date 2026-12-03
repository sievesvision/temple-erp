<?php

namespace Tests\Feature;

use App\Models\EftTerminal;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use Tests\TestCase;

/**
 * The Ticket Console's Settings (POS payment-method override) and Logs panes — added for
 * parity with the Event Console, which already has both. See TicketController::
 * updateSettings()/ticketPaymentMethodsOverride() and manageTickets()'s $ticketLogs query.
 */
class TicketConsoleSettingsAndLogsTest extends TestCase
{
    private function adminUser(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    public function test_ticket_console_shows_settings_and_logs_panes(): void
    {
        $response = $this->actingAs($this->adminUser())->get('/admin/pooja/portal');

        $response->assertOk();
        $response->assertSee('pane-settings', false);
        $response->assertSee('pane-logs', false);
        $response->assertSee('Payment Methods for Ticket POS');
    }

    // The Settings pane holds a per-computer terminal picker — saved only in localStorage on
    // the browser that used it, never sent to the server, so two POS computers can each be
    // pointed at a different terminal (see the localStorage key 'ticketPosEftTerminalId',
    // shared with the actual POS page at ticket-pos.blade.php). It deliberately doesn't show
    // Paired/Not paired status (that was a separate display, rendered once at page load and
    // never refreshed, so it went stale the moment a terminal was paired/unpaired elsewhere
    // without a reload) — the EFT Terminal Settings pane is the one place that status is
    // ever shown, since it self-heals against mx51 on every open.
    public function test_settings_pane_lists_terminals_and_has_a_per_computer_picker(): void
    {
        EftTerminal::factory()->create(['key' => 'counter-2', 'label' => 'Ticket Counter 2']);

        $response = $this->actingAs($this->adminUser())->get('/admin/pooja/portal');

        $response->assertOk();
        $response->assertSee('This Computer', false);
        $response->assertSee('thisComputerTerminalSelect', false);
        $response->assertSee('ticketPosEftTerminalId', false);
        $response->assertSee('Ticket Counter 2');
    }

    public function test_saving_a_custom_payment_method_override_changes_the_pos_page(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)->post('/admin/tickets/settings', [
            'payment_methods' => ['Cash'],
        ])->assertRedirect();

        $this->assertSame('["Cash"]', Setting::get('ticket_payment_methods_override'));

        $pos = $this->actingAs($admin)->get('/admin/tickets/pos');
        $pos->assertOk();
        $pos->assertSee('"Cash"', false);
        $pos->assertDontSee('"UPI"', false);
        // The ticket sale's own method list — the booking payment sheet on the same page
        // offers bank transfer for confirmed bookings independently of this override.
        $this->assertMatchesRegularExpression('/const PAYMENT_METHODS = \[[^\]]*"Cash"[^\]]*\]/', $pos->getContent());
        $this->assertDoesNotMatchRegularExpression('/const PAYMENT_METHODS = \[[^\]]*"Bank Transfer"/', $pos->getContent());
    }

    public function test_reverting_to_global_payment_methods_clears_the_override(): void
    {
        $admin = $this->adminUser();
        Setting::set('ticket_payment_methods_override', json_encode(['Cash']));

        $this->actingAs($admin)->post('/admin/tickets/settings', [
            'use_global_payment_methods' => '1',
        ])->assertRedirect();

        $this->assertSame('', Setting::get('ticket_payment_methods_override'));
    }

    public function test_logs_pane_shows_ticket_related_audit_entries(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)->postJson('/admin/ticket/store', [
            'name' => 'Log Test Ticket', 'price' => '5.00', 'status' => 'Active',
        ]);

        $response = $this->actingAs($admin)->get('/admin/pooja/portal');

        $response->assertOk();
        $response->assertSee("Created ticket type &#039;Log Test Ticket&#039;", false);
    }

    public function test_non_console_manager_cannot_update_settings(): void
    {
        $user = User::factory()->create(['role' => 'Staff', 'mobile' => fake()->unique()->numerify('04########')]);

        $response = $this->actingAs($user)->post('/admin/tickets/settings', [
            'payment_methods' => ['Cash'],
        ]);

        $response->assertStatus(403);
    }
}
