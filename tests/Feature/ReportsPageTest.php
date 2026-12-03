<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Reports: the Transactions report (money received per day / week / month for a type and
 * period — the same figures as Transactions › Overview) plus the module reports, each tab
 * shown only when its module holds data. The page is portable now (no DATE_FORMAT), so
 * these run on SQLite.
 */
class ReportsPageTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function guest(?int $eventId, float $amount, string $date): void
    {
        DB::table('donations_without_logins')->insert([
            'donor_name' => 'Donor', 'email' => 'd@example.com', 'mobile' => '0400000000', 'amount' => $amount,
            'purpose' => 'General', 'payment_method' => 'Cash', 'payment_status' => 'Paid', 'event_id' => $eventId,
            'donation_date' => $date, 'transaction_id' => 'T' . uniqid(), 'created_at' => $date . ' 10:00:00', 'updated_at' => now(),
        ]);
    }

    public function test_the_transactions_report_groups_by_month_for_a_type(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-25 10:00'));
        $eventId = DB::table('events')->insertGetId(['event_name' => 'Report Event', 'slug' => 'r-' . uniqid(), 'event_date' => '2026-11-01', 'created_at' => now(), 'updated_at' => now()]);
        $this->guest($eventId, 100, '2026-07-10');
        $this->guest($eventId, 50, '2026-11-02');
        $this->guest(null, 30, '2026-11-03');

        $response = $this->actingAs($this->admin())->get(route('admin.reports.index', ['fy' => 2026, 'type' => 'events', 'grain' => 'month']));

        $response->assertOk();
        $response->assertSee('id="periodTable"', false);
        $response->assertSee('Monthly report');
        $response->assertViewHas('txReport', fn ($r) => abs($r['totals']['received'] - 150) < 0.001 && count($r['rows']) === 2);
        $response->assertViewHas('txByType', fn ($t) => abs(collect($t)->firstWhere('key', 'general')['total'] - 30) < 0.001);
    }

    public function test_finance_reports_are_money_only_and_operational_reports_live_on_their_modules(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.reports.index'));

        $response->assertOk();
        $response->assertSee('Monthly report');
        $response->assertDontSee('data-tab="staff"', false);
        $response->assertDontSee('data-tab="inventory"', false);
        $response->assertDontSee('Revenue by Avenue');

        // Each module page links to its own report.
        $this->actingAs($this->admin())->get(route('admin.events.index'))->assertSee(route('admin.events.report'), false);
        $this->actingAs($this->admin())->get(route('admin.events.report'))->assertOk()->assertSee('Events by status');
    }

    public function test_staff_tab_shows_salary_payouts_with_the_wallet_share(): void
    {
        $admin = $this->admin();
        DB::table('salary_payouts')->insert([
            'user_id' => $admin->id, 'salary_month' => now()->format('Y-m'),
            'base_salary' => 1000, 'total_paid' => 1200, 'payment_status' => 'Paid',
            'payment_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.salaries.report'));

        $response->assertOk();
        $response->assertSee('Salaries paid per month');
        $response->assertSee('+$200.00', false);
    }

    public function test_a_role_outside_admin_or_accountant_is_redirected_to_its_own_dashboard(): void
    {
        $staff = User::factory()->create(['role' => 'Staff', 'mobile' => fake()->unique()->numerify('04########')]);

        $this->actingAs($staff)->get(route('admin.reports.index'))->assertRedirect(route('staff.dashboard'));
    }

    public function test_an_accountant_without_the_reports_grant_is_forbidden(): void
    {
        DB::table('role_permissions')->updateOrInsert(
            ['role' => 'Accountant', 'resource' => 'reports'],
            ['can_view' => false, 'created_at' => now(), 'updated_at' => now()]
        );
        $accountant = User::factory()->create(['role' => 'Accountant', 'mobile' => fake()->unique()->numerify('04########')]);

        $this->actingAs($accountant)->get(route('admin.reports.index'))->assertForbidden();
    }
}
