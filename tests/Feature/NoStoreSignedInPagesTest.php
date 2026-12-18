<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Signed-in pages are never cached, so Back after Logout can't show them again. */
class NoStoreSignedInPagesTest extends TestCase
{
    public function test_the_counter_page_is_not_cached_and_needs_sign_in_after_logout(): void
    {
        $eventId = DB::table('events')->insertGetId(['event_name' => 'Cache Event', 'event_date' => now()->toDateString(), 'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now()]);
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        $page = $this->actingAs($admin)->get("/admin/events/{$eventId}/pos")->assertOk();
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));

        $this->get('/logout?from=pos')->assertRedirect(route('pos.login'));
        $this->assertGuest();
        $this->get("/admin/events/{$eventId}/pos")->assertRedirect(route('pos.login'));
    }
}
