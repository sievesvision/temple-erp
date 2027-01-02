<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventTicketSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Donations and tickets can each be switched on or off per event. Donations off: no new
 * donations anywhere, and the public page opens the ticket page (or details only).
 */
class EventDonationsSwitchTest extends TestCase
{
    private function makeEvent(array $extra = []): Event
    {
        $id = DB::table('events')->insertGetId(array_merge([
            'event_name' => 'Switch Test Event', 'slug' => 'switch-test-' . uniqid(),
            'event_date' => now()->addMonth()->toDateString(), 'start_time' => '17:00:00',
            'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now(),
        ], $extra));

        return Event::find($id);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function base(Event $event): array
    {
        return [
            'event_name' => $event->event_name, 'event_date' => $event->event_date, 'start_time' => '17:00',
            'end_time' => '22:00', 'location' => 'Hall', 'status' => 'Upcoming',
        ];
    }

    public function test_donations_are_on_by_default(): void
    {
        $event = $this->makeEvent();
        $this->assertTrue($event->acceptsDonationsSwitch());
        $this->get(route('events.show', $event->slug))->assertOk()->assertSee('id="event-donate-form"', false);
    }

    public function test_donations_off_with_tickets_on_opens_the_ticket_page(): void
    {
        $event = $this->makeEvent(['donations_enabled' => false]);
        EventTicketSetting::create(['event_id' => $event->event_id, 'enabled' => true, 'online_sales' => false]);

        $this->get(route('events.show', $event->slug))->assertRedirect(route('event-tickets.show', $event->slug));
        $this->get(route('event-tickets.show', $event->slug))->assertOk()->assertSee('Tickets will open soon');
    }

    public function test_donations_and_tickets_off_shows_details_only(): void
    {
        $event = $this->makeEvent(['donations_enabled' => false]);
        $this->get(route('events.show', $event->slug))->assertOk()->assertDontSee('id="event-donate-form"', false);
    }

    public function test_no_new_donations_when_switched_off(): void
    {
        $event = $this->makeEvent(['donations_enabled' => false]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $event->event_id), [
            'donor_name' => 'Should Not Save', 'event_id' => $event->event_id, 'amount' => 50,
            'purpose' => 'General Donation', 'payment_status' => 'Paid', 'payment_method' => 'Cash',
            'donation_date' => now()->toDateString(),
        ])->assertSessionHas('error');
        $this->assertDatabaseMissing('donations_without_logins', ['donor_name' => 'Should Not Save']);

        $this->actingAs($admin)->postJson(route('admin.eft.charge.start'), [
            'event_id' => $event->event_id, 'amount' => 20, 'record_type' => 'donation',
        ])->assertStatus(422);

        $this->post(route('donate.without.login'), [
            'donor_name' => 'Public Should Not Save', 'event_id' => $event->event_id, 'amount' => 50,
        ]);
        $this->assertDatabaseMissing('donations_without_logins', ['donor_name' => 'Public Should Not Save']);

        // Back on: recorded as before.
        $event->update(['donations_enabled' => true]);
        $this->actingAs($admin)->post(route('admin.events.portal.storeGuest', $event->event_id), [
            'donor_name' => 'Saves Now', 'event_id' => $event->event_id, 'amount' => 50,
            'purpose' => 'General Donation', 'payment_status' => 'Paid', 'payment_method' => 'Cash',
            'donation_date' => now()->toDateString(),
        ]);
        $this->assertDatabaseHas('donations_without_logins', ['donor_name' => 'Saves Now', 'event_id' => $event->event_id]);
    }

    public function test_settings_switch_donations_and_tickets_and_other_forms_leave_them_alone(): void
    {
        $event = $this->makeEvent();
        $admin = $this->admin();
        $url = route('admin.events.update', $event->event_id);

        $this->actingAs($admin)->post($url, $this->base($event) + ['donations_switch_present' => 1, 'tickets_switch_present' => 1, 'tickets_enabled' => 1])->assertRedirect();
        $this->assertFalse($event->fresh()->acceptsDonationsSwitch());
        $this->assertTrue($event->fresh()->ticketsEnabled());

        // A form without the switches (e.g. Manage Events) changes neither.
        $this->actingAs($admin)->post($url, $this->base($event))->assertRedirect();
        $this->assertFalse($event->fresh()->acceptsDonationsSwitch());
        $this->assertTrue($event->fresh()->ticketsEnabled());

        $this->actingAs($admin)->post($url, $this->base($event) + ['donations_switch_present' => 1, 'donations_enabled' => 1, 'tickets_switch_present' => 1])->assertRedirect();
        $this->assertTrue($event->fresh()->acceptsDonationsSwitch());
        $this->assertFalse($event->fresh()->ticketsEnabled());
    }
}
