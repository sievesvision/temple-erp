<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AdminDashboard;
use App\Services\DonationPaymentService;
use App\Services\TransactionReport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The redesigned Admin Dashboard and the Transactions page's Period Report both read from
 * App\Services\TransactionReport — these lock in that their totals agree with each other
 * and with the existing Transactions KPIs for the same filters.
 */
class AdminDashboardAndPeriodReportTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function event(string $status = 'Upcoming'): int
    {
        return DB::table('events')->insertGetId([
            'event_name' => 'Dash Event ' . uniqid(), 'slug' => 'dash-' . uniqid(), 'status' => $status,
            'event_date' => now()->addWeek()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function guest(?int $eventId, string $status, float $amount, ?string $method, string $date, ?string $channel = 'pos'): int
    {
        $id = DB::table('donations_without_logins')->insertGetId([
            'event_id' => $eventId, 'donor_name' => 'Donor ' . uniqid(), 'amount' => $amount, 'purpose' => 'General',
            'payment_method' => $method, 'payment_status' => $status, 'donation_status' => $status === 'Paid' ? 'Completed' : 'Pending',
            'donation_date' => $date, 'source_channel' => $channel, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($status === 'Paid') {
            DonationPaymentService::recordPayment('guest', $id, ['amount' => $amount, 'payment_method' => $method, 'payment_status' => 'Completed']);
        }
        return $id;
    }

    /** Paid cash + EFT, a part-paid pledge, an open pledge, a pending bank transfer and a paid ticket, over two months. */
    private function seedLedger(): int
    {
        $eventId = $this->event();
        $this->guest($eventId, 'Paid', 100, 'Cash', '2026-10-05');
        $this->guest($eventId, 'Paid', 250, 'EFT Terminal', '2026-11-03');
        $partial = $this->guest($eventId, 'Pledge', 500, null, '2026-11-10', 'public');
        DonationPaymentService::recordPayment('guest', $partial, ['amount' => 200, 'payment_method' => 'Bank', 'payment_status' => 'Completed']);
        $this->guest($eventId, 'Pledge', 300, null, '2026-11-12', 'public');
        $this->guest(null, 'Pending', 80, 'Bank', '2026-11-20', 'portal');
        DB::table('ticket_orders')->insert(['customer_name' => 'T', 'total_amount' => 40, 'payment_method' => 'Cash', 'payment_status' => 'Paid', 'order_date' => '2026-11-21', 'created_at' => now(), 'updated_at' => now()]);
        return $eventId;
    }

    public function test_period_report_totals_equal_the_transactions_kpis_for_every_grain(): void
    {
        $this->seedLedger();
        $filters = ['date_from' => '2026-10-01', 'date_to' => '2026-11-30'];
        $stats = TransactionReport::computeStats($filters);
        $this->assertEqualsWithDelta(590, $stats['total_paid'], 0.001); // 100 + 250 + 200 + 40

        foreach (['day', 'week', 'month'] as $grain) {
            $report = TransactionReport::periodBreakdown($filters, $grain);
            $this->assertEqualsWithDelta($stats['total_paid'], $report['totals']['received'], 0.001, $grain);
            $this->assertEqualsWithDelta($stats['pending_amount'], $report['totals']['owed'], 0.001, $grain); // 300 + 300 + 80
            $this->assertEqualsWithDelta(140, $report['totals']['methods']['Cash'], 0.001);
            $this->assertEqualsWithDelta(250, $report['totals']['methods']['EFT Terminal'], 0.001);
            $this->assertEqualsWithDelta(200, $report['totals']['methods']['Bank Transfer'], 0.001);
        }

        $months = TransactionReport::periodBreakdown($filters, 'month')['rows'];
        $this->assertSame(['2026-10', '2026-11'], array_column($months, 'key'));
        $this->assertEqualsWithDelta(100, $months[0]['received'], 0.001);
        $this->assertEqualsWithDelta(490, $months[1]['received'], 0.001);
    }

    public function test_source_groups_split_events_general_and_tickets(): void
    {
        $this->seedLedger();
        $base = ['date_from' => '2026-10-01', 'date_to' => '2026-11-30'];
        $events = TransactionReport::computeStats($base + ['event_id' => 'events']);
        $general = TransactionReport::computeStats($base + ['event_id' => 'general']);
        $tickets = TransactionReport::computeStats($base + ['event_id' => 'tickets']);
        $open = TransactionReport::computeStats($base + ['status' => 'open']);

        $this->assertEqualsWithDelta(550, $events['total_paid'], 0.001);
        $this->assertEqualsWithDelta(0, $general['total_paid'], 0.001);
        $this->assertEqualsWithDelta(80, $general['pending_amount'], 0.001);
        $this->assertEqualsWithDelta(40, $tickets['total_paid'], 0.001);
        $this->assertSame(3, $open['pending_count']);
    }

    public function test_presets_resolve_to_monday_weeks_and_the_australian_financial_year(): void
    {
        $today = Carbon::parse('2026-12-02'); // a Wednesday
        $this->assertSame(['2026-11-30', '2026-12-02'], TransactionReport::presetRange('this_week', $today));
        $this->assertSame(['2026-11-23', '2026-11-29'], TransactionReport::presetRange('last_week', $today));
        $this->assertSame(['2026-11-01', '2026-11-30'], TransactionReport::presetRange('last_month', $today));
        $this->assertSame(['2026-07-01', '2026-12-02'], TransactionReport::presetRange('this_fy', $today));
        $this->assertSame(['2025-07-01', '2026-06-30'], TransactionReport::presetRange('last_fy', $today));
    }

    public function test_dashboard_renders_the_new_overview_with_figures_matching_transactions(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $eventId = $this->seedLedger();

        // The dashboard is for the financial year (default: the current one, to date).
        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'));
        $response->assertOk();
        $d = $response->viewData('d');
        $this->assertSame(2026, $d['fy']);
        $this->assertSame(['2026-07-01', '2026-11-25'], [$d['from'], $d['to']]);
        $response->assertSee('FY 2026–27 (current)');

        $stats = TransactionReport::computeStats(['date_from' => '2026-07-01', 'date_to' => '2026-11-25']);
        $this->assertEqualsWithDelta($stats['total_paid'], $d['stats']['total_paid'], 0.001);
        $this->assertEqualsWithDelta(680, $d['owed']['total'], 0.001); // 300 + 300 + 80
        $this->assertEqualsWithDelta($stats['total_paid'], array_sum(array_map('array_sum', array_column($d['trend']['series'], 'values'))), 0.001);

        $response->assertSee('Needs attention');
        $response->assertSee('1 bank transfer to confirm');
        $response->assertSee('Quick actions');
        $response->assertSee(route('admin.events.pos', $eventId), false);
        $response->assertDontSee('Online Priest');
        $response->assertDontSee('Recent Devotees');
    }

    public function test_dashboard_past_year_all_years_and_bad_input_fall_back_safely(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.dashboard', ['fy' => 2025]))
            ->assertOk()->assertViewHas('d', fn ($d) => $d['from'] === '2025-07-01' && $d['to'] === '2026-06-30');
        $this->actingAs($admin)->get(route('admin.dashboard', ['fy' => 'all']))
            ->assertOk()->assertViewHas('d', fn ($d) => $d['fy'] === 'all' && $d['label'] === 'All years');
        $this->actingAs($admin)->get(route('admin.dashboard', ['fy' => 'nonsense']))
            ->assertOk()->assertViewHas('d', fn ($d) => $d['fy'] === 2026);
        $this->actingAs($admin)->get(route('admin.dashboard', ['fy' => 2099]))
            ->assertOk()->assertViewHas('d', fn ($d) => $d['fy'] === 2026);
    }

    public function test_dashboard_chats_and_profile_tabs_still_render(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'chats']))->assertOk()->assertSee('staffChatSessionsList', false);
        $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'profile']))->assertOk()->assertSee('My Profile Information');
    }

    public function test_card_approval_rate_reads_the_sci_outcome_not_finalised(): void
    {
        $base = ['txn_type' => 'purchase', 'amount' => 10, 'status' => 'FINALISED', 'created_at' => now(), 'updated_at' => now()];
        foreach (['APPROVED', 'APPROVED', 'APPROVED', 'DECLINED', 'CANCELLED'] as $i => $outcome) {
            DB::table('sci_transactions')->insert($base + ['client_ref' => 'r' . $i, 'result_financial_status' => $outcome]);
        }
        $h = TransactionReport::terminalHealth(now()->toDateString(), now()->toDateString());
        $this->assertSame(3, $h['approved']);
        $this->assertSame(1, $h['declined']);
        $this->assertSame(1, $h['cancelled']);
        $this->assertEqualsWithDelta(75.0, $h['rate'], 0.001);
    }

    public function test_transactions_page_is_for_a_financial_year_with_month_and_date_filters(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $this->seedLedger();
        $admin = $this->admin();

        // Default: the current financial year, to date, by month.
        $response = $this->actingAs($admin)->get(route('admin.transactions.index'));
        $response->assertOk();
        $response->assertViewHas('fy', 2026);
        $response->assertViewHas('from', '2026-07-01');
        $response->assertViewHas('to', '2026-11-25');
        $response->assertViewHas('grain', 'month');
        $response->assertSee('FY 2026–27 (current)');
        $response->assertSee('FY 2025–26');
        $response->assertSee('id="periodTable"', false);

        // A past year runs to 30 June; grain can still be changed.
        $past = $this->actingAs($admin)->get(route('admin.transactions.index', ['fy' => 2025, 'grain' => 'week']));
        $past->assertViewHas('from', '2025-07-01');
        $past->assertViewHas('to', '2026-06-30');
        $past->assertSee('Weekly breakdown');

        // Month and dates narrow only the list, inside the year.
        $month = $this->actingAs($admin)->get(route('admin.transactions.index', ['fy' => 2026, 'month' => '2026-11']));
        $month->assertViewHas('tab', 'list');
        $month->assertViewHas('from', '2026-07-01');
        $this->assertSame(['date_from' => '2026-11-01', 'date_to' => '2026-11-25'], array_intersect_key($month->viewData('ledgerFilters'), ['date_from' => 1, 'date_to' => 1]));
        $dates = $this->actingAs($admin)->get(route('admin.transactions.index', ['fy' => 2026, 'from' => '2026-01-01', 'to' => '2026-08-10']));
        $this->assertSame('2026-07-01', $dates->viewData('ledgerFilters')['date_from']);

        // Older links (?period= / ?preset=) land in the right year with their dates on the list.
        $old = $this->actingAs($admin)->get(route('admin.transactions.index', ['preset' => 'this_month']));
        $old->assertViewHas('fy', 2026);
        $this->assertSame('2026-11-01', $old->viewData('ledgerFilters')['date_from']);

        $excel = $this->actingAs($admin)->get(route('admin.transactions.export.excel', ['preset' => 'this_month', 'grain' => 'week']));
        $excel->assertOk();
    }
}
