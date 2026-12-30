<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The donation counter opens by event slug as well as by number (e.g. as the Android
 * app's start page), and a wrong address is "not found", not "unauthorized".
 */
class PosOpenBySlugTest extends TestCase
{
    private function event(): int
    {
        return DB::table('events')->insertGetId([
            'event_name' => 'Slug Event', 'slug' => 'slug-event-2027', 'event_date' => now()->toDateString(),
            'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_counter_opens_by_slug_and_by_number(): void
    {
        $eventId = $this->event();
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        $this->actingAs($admin)->get('/admin/events/slug-event-2027/pos')->assertOk()->assertSee('Slug Event');
        $this->actingAs($admin)->get("/admin/events/{$eventId}/pos")->assertOk();
    }

    private function unassignedCoordinator(): User
    {
        // An Event Coordinator who isn't assigned to this event: passes the route's role
        // gate but has no access to the counter for it.
        return User::factory()->create(['role' => 'Event Coordinator', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    public function test_an_unknown_event_is_not_found(): void
    {
        $this->event();
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        $this->actingAs($admin)->get('/admin/events/no-such-event/pos')->assertNotFound();
    }

    public function test_an_unknown_event_is_not_found_even_for_a_user_without_access(): void
    {
        $this->event();

        $this->actingAs($this->unassignedCoordinator())->get('/admin/events/no-such-event/pos')->assertNotFound();
    }

    public function test_a_real_event_sends_a_user_without_access_to_the_pin_login(): void
    {
        $this->event();

        // Refused: signed out and sent to the counter PIN login (not a dead-end 403 page).
        $this->actingAs($this->unassignedCoordinator())->get('/admin/events/slug-event-2027/pos')->assertRedirect(route('pos.login'));
        $this->assertGuest();
    }
}
