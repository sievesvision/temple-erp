<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An event's public page can be "details only": the event details and flyer with a
 * "more details and tickets coming soon" note, and no donation form. The default stays
 * the donation page.
 */
class EventPublicPageModeTest extends TestCase
{
    private function makeEvent(array $extra = []): Event
    {
        $id = DB::table('events')->insertGetId(array_merge([
            'event_name' => 'Renovation Fundraiser', 'slug' => 'renovation-fundraiser-test',
            'event_date' => '2027-02-28', 'start_time' => '17:00:00', 'end_time' => '22:00:00',
            'location' => 'Logan West Community Centre, 2 Wineglass Dr, Hillcrest QLD 4118',
            'status' => 'Upcoming', 'flyer_image' => 'images/events/test-flyer.jpg',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));

        return Event::find($id);
    }

    public function test_new_events_default_to_the_donation_page(): void
    {
        $event = $this->makeEvent();
        $this->assertSame('donate', $event->public_page_mode);

        $this->get(route('events.show', $event->slug))->assertOk()
            ->assertSee('id="event-donate-form"', false)
            ->assertSee('Donate Now')
            ->assertDontSee('More details and tickets coming soon');
    }

    public function test_details_only_page_shows_flyer_venue_and_coming_soon_without_the_form(): void
    {
        $event = $this->makeEvent(['public_page_mode' => 'details']);

        $this->get(route('events.show', $event->slug))->assertOk()
            ->assertSee('More details and tickets coming soon')
            ->assertSee('images/events/test-flyer.jpg', false)
            ->assertSee('Logan West Community Centre')
            ->assertDontSee('id="event-donate-form"', false)
            ->assertDontSee('Donate Now');
    }

    public function test_admin_can_switch_the_mode_and_other_forms_leave_it_alone(): void
    {
        $event = $this->makeEvent();
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => '0400000099']);
        $base = [
            'event_name' => $event->event_name, 'event_date' => '2027-02-28', 'start_time' => '17:00',
            'end_time' => '22:00', 'location' => $event->location, 'status' => 'Upcoming',
        ];

        $this->actingAs($admin)->post(route('admin.events.update', $event->event_id), $base + ['public_page_mode' => 'details'])->assertRedirect();
        $this->assertSame('details', $event->fresh()->public_page_mode);

        $this->actingAs($admin)->post(route('admin.events.update', $event->event_id), $base)->assertRedirect();
        $this->assertSame('details', $event->fresh()->public_page_mode);

        $this->actingAs($admin)->post(route('admin.events.update', $event->event_id), $base + ['public_page_mode' => 'bogus']);
        $this->assertSame('details', $event->fresh()->public_page_mode);
    }

    public function test_creating_an_event_as_details_only(): void
    {
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => '0400000098']);
        $this->actingAs($admin)->post(route('admin.events.store'), [
            'event_name' => 'Announce Me', 'slug' => 'announce-me', 'event_date' => '2027-02-28',
            'start_time' => '17:00', 'end_time' => '22:00', 'location' => 'Hall', 'status' => 'Upcoming',
            'public_page_mode' => 'details',
        ])->assertRedirect();

        $this->assertSame('details', Event::where('slug', 'announce-me')->value('public_page_mode'));
    }
}
