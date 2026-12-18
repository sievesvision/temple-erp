<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\PaymentMethods;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * v3.8 admin shell: every admin page renders in the new layout (sidebar groups from
 * App\Services\AdminNav, breadcrumb, sub-tabs), and Settings › Payment methods is the one
 * list every form, filter and POS reads.
 */
class AdminShellAndPaymentMethodsTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function event(array $extra = []): int
    {
        return DB::table('events')->insertGetId($extra + [
            'event_name' => 'Shell Event', 'slug' => 'shell-' . uniqid(), 'status' => 'Upcoming',
            'event_date' => now()->addWeek()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_every_admin_page_renders_in_the_new_shell(): void
    {
        $admin = $this->admin();
        $routes = [
            'admin.dashboard', 'admin.transactions.index', 'admin.transactions.tickets', 'admin.transactions.terminals', 'admin.donations.index',
            'admin.reports.index', 'admin.xero.index',
            'admin.events.report', 'admin.bookings.report', 'admin.inventory.report', 'admin.salaries.report',
            'admin.bookings.index', 'admin.events.index', 'admin.inventory.index',
            'admin.devotees.index', 'admin.priests.index', 'admin.trustees.index', 'admin.staff.index',
            'admin.accountants.index', 'admin.committee.index', 'admin.leaves.index', 'admin.salaries.index',
            'admin.settings', 'admin.registers.index', 'admin.kiosk-devices.index', 'admin.portals.index',
            'admin.users.index', 'admin.role-permissions.index', 'admin.qrlinks.index', 'admin.logs.index',
        ];
        foreach ($routes as $name) {
            $html = $this->actingAs($admin)->withSession(['active_role' => 'Admin'])->get(route($name))->assertOk()->getContent();
            $this->assertStringContainsString('class="adm-sidebar"', $html, $name);
            $this->assertStringContainsString('admin-theme.css', $html, $name);
            $this->assertStringContainsString('class="adm-appbar"', $html, $name);
        }
    }

    public function test_sidebar_groups_and_no_duplicate_top_bar_menu(): void
    {
        $html = $this->actingAs($this->admin())->withSession(['active_role' => 'Admin'])
            ->get(route('admin.donations.index'))->assertOk()->getContent();

        foreach (['Operations', 'Finance', 'Organisation', 'People', 'Communication', 'Settings'] as $group) {
            $this->assertStringContainsString('<span>' . $group . '</span>', $html);
        }
        // Reports and Xero sit inside Finance.
        $this->assertMatchesRegularExpression('/<span>Finance<\/span>.*?Reports.*?Xero.*?<span>Organisation<\/span>/s', $html);
        // Communication sits just above Settings.
        $this->assertMatchesRegularExpression('/<span>Communication<\/span>.*<span>Settings<\/span>/s', $html);
        // Breadcrumb, but the section's pages are never repeated as top-bar tabs.
        $this->assertMatchesRegularExpression('/adm-crumb.*Finance.*Donations/s', $html);
        $this->assertStringNotContainsString('adm-subtabs', $html);
    }

    public function test_a_method_switched_off_in_settings_disappears_from_filters_and_forms(): void
    {
        Setting::set('enabled_payment_methods', json_encode(['Cash', 'Bank Transfer', 'EFT Terminal']));
        Setting::set('stripe_enabled', '0');
        $admin = $this->admin();

        $this->assertSame(['Cash', 'Bank Transfer', 'EFT Terminal'], PaymentMethods::enabled());

        $tx = $this->actingAs($admin)->withSession(['active_role' => 'Admin'])->get(route('admin.transactions.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<option value="Cheque"', $tx);
        $this->assertStringNotContainsString('<option value="Stripe"', $tx);
        $this->assertStringContainsString('<option value="Cash"', $tx);

        $kiosk = $this->actingAs($admin)->withSession(['active_role' => 'Admin'])->get(route('admin.kiosk-devices.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('value="Cheque"', $kiosk);
    }

    public function test_an_event_list_can_only_narrow_the_global_list(): void
    {
        Setting::set('enabled_payment_methods', json_encode(['Cash', 'Bank Transfer']));
        Setting::set('stripe_enabled', '0');
        $eventId = $this->event(['enabled_payment_methods' => json_encode(['Cash', 'Cheque', 'EFT Terminal'])]);

        $methods = PaymentMethods::within(\App\Models\Event::find($eventId)->paymentMethodsOverride());

        $this->assertSame(['Cash'], $methods);
    }

    public function test_a_switched_off_method_is_refused_once_settings_are_saved(): void
    {
        $this->assertStringContainsString('Cheque', PaymentMethods::rule(['Cash', 'Cheque'])); // not configured yet: unchanged
        Setting::set('enabled_payment_methods', json_encode(['Cash']));
        Setting::set('stripe_enabled', '0');
        Setting::set('payment_methods_enforced', '1'); // what saving Settings sets
        $this->assertSame('in:Cash', PaymentMethods::rule(['Cash', 'Bank', 'Cheque', 'Stripe']));
        $this->assertSame('in:Cash', PaymentMethods::rule(['Cash', 'EFT Manual'])); // keyed-in card needs EFT on
    }

    public function test_edit_forms_keep_an_old_records_method_visible(): void
    {
        Setting::set('enabled_payment_methods', json_encode(['Cash']));
        Setting::set('stripe_enabled', '0');
        $this->assertSame(['Cash', 'Cheque'], PaymentMethods::options('Cheque'));
        $this->assertSame(['Cash'], PaymentMethods::options('Cash'));
        $this->assertSame(['Cash', 'Bank'], PaymentMethods::guestOptions('Bank'));
    }

    public function test_settings_has_one_payment_methods_panel_and_a_printers_panel(): void
    {
        $html = $this->actingAs($this->admin())->withSession(['active_role' => 'Admin'])
            ->get(route('admin.settings', ['panel' => 'payments']))->assertOk()->getContent();

        $this->assertStringContainsString('data-panel-content="payments"', $html);
        $this->assertStringContainsString('data-panel-content="printers"', $html);
        $this->assertSame(1, substr_count($html, 'name="enabled_payment_methods[]" value="Cheque"'));
    }
}
