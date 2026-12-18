<?php

namespace Tests\Feature;

use App\Models\CashSettlement;
use App\Models\EftTerminal;
use App\Models\User;
use App\Services\CashSettlementService;
use App\Services\TillWorkspace;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The counter's Cash & Settlement workspace (Ticket POS → Till, Dec 2026): session totals by
 * method, every transaction including card attempts that never became a sale, the cash
 * drawer (same figures as CashSettlementService::preview()), terminal reconciliation, and a
 * settle that can't be submitted twice or against an already-closed session.
 */
class TillWorkspaceTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);
    }

    private function order(string $method, float $total, string $status = 'Paid', ?string $name = null): int
    {
        $id = DB::table('ticket_orders')->insertGetId([
            'customer_name' => $name, 'total_amount' => $total, 'payment_method' => $method, 'payment_status' => $status,
            'order_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        // The settlement's cash figure is summed from line items, as a real sale has them.
        DB::table('ticket_order_items')->insert([
            'ticket_order_id' => $id, 'ticket_name' => 'Standard Archana', 'unit_price' => $total, 'quantity' => 1,
            'line_total' => $total, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function card(int $terminalId, float $amount, string $status, ?int $orderId = null, string $type = 'purchase'): void
    {
        DB::table('linkly_transactions')->insert([
            'pos_txn_ref' => 'EFT' . fake()->unique()->numerify('######'), 'client_ref' => uniqid(), 'txn_type' => $type,
            'eft_terminal_id' => $terminalId, 'donation_type' => $orderId ? 'ticket_order' : null, 'donation_id' => $orderId,
            'amount' => $amount, 'currency_code' => 'AUD', 'status' => $status,
            'meta' => json_encode(['record_type' => 'ticket_order', 'cart' => [['name' => 'Fruit Archana']]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_session_totals_split_by_method_with_refunds_kept_apart(): void
    {
        $t = EftTerminal::factory()->create(['key' => 'front', 'label' => 'Front counter']);
        $this->order('Cash', 20);
        $this->order('Cash', 5);
        $card = $this->order('EFT Terminal', 30);
        $this->card($t->id, 30, 'approved', $card);
        $this->order('Bank Transfer', 21);
        $refunded = $this->order('EFT Terminal', 51, 'Cancelled');
        $this->card($t->id, 51, 'approved', $refunded);
        $this->card($t->id, 51, 'approved', $refunded, 'refund');

        $w = TillWorkspace::build(true);

        $this->assertSame(76.0, $w['summary']['net']);
        $this->assertSame(25.0, $w['summary']['cash']);
        $this->assertSame(30.0, $w['summary']['eftpos']);
        $this->assertSame(21.0, $w['summary']['other']);
        $this->assertSame(51.0, $w['summary']['refunds']);
        $this->assertSame('refunded', $w['rows']->firstWhere('id', $refunded)['status']);
        $this->assertSame('Front counter', $w['rows']->firstWhere('id', $card)['terminal']);
    }

    public function test_the_cash_drawer_uses_the_settlement_services_own_expected_figure(): void
    {
        $admin = $this->admin();
        $this->order('Cash', 40);
        CashSettlementService::run('tickets', null, $admin->id, 40.0, 30.0, null); // 10 kept as float
        $this->order('Cash', 15);
        $this->order('EFT Terminal', 99); // never part of the cash drawer

        $w = TillWorkspace::build(true);
        $preview = CashSettlementService::preview('tickets', null);

        $this->assertSame(10.0, $w['cash']['opening']);
        $this->assertSame(15.0, $w['cash']['sales']);
        $this->assertSame(CashSettlementService::expectedInTill($preview), $w['cash']['expected']);
        $this->assertSame(25.0, $w['cash']['expected']);
    }

    public function test_a_declined_card_attempt_is_listed_as_failed(): void
    {
        $t = EftTerminal::factory()->create(['key' => 'side', 'label' => 'Side counter']);
        $this->card($t->id, 21, 'declined');

        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertOk();
        $response->assertSee('Card attempt');
        $response->assertSee('data-status="failed"', false);
        $response->assertSee('Declined');
    }

    public function test_terminal_reconciliation_flags_an_approval_without_a_sale_and_never_invents_terminal_totals(): void
    {
        $t = EftTerminal::factory()->create(['key' => 'front', 'label' => 'Front counter']);
        $sale = $this->order('EFT Terminal', 30);
        $this->card($t->id, 30, 'approved', $sale);
        $this->card($t->id, 10, 'approved'); // approved on the terminal, no order recorded

        $w = TillWorkspace::build(true);
        $line = $w['terminals']['lines'][0];

        $this->assertSame(30.0, $line['pos_total']);
        $this->assertSame(40.0, $line['approved_total']);
        $this->assertSame(10.0, $line['difference']);
        $this->assertNull($line['reported']);

        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));
        $response->assertSee('terminal differs +10.00');
    }

    public function test_the_till_is_one_screen_with_payment_chips_cash_out_and_denomination_counter(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertOk();
        $response->assertDontSee('data-tab="', false);
        foreach (['', 'cash', 'eftpos', 'other'] as $chip) {
            $response->assertSee('data-chip="' . $chip . '"', false);
        }
        $response->assertSee('data-act="print"', false);
        $response->assertSee('data-act="export"', false);
        $response->assertSee('data-act="cashout"', false);
        $response->assertSee('data-sheet="count"', false);
        $response->assertSee('[100, 50, 20, 10, 5]', false);
        $response->assertSee('[2, 1, 0.5, 0.2, 0.1, 0.05]', false);
        $response->assertSee('data-sheet="confirm"', false);
        $response->assertSee('Close &amp; settle', false);
        $response->assertSee('name="based_on_settlement"', false);
    }

    public function test_recent_settlements_are_a_read_only_summary_of_the_last_five(): void
    {
        $admin = $this->admin();
        foreach (range(1, 7) as $i) {
            CashSettlementService::run('tickets', null, $admin->id, 0.0, 0.0, null);
        }

        $html = $this->actingAs($admin)->get(route('admin.tickets.pos'))->assertOk()->getContent();

        $this->assertStringContainsString('Recent settlements', $html);
        $this->assertSame(5, substr_count($html, 'class="tw-hist-row"'));
        $this->assertStringNotContainsString(route('admin.cash-settlement.update', 1), $html);
    }

    public function test_cash_out_is_recorded_as_banking_and_comes_off_the_expected_cash(): void
    {
        $admin = $this->admin();
        $this->order('Cash', 100);

        $this->actingAs($admin)->from(route('admin.tickets.pos'))->post(route('admin.cash-settlement.recordBanking'), [
            'scope' => 'tickets', 'from_drawer' => 1, 'amount' => 60, 'banked_date' => now()->toDateString(), 'reference' => 'BAG-7',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('cash_bankings', ['scope' => 'tickets', 'amount' => 60, 'reference' => 'BAG-7']);
        $w = TillWorkspace::build(true);
        $this->assertSame(60.0, $w['cash']['removed']);
        $this->assertSame(40.0, $w['cash']['expected']);
        $this->assertCount(1, $w['cashOuts']);

        // Counting the 40 left in the drawer balances; nothing to explain.
        $this->actingAs($admin)->from(route('admin.tickets.pos'))->post(route('admin.cash-settlement.run'), [
            'scope' => 'tickets', 'till_count' => 40, 'amount_banked' => 40,
        ])->assertSessionHas('success');
        $settlement = CashSettlement::latest('id')->first();
        $this->assertSame(0.0, (float) $settlement->variance);
        $this->assertSame(0.0, (float) $settlement->closing_balance);

        // The cash out was claimed by that settlement, so the next session starts clean.
        $this->assertCount(0, TillWorkspace::build(true)['cashOuts']);
    }

    public function test_a_cash_out_larger_than_the_drawer_is_refused(): void
    {
        $admin = $this->admin();
        $this->order('Cash', 30);

        $this->actingAs($admin)->from(route('admin.tickets.pos'))->post(route('admin.cash-settlement.recordBanking'), [
            'scope' => 'tickets', 'from_drawer' => 1, 'amount' => 31, 'banked_date' => now()->toDateString(),
        ])->assertSessionHas('error');

        $this->assertSame(0, DB::table('cash_bankings')->count());
    }

    public function test_editing_a_settlement_keeps_the_expected_figure_it_was_counted_against(): void
    {
        $admin = $this->admin();
        $this->order('Cash', 100);
        $this->actingAs($admin)->from(route('admin.tickets.pos'))->post(route('admin.cash-settlement.recordBanking'), [
            'scope' => 'tickets', 'from_drawer' => 1, 'amount' => 60, 'banked_date' => now()->toDateString(),
        ]);
        $s = CashSettlementService::run('tickets', null, $admin->id, 40.0, 40.0, null);

        CashSettlementService::update($s, ['till_count' => 38.0, 'amount_banked' => 38.0], $admin->id);

        $this->assertSame(-2.0, (float) $s->fresh()->variance);
    }

    public function test_a_settle_against_an_already_closed_session_is_refused(): void
    {
        $admin = $this->admin();
        $this->order('Cash', 20);
        $first = CashSettlementService::run('tickets', null, $admin->id, 20.0, 20.0, null);

        // A second tab still showing the screen from before that settlement (no settlement yet).
        $this->actingAs($admin)->from(route('admin.tickets.pos'))->post(route('admin.cash-settlement.run'), [
            'scope' => 'tickets', 'based_on_settlement' => '', 'till_count' => 0, 'amount_banked' => 0,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(1, CashSettlement::count());

        // The up-to-date screen settles normally.
        $this->actingAs($admin)->from(route('admin.tickets.pos'))->post(route('admin.cash-settlement.run'), [
            'scope' => 'tickets', 'based_on_settlement' => (string) $first->id, 'till_count' => 0, 'amount_banked' => 0,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, CashSettlement::count());
    }

    public function test_selected_ticket_tiles_use_their_own_colour_not_a_blue_outline(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.tickets.pos'));

        $response->assertDontSee('.pos-item-tile.in-cart { border: 2px solid var(--accent-blue); }', false);
        $response->assertSee('background: color-mix(in srgb, var(--tile-accent) 5%, white);', false);
    }
}
