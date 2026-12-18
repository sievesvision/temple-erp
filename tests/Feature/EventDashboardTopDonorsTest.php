<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Event portal dashboard → Top donors: one entry per person, not per email address.
 */
class EventDashboardTopDonorsTest extends TestCase
{
    private function paid(int $eventId, string $name, float $amount, ?string $email, ?string $mobile = null): void
    {
        DB::table('donations_without_logins')->insert([
            'event_id' => $eventId, 'donor_name' => $name, 'amount' => $amount, 'email' => $email, 'mobile' => $mobile,
            'payment_method' => 'Cash', 'payment_status' => 'Paid', 'donation_status' => 'Completed', 'purpose' => 'General',
            'donation_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function topDonorsHtml(int $eventId): string
    {
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
        $html = $this->actingAs($admin)->get("/admin/events/{$eventId}/portal")->assertOk()->getContent();
        $start = strpos($html, 'Top donors');
        $this->assertNotFalse($start);

        return substr($html, $start, strpos($html, '</article>', $start) - $start);
    }

    public function test_people_sharing_an_email_are_listed_separately_and_the_anonymous_placeholder_is_left_out(): void
    {
        $eventId = DB::table('events')->insertGetId([
            'event_name' => 'Top Donor Event', 'event_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Two family members on one email address.
        $this->paid($eventId, 'Ravi Kumar', 101, 'family@example.com');
        $this->paid($eventId, 'Priya Kumar', 51, 'family@example.com');
        // The same person twice, with stray spacing/case in the name.
        $this->paid($eventId, 'Meena S', 200, null, '0412345678');
        $this->paid($eventId, ' meena  s ', 300, null, '0412345678');
        // Many unrelated "doesn't want to share any details" gifts.
        $this->paid($eventId, 'The well wisher', 1000, 'admin@hasq.org');
        $this->paid($eventId, 'The well wisher', 1000, 'admin@hasq.org');

        $card = $this->topDonorsHtml($eventId);

        $this->assertStringContainsString('Ravi Kumar', $card);
        $this->assertStringContainsString('Priya Kumar', $card);
        $this->assertStringContainsString('$500', $card);          // Meena's two gifts together
        $this->assertStringContainsString('2 gifts', $card);
        $this->assertStringNotContainsString('The well wisher', $card);
        $this->assertStringNotContainsString('$152', $card);       // family not merged
    }
}
