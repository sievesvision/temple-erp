<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Counter staff (pos-level coordinators) see counter/portal-recorded pledges from the event's
 * last N days only (Event settings, 7 by default), but every public-page pledge: the Pending
 * list, opening a pledge, and taking payment. Coordinators and admins see everything.
 */
class PosStaffHistoryWindowTest extends TestCase
{
    private function event(array $extra = []): int
    {
        return DB::table('events')->insertGetId(array_merge([
            'event_name' => 'Kumbabishekam 2027', 'slug' => 'kumbabishekam-2027', 'event_date' => now()->addMonth()->toDateString(),
            'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function coordinator(int $eventId, string $level): User
    {
        $user = User::factory()->create(['role' => 'Event Coordinator', 'mobile' => fake()->unique()->numerify('04########')]);
        DB::table('event_coordinators')->insert(['user_id' => $user->id, 'event_id' => $eventId, 'level' => $level, 'created_at' => now(), 'updated_at' => now()]);
        return $user;
    }

    private function pledge(int $eventId, string $name, int $daysAgo, string $channel = 'pos'): int
    {
        $t = now()->subDays($daysAgo);
        return DB::table('donations_without_logins')->insertGetId([
            'source_channel' => $channel,
            'event_id' => $eventId, 'donor_name' => $name, 'amount' => 501, 'email' => strtolower($name) . '@example.com',
            'payment_method' => null, 'payment_status' => 'Pledge', 'donation_status' => 'Pending', 'purpose' => 'General',
            'donation_date' => $t->toDateString(), 'created_at' => $t, 'updated_at' => $t,
        ]);
    }

    private function pendingNames(User $user, int $eventId): array
    {
        return collect($this->actingAs($user)->withSession(['active_role' => 'Event Coordinator'])
            ->getJson(route('admin.events.pos.pending-payments', $eventId))->assertOk()->json('results'))->pluck('name')->all();
    }

    public function test_counter_staff_see_only_the_last_seven_days_coordinators_see_all(): void
    {
        $eventId = $this->event();
        $this->pledge($eventId, 'Recent', 2);
        $this->pledge($eventId, 'Older', 10);

        $this->assertSame(['Recent'], $this->pendingNames($this->coordinator($eventId, 'pos'), $eventId));
        $this->assertEqualsCanonicalizing(['Recent', 'Older'], $this->pendingNames($this->coordinator($eventId, 'entry'), $eventId));
    }

    public function test_the_event_setting_widens_the_window(): void
    {
        $eventId = $this->event(['pos_history_days' => 14]);
        $this->pledge($eventId, 'Recent', 2);
        $this->pledge($eventId, 'Older', 10);

        $this->assertEqualsCanonicalizing(['Recent', 'Older'], $this->pendingNames($this->coordinator($eventId, 'pos'), $eventId));
    }

    public function test_transactions_page_lists_only_the_window_and_the_counter_says_so(): void
    {
        $eventId = $this->event();
        $this->pledge($eventId, 'Recent', 2);
        $this->pledge($eventId, 'Older', 10);
        $pos = $this->coordinator($eventId, 'pos');

        $page = $this->actingAs($pos)->withSession(['active_role' => 'Event Coordinator'])->get(route('admin.events.pos', $eventId));
        $page->assertOk()->assertSee('counter pledges from the last 7 days.')->assertSee('data-kind="all">All', false);

        $html = $this->get(route('admin.events.pos.recent-transactions', $eventId))->assertOk()->getContent();
        $this->assertStringContainsString('Recent', $html);
        $this->assertStringNotContainsString('Older', $html);
    }

    public function test_counter_staff_cannot_open_or_pay_an_older_pledge(): void
    {
        $eventId = $this->event();
        $old = $this->pledge($eventId, 'Older', 10);
        $pos = $this->coordinator($eventId, 'pos');

        $this->actingAs($pos)->withSession(['active_role' => 'Event Coordinator'])
            ->get(route('admin.events.pos', ['event' => $eventId, 'edit_id' => $old]))
            ->assertOk()->assertDontSee('Completing a pending transaction');

        $this->postJson(route('admin.donations.completeGuestPayment', $old), [
            'amount' => 501, 'payment_method' => 'Cash', 'payment_status' => 'Completed',
        ])->assertStatus(403);
        $this->assertDatabaseMissing('donation_payments', ['donation_type' => 'guest', 'donation_id' => $old]);
    }

    public function test_public_page_pledges_stay_reachable_however_old(): void
    {
        $eventId = $this->event();
        $public = $this->pledge($eventId, 'Webdonor', 40, 'public');
        $this->pledge($eventId, 'Counterold', 40, 'pos');
        $pos = $this->coordinator($eventId, 'pos');

        $this->assertSame(['Webdonor'], $this->pendingNames($pos, $eventId));

        $this->get(route('admin.events.pos', ['event' => $eventId, 'edit_id' => $public]))
            ->assertOk()->assertSee('Completing a pending transaction');

        $this->postJson(route('admin.donations.completeGuestPayment', $public), [
            'amount' => 501, 'payment_method' => 'Cash', 'payment_status' => 'Completed',
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('donation_payments', ['donation_type' => 'guest', 'donation_id' => $public, 'payment_status' => 'Completed']);
    }

    public function test_an_event_admin_sets_the_window_in_settings(): void
    {
        $eventId = $this->event(['start_time' => '09:00:00', 'end_time' => '17:00:00', 'location' => 'Temple']);
        $admin = $this->coordinator($eventId, 'admin');

        $this->actingAs($admin)->withSession(['active_role' => 'Event Coordinator'])->post(route('admin.events.update', $eventId), [
            'event_name' => 'Kumbabishekam 2027', 'event_date' => now()->addMonth()->toDateString(), 'start_time' => '09:00',
            'end_time' => '17:00', 'location' => 'Temple', 'status' => 'Upcoming', 'pos_history_days' => 30,
        ])->assertRedirect();
        $this->assertDatabaseHas('events', ['event_id' => $eventId, 'pos_history_days' => 30]);
    }
}
