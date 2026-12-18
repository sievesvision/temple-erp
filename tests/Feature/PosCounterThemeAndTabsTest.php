<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Tests\TestCase;

/**
 * The event donation counter (/admin/events/{event}/pos): its colour scheme is chosen per
 * event in the portal's Settings (temple maroon by default, or navy like the tickets
 * counter), and New entry / Pending are tabs in the counter bar.
 */
class PosCounterThemeAndTabsTest extends TestCase
{
    private function makeEvent(array $overrides = []): Event
    {
        return Event::create(array_merge([
            'event_name' => 'Counter Theme Event',
            'slug' => 'counter-theme-' . uniqid(),
            'event_date' => now()->addMonth()->toDateString(),
            'status' => 'Upcoming',
        ], $overrides));
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function update(User $admin, Event $event, array $extra)
    {
        return $this->actingAs($admin)->post(route('admin.events.update', $event->event_id), array_merge([
            'event_name' => $event->event_name, 'event_date' => $event->event_date,
            'start_time' => '09:00', 'end_time' => '17:00', 'location' => 'Temple', 'status' => 'Upcoming',
        ], $extra));
    }

    public function test_the_counter_is_maroon_by_default(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->admin())->get(route('admin.events.pos', $event->event_id))
            ->assertOk()->assertSee('class="pos-theme-maroon"', false);
    }

    public function test_choosing_navy_in_settings_changes_the_counter(): void
    {
        $admin = $this->admin();
        $event = $this->makeEvent();

        $this->update($admin, $event, ['pos_theme' => 'navy'])->assertRedirect();
        $this->assertSame('navy', $event->refresh()->pos_theme);
        $this->actingAs($admin)->get(route('admin.events.pos', $event->event_id))
            ->assertSee('class="pos-theme-navy"', false);

        // Back to maroon is stored as null (the default); an unknown value is ignored too.
        $this->update($admin, $event, ['pos_theme' => 'maroon']);
        $this->assertNull($event->refresh()->pos_theme);
        $this->update($admin, $event, ['pos_theme' => 'purple']);
        $this->assertNull($event->refresh()->pos_theme);
    }

    public function test_a_save_without_the_field_leaves_the_theme_alone(): void
    {
        $admin = $this->admin();
        $event = $this->makeEvent(['pos_theme' => 'navy']);
        $this->update($admin, $event, []);
        $this->assertSame('navy', $event->refresh()->pos_theme);
    }

    public function test_the_portal_settings_offer_the_counter_theme_choice(): void
    {
        $event = $this->makeEvent(['pos_theme' => 'navy']);
        $this->actingAs($this->admin())->get(route('admin.events.portal', $event->event_id))
            ->assertOk()
            ->assertSee('Donation Counter')
            ->assertSee('name="pos_theme" value="navy" checked', false);
    }

    public function test_new_entry_and_pending_are_tabs_in_the_counter_bar(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->admin())->get(route('admin.events.pos', $event->event_id))
            ->assertOk()
            ->assertSee('data-view="entry"', false)
            ->assertSee('data-view="pending"', false)
            ->assertSee('id="posPendingView"', false)
            ->assertSee('id="pendingTransactionsInput"', false)
            ->assertDontSee('id="pendingTransactionsOverlay"', false);
    }
}
