<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Donation counter donor fields: Name, Email, Mobile — required ones marked with *. */
class PosDonorFieldsTest extends TestCase
{
    public function test_fields_are_ordered_name_email_mobile_and_required_ones_are_starred(): void
    {
        $eventId = DB::table('events')->insertGetId([
            'event_name' => 'Fields Event', 'event_date' => now()->toDateString(), 'status' => 'Upcoming',
            'require_donor_email' => 1, 'require_donor_mobile' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        $html = $this->actingAs($admin)->get("/admin/events/{$eventId}/pos")->assertOk()->getContent();

        $name = strpos($html, 'id="posGuestName"');
        $email = strpos($html, 'id="posGuestEmail"');
        $mobile = strpos($html, 'id="posGuestMobile"');
        $this->assertTrue($name < $email && $email < $mobile, 'Expected Name, Email, Mobile order');
        $this->assertStringContainsString('>Email *</span>', $html);
        $this->assertStringContainsString('>Mobile (optional)</span>', $html);
    }
}
