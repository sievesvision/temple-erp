<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance › Donations year summary (Received / Owed / Pending per event, other donations
 * and the total, for the selected financial year; event pills) and Finance › Xero
 * configuration (app details, account mapping + approval, sync settings).
 */
class FinanceXeroAndDonationsSummaryTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function guest(?int $eventId, float $amount, string $status, string $date, string $method = 'Cash'): void
    {
        DB::table('donations_without_logins')->insert([
            'donor_name' => 'Donor', 'email' => 'd@example.com', 'mobile' => '0400000000', 'amount' => $amount,
            'purpose' => 'General', 'payment_method' => $method, 'payment_status' => $status, 'event_id' => $eventId,
            'donation_date' => $date, 'transaction_id' => 'T' . uniqid(), 'created_at' => $date . ' 10:00:00', 'updated_at' => now(),
        ]);
    }

    public function test_donations_page_summarises_the_year_by_event_with_received_owed_and_pending(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $a = DB::table('events')->insertGetId(['event_name' => 'Thai Pongal', 'slug' => 'a-' . uniqid(), 'event_date' => '2026-08-01', 'created_at' => now(), 'updated_at' => now()]);
        $b = DB::table('events')->insertGetId(['event_name' => 'Navaratri', 'slug' => 'b-' . uniqid(), 'event_date' => '2026-10-01', 'created_at' => now(), 'updated_at' => now()]);
        $this->guest($a, 100, 'Paid', '2026-08-01');
        $this->guest($a, 50, 'Pledge', '2026-08-02');
        $this->guest($b, 30, 'Pending', '2026-10-03', 'Bank');
        $this->guest(null, 20, 'Paid', '2026-09-09');
        $this->guest($a, 999, 'Paid', '2026-03-01'); // last financial year

        $response = $this->actingAs($this->admin())->get(route('admin.donations.index'));
        $response->assertOk();
        $response->assertViewHas('fy', 2026);
        $response->assertViewHas('totalFigures', fn ($t) => abs($t->paid_total - 120) < 0.001 && abs($t->owed_total - 50) < 0.001 && abs($t->pending_total - 30) < 0.001);
        $response->assertViewHas('generalFigures', fn ($g) => abs($g->paid_total - 20) < 0.001);
        $response->assertViewHas('eventSummary', function ($rows) use ($a) {
            $ev = $rows->firstWhere('event_id', $a);
            return $rows->count() === 2 && abs($ev->paid_total - 100) < 0.001 && abs($ev->owed_total - 50) < 0.001;
        });
        $response->assertSee('FY 2026–27 by event');
        $response->assertSee('Other donations');
        $response->assertSee('id="eventPills"', false);
        $response->assertSee('data-event-id="' . $a . '"', false);

        // Last year holds only the older donation.
        $this->actingAs($this->admin())->get(route('admin.donations.index', ['fy' => 2025]))
            ->assertViewHas('totalFigures', fn ($t) => abs($t->paid_total - 999) < 0.001);
    }

    public function test_xero_app_details_are_saved_with_the_secret_encrypted(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.xero.index'))->assertOk()->assertSee(route('admin.xero.callback'), false);

        $this->actingAs($admin)->post(route('admin.xero.connection'), ['client_id' => 'ABC123', 'client_secret' => 's3cret'])
            ->assertRedirect();
        $this->assertSame('ABC123', Setting::get('xero_client_id'));
        $stored = Setting::get('xero_client_secret');
        $this->assertNotSame('s3cret', $stored);
        $this->assertSame('s3cret', Crypt::decryptString($stored));

        // Leaving the secret blank keeps it.
        $this->actingAs($admin)->post(route('admin.xero.connection'), ['client_id' => 'ABC123']);
        $this->assertSame('s3cret', Crypt::decryptString(Setting::get('xero_client_secret')));
    }

    public function test_mapping_must_be_complete_to_approve_and_a_change_needs_approving_again(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.xero.mappings.approve'))->assertSessionHas('error');

        $map = [];
        foreach (DB::table('xero_account_mappings')->get() as $i => $m) {
            $map[$m->id] = ['account_code' => (string) (200 + $i), 'account_name' => $m->label, 'tax_type' => 'EXEMPTOUTPUT'];
        }
        $this->actingAs($admin)->post(route('admin.xero.mappings'), ['map' => $map])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.xero.mappings.approve'))->assertSessionHas('success');
        $this->assertSame((string) $admin->id, (string) Setting::get('xero_mapping_approved_by'));

        $first = array_key_first($map);
        $map[$first]['account_code'] = '999';
        $this->actingAs($admin)->post(route('admin.xero.mappings'), ['map' => $map]);
        $this->assertSame('', (string) Setting::get('xero_mapping_approved_by'));
    }

    public function test_sync_settings_save_and_only_admin_can_open_xero(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.xero.sync'), [
            'enabled' => '1', 'mode' => 'scheduled', 'schedule_time' => '03:30', 'summary_level' => 'daily_method',
            'record_type' => 'manual_journal', 'require_approval' => '1',
        ])->assertSessionHas('success');
        $sync = \App\Http\Controllers\XeroController::sync();
        $this->assertSame(['1', 'scheduled', '03:30', 'daily_method', 'manual_journal', '0'], [$sync['enabled'], $sync['mode'], $sync['schedule_time'], $sync['summary_level'], $sync['record_type'], $sync['donations_individual']]);

        $accountant = User::factory()->create(['role' => 'Accountant', 'mobile' => fake()->unique()->numerify('04########')]);
        $this->assertContains($this->actingAs($accountant)->withSession(['active_role' => 'Accountant'])->get(route('admin.xero.index'))->status(), [302, 403]);
    }
}
