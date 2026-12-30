<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One account can use both counters even though a PIN login pins the session's active role
 * to one of them; and a counter the account can't use sends it to the PIN login, not a 403.
 */
class CounterRoleSwitchAndRefusalTest extends TestCase
{
    private function event(): int
    {
        return DB::table('events')->insertGetId([
            'event_name' => 'Kumbabishekam 2027', 'slug' => 'kumbabishekam-2027', 'event_date' => now()->toDateString(),
            'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'mobile' => fake()->unique()->numerify('04########')]);
    }

    public function test_an_account_with_both_grants_opens_both_counters_whichever_it_signed_in_to(): void
    {
        $eventId = $this->event();
        $user = $this->user('Event Coordinator');
        DB::table('event_coordinators')->insert(['user_id' => $user->id, 'event_id' => $eventId, 'level' => 'pos', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ticket_controllers')->insert(['user_id' => $user->id, 'level' => 'entry', 'created_at' => now(), 'updated_at' => now()]);

        // Signed in to the donation counter (active role Event Coordinator)...
        $this->actingAs($user)->withSession(['active_role' => 'Event Coordinator'])
            ->get('/admin/tickets/pos')->assertOk()->assertSessionHas('active_role', 'Ticket Controller');
        // ...and back again.
        $this->get('/admin/events/kumbabishekam-2027/pos')->assertOk()->assertSessionHas('active_role', 'Event Coordinator');
    }

    public function test_an_admin_whose_pin_login_pinned_a_coordinator_role_still_opens_the_ticket_counter(): void
    {
        $this->event();
        $admin = $this->user('Admin');

        $this->actingAs($admin)->withSession(['active_role' => 'Event Coordinator'])
            ->get('/admin/tickets/pos')->assertOk()->assertSessionHas('active_role', 'Admin');
    }

    public function test_a_counter_the_account_cannot_use_goes_to_the_pin_login_signed_out(): void
    {
        $eventId = $this->event();
        $user = $this->user('Event Coordinator');
        DB::table('event_coordinators')->insert(['user_id' => $user->id, 'event_id' => $eventId, 'level' => 'pos', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($user)->withSession(['active_role' => 'Event Coordinator'])
            ->get('/admin/tickets/pos')->assertRedirect(route('pos.login'))->assertSessionHas('error');
        $this->assertGuest();
    }
}
