<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventTicketAttendee;
use App\Models\EventTicketBook;
use App\Models\EventTicketOrder;
use App\Models\EventTicketPass;
use App\Models\EventTicketPromoCode;
use App\Models\EventTicketSession;
use App\Models\EventTicketSetting;
use App\Models\EventTicketType;
use App\Models\User;
use App\Services\EventTicketCounter;
use App\Services\EventTicketService;
use App\Services\EventTicketStripe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Event ticketing (event_ticket_* tables): seats and capacity, pricing, counter / EFT /
 * Stripe / comp / paper-book sales, check-in, cancel and refund, permissions, and that
 * none of it touches the donation tables except the deliberate donation add-on.
 */
class EventTicketingTest extends TestCase
{
    private Event $event;
    private EventTicketType $adult;
    private EventTicketType $family;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $id = DB::table('events')->insertGetId([
            'event_name' => 'Kumbabishekam Fundraiser Dinner', 'slug' => 'kumbabishekam-dinner',
            'event_date' => now()->addMonth()->toDateString(), 'status' => 'Upcoming',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->event = Event::find($id);
        EventTicketSetting::create([
            'event_id' => $id, 'enabled' => true, 'online_sales' => true, 'counter_sales' => true,
            'capacity' => 10, 'fee_mode' => 'buyer', 'fee_percent' => 2, 'fee_fixed' => 0.30,
            'max_per_order' => 20, 'hold_minutes' => 30,
        ]);
        $this->adult = EventTicketType::create(['event_id' => $id, 'name' => 'Adult', 'price' => 50, 'seats_per_ticket' => 1, 'min_per_order' => 1, 'channel' => 'both', 'status' => 'Active']);
        $this->family = EventTicketType::create(['event_id' => $id, 'name' => 'Family', 'price' => 150, 'seats_per_ticket' => 4, 'seat_labels' => 'Adult, Adult, Child, Child', 'min_per_order' => 1, 'channel' => 'both', 'status' => 'Active']);
    }

    private function user(string $role = 'Admin', ?string $level = null): User
    {
        $user = User::factory()->create(['role' => $role, 'mobile' => fake()->unique()->numerify('04########')]);
        if ($level) {
            DB::table('event_coordinators')->insert([
                'user_id' => $user->id, 'event_id' => $this->event->event_id, 'level' => $level,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function paidOrder(array $cart, array $extra = []): EventTicketOrder
    {
        return EventTicketService::createOrder($this->event, array_merge([
            'channel' => 'counter', 'status' => 'Paid', 'payment_method' => 'Cash',
            'cart' => $cart, 'customer_name' => 'Test Buyer', 'email' => 'buyer@example.test',
        ], $extra));
    }

    private function donationCounts(): array
    {
        return [
            DB::table('donations_without_logins')->count(),
            DB::table('donations')->count(),
        ];
    }

    // ------------------------------------------------------------------ seats & pricing

    public function test_a_family_ticket_takes_four_seats_and_capacity_is_enforced(): void
    {
        $order = $this->paidOrder([$this->family->id => 2]); // 8 of 10 seats

        $this->assertSame(2, $order->passes->count());
        $this->assertSame(8, EventTicketAttendee::count());
        $this->assertSame(['Adult', 'Adult', 'Child', 'Child'], $order->passes->first()->attendees->pluck('seat_label')->all());
        $this->assertSame(2, EventTicketService::seatsRemaining($this->event, EventTicketSetting::forEvent($this->event)));

        $this->expectException(RuntimeException::class);
        EventTicketService::quote($this->event, [$this->family->id => 1], 'online', null);
    }

    public function test_type_quantity_limit_is_enforced(): void
    {
        $this->adult->update(['quantity_limit' => 2]);
        $this->paidOrder([$this->adult->id => 2]);

        $this->expectExceptionMessage('Adult is sold out.');
        EventTicketService::quote($this->event, [$this->adult->id => 1], 'online', null);
    }

    public function test_held_orders_hold_seats_until_they_expire(): void
    {
        EventTicketService::createOrder($this->event, ['channel' => 'online', 'status' => 'Held', 'cart' => [$this->family->id => 2]]);
        $settings = EventTicketSetting::forEvent($this->event);
        $this->assertSame(2, EventTicketService::seatsRemaining($this->event, $settings));

        $this->travel(31)->minutes();
        $this->assertSame(1, EventTicketService::expireHolds($this->event->event_id));
        $this->assertSame(10, EventTicketService::seatsRemaining($this->event, $settings));
    }

    public function test_buyer_pays_the_card_fee_online_only_and_absorb_removes_it(): void
    {
        $online = EventTicketService::quote($this->event, [$this->adult->id => 2], 'online', null);
        $this->assertEquals(100.0, $online['subtotal']);
        $this->assertEquals(2.30, $online['fee']);
        $this->assertEquals(102.30, $online['total']);

        $counter = EventTicketService::quote($this->event, [$this->adult->id => 2], 'counter', null);
        $this->assertEquals(0.0, $counter['fee']);
        $this->assertEquals(100.0, $counter['total']);

        EventTicketSetting::where('event_id', $this->event->event_id)->update(['fee_mode' => 'absorb']);
        $absorbed = EventTicketService::quote($this->event, [$this->adult->id => 2], 'online', null);
        $this->assertEquals(0.0, $absorbed['fee']);
        $this->assertEquals(100.0, $absorbed['total']);
    }

    public function test_early_bird_price_applies_until_its_date(): void
    {
        $this->adult->update(['early_bird_price' => 40, 'early_bird_until' => now()->addDay()]);
        $this->assertEquals(80.0, EventTicketService::quote($this->event, [$this->adult->id => 2], 'counter', null)['total']);

        $this->travel(2)->days();
        $this->assertEquals(100.0, EventTicketService::quote($this->event, [$this->adult->id => 2], 'counter', null)['total']);
    }

    public function test_promo_codes_discount_and_unlock_hidden_types(): void
    {
        EventTicketPromoCode::create(['event_id' => $this->event->event_id, 'code' => 'VOL10', 'discount_type' => 'percent', 'discount_value' => 10, 'status' => 'Active']);
        $q = EventTicketService::quote($this->event, [$this->adult->id => 2], 'counter', null, 'vol10');
        $this->assertEquals(10.0, $q['discount']);
        $this->assertEquals(90.0, $q['total']);

        $sponsor = EventTicketType::create(['event_id' => $this->event->event_id, 'name' => 'Sponsor', 'price' => 0, 'seats_per_ticket' => 1, 'min_per_order' => 1, 'channel' => 'online', 'hidden' => true, 'status' => 'Active']);
        $this->assertFalse(EventTicketService::offer($this->event, 'online')->contains(fn ($o) => $o['type']->id === $sponsor->id));

        EventTicketPromoCode::create(['event_id' => $this->event->event_id, 'code' => 'SPONSOR', 'discount_type' => 'none', 'unlocks' => [$sponsor->id], 'status' => 'Active']);
        $promo = EventTicketService::findPromo($this->event, 'SPONSOR');
        $this->assertTrue(EventTicketService::offer($this->event, 'online', null, $promo)->contains(fn ($o) => $o['type']->id === $sponsor->id));
    }

    public function test_session_capacity_is_separate_per_session(): void
    {
        $evening = EventTicketSession::create(['event_id' => $this->event->event_id, 'name' => 'Evening', 'capacity' => 4, 'status' => 'Active']);
        $this->paidOrder([$this->family->id => 1], ['session_id' => $evening->id]);

        $this->expectExceptionMessage('sold out');
        EventTicketService::quote($this->event, [$this->adult->id => 1], 'online', $evening);
    }

    // ------------------------------------------------------------------ counter, EFT, Stripe, comp

    public function test_counter_cash_sale_is_idempotent_and_never_touches_donation_tables(): void
    {
        $before = $this->donationCounts();
        $seller = $this->user('Event Coordinator', 'pos');
        $payload = [
            'cart_json' => json_encode(['cart' => [$this->adult->id => 2]]),
            'customer_name' => 'Walk In', 'client_ref' => 'abc123',
        ];

        $first = $this->actingAs($seller)->withSession(['active_role' => 'Event Coordinator'])
            ->postJson(route('admin.events.tickets.counter.cash', $this->event->slug), $payload)->assertOk()->json();
        $second = $this->actingAs($seller)->withSession(['active_role' => 'Event Coordinator'])
            ->postJson(route('admin.events.tickets.counter.cash', $this->event->slug), $payload)->assertOk()->json();

        $this->assertSame($first['order_id'], $second['order_id']);
        $this->assertSame(1, EventTicketOrder::count());
        $order = EventTicketOrder::first();
        $this->assertSame('Paid', $order->status);
        $this->assertSame('Cash', $order->payment_method);
        $this->assertEquals(100.0, (float) $order->total_amount);
        $this->assertSame($before, $this->donationCounts());
    }

    public function test_eft_terminal_ledger_meta_creates_the_order_once_approved(): void
    {
        $seller = $this->user();
        $cart = json_encode(['cart' => [$this->family->id => 1]]);
        $this->assertEquals(150.0, EventTicketCounter::quoteForCharge($this->event, $cart));

        $meta = EventTicketCounter::ledgerMeta($this->event, ['cart_json' => $cart, 'donor_name' => 'Card Buyer'], $seller->id);
        $this->assertSame('event_ticket_order', $meta['record_type']);

        // Approved even after the type was switched off: the money moved, so it is recorded.
        $this->family->update(['status' => 'Inactive']);
        $orderId = EventTicketCounter::createFromLedgerMeta($meta, 'TXN-1');
        $this->assertSame($orderId, EventTicketCounter::createFromLedgerMeta($meta, 'TXN-1'), 'A repeated poll records nothing new');
        $this->assertSame(1, EventTicketOrder::count());
        $order = EventTicketOrder::find($orderId);
        $this->assertSame('Paid', $order->status);
        $this->assertSame('EFT Terminal', $order->payment_method);
        $this->assertSame(4, EventTicketAttendee::count());

        EventTicketCounter::markRefundedFromTerminal($orderId, 150);
        $this->assertSame('Refunded', $order->fresh()->status);
        $this->assertSame(0, EventTicketPass::where('status', 'valid')->count());
    }

    public function test_stripe_session_marks_paid_or_expired(): void
    {
        $order = EventTicketService::createOrder($this->event, ['channel' => 'online', 'status' => 'Held', 'cart' => [$this->adult->id => 1], 'email' => 'a@example.test']);
        $expected = (int) round((float) $order->total_amount * 100);

        EventTicketStripe::applySession($order, (object) ['id' => 'cs_1', 'payment_status' => 'paid', 'amount_total' => $expected - 1, 'payment_intent' => 'pi_1']);
        $this->assertSame('Held', $order->fresh()->status, 'Underpaid sessions never issue tickets');

        EventTicketStripe::applySession($order->fresh(), (object) ['id' => 'cs_1', 'payment_status' => 'paid', 'amount_total' => $expected, 'payment_intent' => 'pi_1']);
        $paid = $order->fresh();
        $this->assertSame('Paid', $paid->status);
        $this->assertSame('pi_1', $paid->transaction_id);
        $this->assertSame(1, $paid->passes()->count());

        $other = EventTicketService::createOrder($this->event, ['channel' => 'online', 'status' => 'Held', 'cart' => [$this->adult->id => 1]]);
        EventTicketStripe::applySession($other, (object) ['id' => 'cs_2', 'payment_status' => 'unpaid', 'status' => 'expired']);
        $this->assertSame('Expired', $other->fresh()->status);
    }

    public function test_unsigned_ticket_webhook_is_not_trusted_and_leaves_donations_alone(): void
    {
        config(['services.stripe.test_webhook_secret' => null, 'services.stripe.live_webhook_secret' => null]);
        $order = EventTicketService::createOrder($this->event, ['channel' => 'online', 'status' => 'Held', 'cart' => [$this->adult->id => 1]]);
        $order->update(['stripe_session_id' => 'cs_forged']);
        $before = $this->donationCounts();

        $this->postJson(route('stripe.webhook'), [
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_forged', 'payment_status' => 'paid', 'amount_total' => 99999, 'metadata' => ['flow' => 'event_ticket']]],
        ])->assertOk();

        $this->assertSame('Held', $order->fresh()->status);
        $this->assertSame($before, $this->donationCounts());
    }

    public function test_complimentary_tickets_cost_nothing(): void
    {
        $order = EventTicketService::createOrder($this->event, ['channel' => 'comp', 'status' => 'Paid', 'cart' => [$this->adult->id => 3], 'customer_name' => 'Guest of honour']);
        $this->assertEquals(0.0, (float) $order->total_amount);
        $this->assertEquals(150.0, (float) $order->discount_amount);
        $this->assertSame(3, $order->passes->count());
    }

    public function test_donation_add_on_becomes_a_normal_guest_donation(): void
    {
        EventTicketSetting::where('event_id', $this->event->event_id)->update(['donation_addon' => true]);
        $order = $this->paidOrder([$this->adult->id => 1], ['donation' => 25]);

        $this->assertEquals(75.0, (float) $order->total_amount);
        $this->assertNotNull($order->fresh()->donation_record_id);
        $donation = DB::table('donations_without_logins')->find($order->fresh()->donation_record_id);
        $this->assertEquals(25.0, (float) $donation->amount);
        $this->assertSame($this->event->event_id, (int) $donation->event_id);
        $this->assertSame('Donation with tickets', $donation->purpose);
    }

    // ------------------------------------------------------------------ books

    public function test_paper_books_hold_seats_and_return_converts_sold_tickets(): void
    {
        $books = EventTicketService::createBooks($this->event, $this->adult, null, 1, 5, 'Book', null);
        $book = $books->first();
        $settings = EventTicketSetting::forEvent($this->event);
        $this->assertSame(5, EventTicketService::seatsRemaining($this->event, $settings));

        $passes = EventTicketPass::where('book_id', $book->id)->orderBy('id')->get();
        $unsoldProblem = EventTicketService::admitProblem($passes[0]->attendees->first());
        $this->assertStringContainsString('not sold', $unsoldProblem);

        EventTicketService::returnBook($book, $passes->take(3)->pluck('id')->all(), 150, null, null);
        $this->assertSame('returned', $book->fresh()->status);
        $this->assertSame(3, EventTicketPass::where('book_id', $book->id)->where('status', 'valid')->count());
        $this->assertSame(2, EventTicketPass::where('book_id', $book->id)->where('status', 'void')->count());
        $this->assertEquals(150.0, EventTicketService::bookExpected($book->fresh()));
        $this->assertSame(7, EventTicketService::seatsRemaining($this->event, $settings));
    }

    // ------------------------------------------------------------------ check-in

    public function test_check_in_by_seat_qr_ticket_number_and_reference(): void
    {
        $order = $this->paidOrder([$this->family->id => 1]);
        $door = $this->user('Event Coordinator', 'pos');
        $seat = $order->passes->first()->attendees->first();
        $as = fn () => $this->actingAs($door)->withSession(['active_role' => 'Event Coordinator']);

        $as()->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => 'https://x.test/t/' . $seat->token, 'auto' => true])
            ->assertOk()->assertJsonPath('result', 'admitted');
        $as()->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => $seat->token, 'auto' => true])
            ->assertOk()->assertJsonPath('result', 'already');

        $found = $as()->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => strtolower($order->passes->first()->pass_number)])
            ->assertOk()->assertJsonPath('result', 'found')->json();
        $this->assertCount(4, $found['attendees']);

        $ids = collect($found['attendees'])->pluck('id')->all();
        $as()->postJson(route('admin.events.tickets.checkin.admit', $this->event->slug), ['ids' => $ids])
            ->assertOk()->assertJsonPath('admitted', 3)->assertJsonPath('stats.in', 4)->assertJsonPath('stats.sold', 4);

        $as()->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => $order->reference])
            ->assertOk()->assertJsonPath('kind', 'order');
        $as()->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => 'Test Buy'])
            ->assertOk()->assertJsonPath('result', 'search');

        // pos level can't undo; a coordinator can.
        $as()->postJson(route('admin.events.tickets.checkin.undo', $this->event->slug), ['id' => $seat->id])->assertStatus(403);
        $this->actingAs($this->user())->withSession(['active_role' => 'Admin'])->postJson(route('admin.events.tickets.checkin.undo', $this->event->slug), ['id' => $seat->id])->assertOk();
        $this->assertNull($seat->fresh()->checked_in_at);
    }

    public function test_cancelled_tickets_are_refused_at_the_door_and_seats_return(): void
    {
        $order = $this->paidOrder([$this->family->id => 2]);
        EventTicketService::cancel($order, 300, 'Refunded', null);

        $seat = EventTicketAttendee::first();
        $this->actingAs($this->user())->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => $seat->token, 'auto' => true])
            ->assertOk()->assertJsonPath('result', 'invalid');
        $this->assertSame(10, EventTicketService::seatsRemaining($this->event, EventTicketSetting::forEvent($this->event)));
        $this->assertSame('Refunded', $order->fresh()->status);
    }

    public function test_wrong_session_is_refused(): void
    {
        $a = EventTicketSession::create(['event_id' => $this->event->event_id, 'name' => 'Day 1', 'status' => 'Active']);
        $b = EventTicketSession::create(['event_id' => $this->event->event_id, 'name' => 'Day 2', 'status' => 'Active']);
        $order = $this->paidOrder([$this->adult->id => 1], ['session_id' => $a->id]);
        $seat = $order->passes->first()->attendees->first();

        $this->assertSame(0, EventTicketService::checkIn($this->event, [$seat->id], null, $b->id));
        $this->assertSame(1, EventTicketService::checkIn($this->event, [$seat->id], null, $a->id));
    }

    // ------------------------------------------------------------------ permissions & pages

    public function test_permissions_follow_coordinator_levels(): void
    {
        $slug = $this->event->slug;
        $view = $this->user('Event Coordinator', 'view');
        $pos = $this->user('Event Coordinator', 'pos');
        $entry = $this->user('Event Coordinator', 'entry');
        $admin = $this->user('Event Coordinator', 'admin');
        $as = fn ($u) => $this->actingAs($u)->withSession(['active_role' => 'Event Coordinator']);
        $type = ['name' => 'VIP', 'price' => 100, 'seats_per_ticket' => 1, 'min_per_order' => 1, 'channel' => 'both', 'status' => 'Active'];

        $as($view)->get(route('admin.events.tickets', $slug))->assertOk();
        $as($view)->get(route('admin.events.tickets.counter', $slug))->assertForbidden();
        $as($pos)->get(route('admin.events.tickets', $slug))->assertRedirect(route('admin.events.tickets.counter', $slug));
        $as($pos)->get(route('admin.events.tickets.counter', $slug))->assertOk();
        $as($pos)->get(route('admin.events.tickets.checkin', $slug))->assertRedirect(route('admin.events.tickets.counter', $slug) . '?view=checkin');
        $as($entry)->post(route('admin.events.tickets.types.store', $slug), $type)->assertForbidden();
        $as($admin)->post(route('admin.events.tickets.types.store', $slug), $type)->assertRedirect();
        $this->assertDatabaseHas('event_ticket_types', ['event_id' => $this->event->event_id, 'name' => 'VIP']);

        $other = $this->user('Event Coordinator');
        $as($other)->get(route('admin.events.tickets', $slug))->assertForbidden();
    }

    public function test_manager_pages_render_for_an_admin(): void
    {
        $order = $this->paidOrder([$this->family->id => 1]);
        EventTicketService::createBooks($this->event, $this->adult, null, 1, 2, 'Book', null);
        $admin = $this->user();
        $slug = $this->event->slug;

        foreach (['dashboard', 'orders', 'attendees', 'types', 'sessions', 'promos', 'questions', 'books', 'waitlist', 'cash', 'design', 'settings'] as $tab) {
            $this->actingAs($admin)->get(route('admin.events.tickets', $slug) . '?tab=' . $tab)->assertOk();
        }
        $this->actingAs($admin)->get(route('admin.events.tickets.order', [$slug, $order->id]))->assertOk()->assertSee($order->reference);
        $this->actingAs($admin)->get(route('admin.events.tickets.print', [$slug, $order->id]))->assertOk();
        $this->actingAs($admin)->get(route('admin.events.tickets.doorList', $slug))->assertOk()->assertSee('Test Buyer');
        $this->actingAs($admin)->get(route('admin.events.tickets.books.print', [$slug, EventTicketBook::first()->id]))->assertOk();
        $this->actingAs($admin)->get(route('admin.events.tickets.export', $slug))->assertOk();
    }

    // ------------------------------------------------------------------ ticket POS & design

    public function test_every_ticket_section_opens_inside_the_ticket_pos(): void
    {
        $slug = $this->event->slug;
        $admin = $this->user();
        $counter = $this->actingAs($admin)->get(route('admin.events.tickets.counter', $slug) . '?view=checkin');
        $counter->assertOk()->assertSee('data-pos-view="checkin"', false)->assertSee('id="ciResult"', false);
        foreach (['Sell', 'Recent', 'Check-in', 'Dashboard', 'Orders', 'Ticket types', 'Design', 'Books &amp; cash', 'Settings'] as $entry) {
            $counter->assertSee('<span>' . $entry . '</span>', false);
        }
        // Manager sections use the same layout and menu, with tabs inside each group.
        $this->actingAs($admin)->get(route('admin.events.tickets', $slug) . '?tab=promos')->assertOk()
            ->assertSee('pos-rail', false)->assertSee('tk-tabs', false)->assertSee('Promo codes')->assertDontSee('class="crumb"', false);
    }

    public function test_ticket_pos_menu_follows_the_coordinator_level(): void
    {
        $slug = $this->event->slug;
        $as = fn ($u) => $this->actingAs($u)->withSession(['active_role' => 'Event Coordinator']);

        $pos = $as($this->user('Event Coordinator', 'pos'))->get(route('admin.events.tickets.counter', $slug));
        $pos->assertOk()->assertSee('<span>Check-in</span>', false)->assertDontSee('<span>Settings</span>', false)->assertDontSee('<span>Dashboard</span>', false);

        $entry = $as($this->user('Event Coordinator', 'entry'))->get(route('admin.events.tickets.counter', $slug));
        $entry->assertOk()->assertSee('<span>Books &amp; cash</span>', false)->assertDontSee('<span>Design</span>', false)->assertDontSee('<span>Settings</span>', false);
        $as($this->user('Event Coordinator', 'entry'))->get(route('admin.events.tickets', $slug) . '?tab=design')->assertOk()->assertDontSee('id="designForm"', false);

        $view = $as($this->user('Event Coordinator', 'view'))->get(route('admin.events.tickets', $slug));
        $view->assertOk()->assertSee('<span>Dashboard</span>', false)->assertDontSee('<span>Sell</span>', false);
    }

    public function test_coordinators_reach_the_ticket_pos_while_tickets_are_off(): void
    {
        EventTicketSetting::where('event_id', $this->event->event_id)->update(['enabled' => false]);
        $slug = $this->event->slug;
        $this->actingAs($this->user())->get(route('admin.events.tickets.counter', $slug))->assertOk()->assertSee('Tickets are switched off');
        $seller = $this->user('Event Coordinator', 'pos');
        $this->actingAs($seller)->withSession(['active_role' => 'Event Coordinator'])->get(route('admin.events.tickets.counter', $slug))->assertRedirect();
    }

    public function test_ticket_design_saves_pictures_and_shows_on_every_ticket(): void
    {
        $slug = $this->event->slug;
        $dir = public_path('uploads/event-tickets/' . $this->event->event_id);
        try {
            $as = fn ($u) => $this->actingAs($u)->withSession(['active_role' => 'Event Coordinator']);
            $form = [
                'template' => 'banner', 'text_tone' => 'auto', 'title' => 'Temple Renovation Fundraiser', 'subtitle' => 'Gala dinner',
                'logo_mode' => 'temple', 'background_dim' => 40, 'show_date' => 1, 'show_venue' => 1, 'show_price' => 0, 'show_name' => 1,
                'show_temple' => 1, 'show_reference' => 1, 'fine_print' => 'Keep this ticket', 'ticket_note' => 'Doors open 5:30 PM',
                'ticket_color' => '#1D4ED8', 'counter_print' => 'ticket',
            ];

            $admin = $this->user();
            $this->actingAs($admin)->post(route('admin.events.tickets.design', $slug), $form + [
                'logo' => \Illuminate\Http\UploadedFile::fake()->image('logo.png', 300, 300),
                'background' => \Illuminate\Http\UploadedFile::fake()->image('temple.jpg', 2400, 1200),
            ])->assertRedirect();
            $settings = EventTicketSetting::forEvent($this->event->fresh());
            $d = $settings->ticket_design;
            $this->assertSame('banner', $d['template']);
            $this->assertSame('custom', $d['logo_mode']);
            $this->assertFalse($d['show_price']);
            $this->assertSame('#1D4ED8', $settings->ticket_color);
            $this->assertSame('Doors open 5:30 PM', $settings->ticket_note);
            foreach (['logo_path', 'background_path', 'background_render'] as $key) {
                $this->assertFileExists(public_path($d[$key]));
            }
            $this->assertLessThanOrEqual(1600, getimagesize(public_path($d['background_path']))[0]);

            // Previews: page, receipt printer and the PDF renderer; unsaved changes show.
            $preview = route('admin.events.tickets.design.preview', $slug);
            $this->actingAs($admin)->get($preview . '?template=minimal&title=Preview+heading')->assertOk()->assertSee('etk-minimal', false)->assertSee('Preview heading');
            $this->actingAs($admin)->get($preview . '?medium=thermal')->assertOk()->assertSee('Ticket No.');
            $this->assertStringStartsWith('%PDF', $this->actingAs($admin)->get($preview . '?medium=pdf')->getContent());

            // Real tickets: number and QR on the buyer's page, the PDF and both print formats.
            $order = $this->paidOrder([$this->adult->id => 1]);
            $number = $order->passes->first()->pass_number;
            $this->get(route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token]))
                ->assertOk()->assertSee('etk-banner', false)->assertSee($number)->assertSee('Temple Renovation Fundraiser')->assertSee('Doors open 5:30 PM');
            $pdfHtml = view('event-tickets.pdf', \App\Mail\EventTicketsMail::viewData($order->fresh()))->render();
            $this->assertStringContainsString($number, $pdfHtml);
            $this->assertStringContainsString('data:image/jpeg;base64', $pdfHtml);
            $print = route('admin.events.tickets.print', [$slug, $order->id]);
            $this->actingAs($admin)->get($print)->assertOk()->assertSee('etk-banner', false)->assertSee($number);
            $this->actingAs($admin)->get($print . '?format=thermal')->assertOk()->assertSee('class="tk"', false)->assertSee($number);

            // Removing the pictures deletes the files.
            $this->actingAs($admin)->post(route('admin.events.tickets.design', $slug), $form + ['remove_logo' => 1, 'remove_background' => 1])->assertRedirect();
            $after = EventTicketSetting::forEvent($this->event->fresh())->ticket_design;
            $this->assertNull($after['logo_path']);
            $this->assertSame('temple', $after['logo_mode']);
            $this->assertFileDoesNotExist(public_path($d['background_path']));
            $as($this->user('Event Coordinator', 'entry'))->post(route('admin.events.tickets.design', $slug), $form)->assertForbidden();
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }

    public function test_paper_books_print_in_the_ticket_design(): void
    {
        EventTicketService::createBooks($this->event, $this->adult, null, 1, 6, 'Book', null);
        $book = EventTicketBook::first();
        $res = $this->actingAs($this->user())->get(route('admin.events.tickets.books.print', [$this->event->slug, $book->id]));
        $res->assertOk()->assertSee('etk-classic', false);
        foreach ($book->passes as $pass) {
            $res->assertSee($pass->pass_number);
        }
        $html = $res->getContent();
        // Cover page + 6 tickets at 4 to an A4 page = 3 pages; every ticket has a counterfoil,
        // its QR code and a line for the buyer's name.
        $this->assertSame(3, substr_count($html, 'class="tks-page'));
        $this->assertSame(6, substr_count($html, 'class="etkp-foil"'));
        $this->assertSame(6, substr_count($html, 'alt="QR code"'));
        $this->assertSame(6, substr_count($html, 'class="etkp-write"'));

        // The books table shows the book's real first and last ticket numbers.
        $range = $book->passes->first()->pass_number . ' – ' . $book->passes->last()->pass_number;
        $this->actingAs($this->user())->get(route('admin.events.tickets', $this->event->slug) . '?tab=books')->assertOk()->assertSee($range);
    }

    public function test_ticket_numbers_run_in_one_unbroken_sequence_per_event(): void
    {
        // Another event selling at the same time must not leave gaps in this event's numbers.
        $otherId = DB::table('events')->insertGetId(['event_name' => 'Navarathri Night', 'slug' => 'navarathri-night', 'event_date' => now()->addMonth()->toDateString(), 'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now()]);
        EventTicketSetting::create(['event_id' => $otherId, 'enabled' => true, 'online_sales' => true, 'counter_sales' => true, 'capacity' => 50, 'fee_mode' => 'absorb', 'max_per_order' => 20, 'hold_minutes' => 30]);
        $otherType = EventTicketType::create(['event_id' => $otherId, 'name' => 'Adult', 'price' => 10, 'seats_per_ticket' => 1, 'min_per_order' => 1, 'channel' => 'both', 'status' => 'Active']);
        $other = Event::find($otherId);

        $a = $this->paidOrder([$this->adult->id => 2]);
        EventTicketService::createOrder($other, ['channel' => 'counter', 'status' => 'Paid', 'payment_method' => 'Cash', 'cart' => [$otherType->id => 3], 'customer_name' => 'X']);
        EventTicketService::createBooks($this->event, $this->adult, null, 1, 3, 'Book', null);
        $b = $this->paidOrder([$this->adult->id => 1]);

        $prefix = EventTicketSetting::forEvent($this->event)->prefix();
        $numbers = EventTicketPass::where('event_id', $this->event->event_id)->orderBy('id')->pluck('pass_number')->all();
        $this->assertSame(array_map(fn ($n) => $prefix . '-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT), range(1, 6)), $numbers);
        $otherPrefix = EventTicketSetting::forEvent($other)->prefix();
        $this->assertSame($otherPrefix . '-00001', EventTicketPass::where('event_id', $otherId)->orderBy('id')->value('pass_number'));
    }

    public function test_paper_books_hold_their_seats_so_the_event_cannot_be_oversold(): void
    {
        // Capacity 10: a book of 4 leaves 6 for online and counter sales.
        EventTicketService::createBooks($this->event, $this->adult, null, 1, 4, 'Book', null);
        $settings = EventTicketSetting::forEvent($this->event);
        $this->assertSame(6, EventTicketService::seatsRemaining($this->event, $settings));

        try {
            $this->paidOrder([$this->adult->id => 7]);
            $this->fail('Sold more seats than were left.');
        } catch (RuntimeException $e) {
            $this->assertMatchesRegularExpression('/Only 6 .*left/', $e->getMessage());
        }
        $this->paidOrder([$this->adult->id => 6]);
        $this->assertSame(0, EventTicketService::seatsRemaining($this->event, $settings));

        // The book comes back with 1 sold: its 3 unsold tickets are cancelled and the seats reopen.
        $book = EventTicketBook::first();
        EventTicketService::returnBook($book, [$book->passes->first()->id], 50, null, null);
        $this->assertSame(3, EventTicketService::seatsRemaining($this->event, $settings));

        $dash = $this->actingAs($this->user())->get(route('admin.events.tickets', $this->event->slug))->assertOk();
        $dash->assertSee('Seats left');
    }

    public function test_event_portal_shows_ticket_sales_beside_donations(): void
    {
        $plain = $this->paidOrder([$this->adult->id => 2]);                 // $100 of tickets
        $withGift = $this->paidOrder([$this->adult->id => 1], ['donation' => 25, 'customer_name' => 'Gift Buyer']);
        EventTicketService::createBooks($this->event, $this->adult, null, 1, 3, 'Book', null);

        $summary = \App\Services\EventTicketPortalSummary::forEvent($this->event);
        // The $25 donation is already a donation row in the portal: not counted as ticket money.
        $this->assertSame(150.0, $summary['income']);
        $this->assertSame(3, $summary['seats_sold']);
        $this->assertSame(3, $summary['seats_in_books']);
        $this->assertSame(4, $summary['seats_left']);

        $html = $this->actingAs($this->user())->withSession(['active_role' => 'Admin'])
            ->get(route('admin.events.portal', $this->event->slug))->assertOk()->getContent();
        $this->assertStringContainsString('id="viewToggleTickets"', $html);
        $this->assertStringContainsString($plain->reference, $html);
        $this->assertStringContainsString($withGift->reference, $html);
        $this->assertStringContainsString('Ticket sales', $html);
        $this->assertStringContainsString('Event total', $html);
        $this->assertStringContainsString(route('admin.events.tickets.order', [$this->event->slug, $plain->id]), $html);
    }

    public function test_event_portal_without_ticketing_has_no_tickets_tab(): void
    {
        EventTicketSetting::where('event_id', $this->event->event_id)->delete();
        $html = $this->actingAs($this->user())->withSession(['active_role' => 'Admin'])
            ->get(route('admin.events.portal', $this->event->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="viewToggleTickets"', $html);
        $this->assertStringNotContainsString('Event total', $html);
    }

    public function test_counter_prints_four_designed_tickets_to_an_a4_page(): void
    {
        $order = EventTicketService::createOrder($this->event, ['channel' => 'counter', 'status' => 'Paid', 'payment_method' => 'Cash', 'cart' => [$this->adult->id => 5], 'customer_name' => 'Counter Buyer']);
        $html = $this->actingAs($this->user())->get(route('admin.events.tickets.print', [$this->event->slug, $order->id]) . '?format=ticket')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'class="tks-page'));
        $this->assertSame(5, substr_count($html, 'class="tks-slot"'));
        $this->assertSame(5, substr_count($html, 'alt="QR code"'));
        $this->assertStringNotContainsString('class="etkp-foil"', $html);
    }

    public function test_event_portal_has_one_tickets_entry(): void
    {
        $html = $this->actingAs($this->user())->get(route('admin.events.portal', $this->event->slug))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<span>Event Tickets</span>'));
        $this->assertStringNotContainsString('Manage Tickets', $html);
    }

    public function test_public_page_and_free_checkout(): void
    {
        $this->get(route('event-tickets.show', $this->event->slug))->assertOk()->assertSee('Family');

        $free = EventTicketType::create(['event_id' => $this->event->event_id, 'name' => 'Free child', 'price' => 0, 'seats_per_ticket' => 1, 'min_per_order' => 1, 'channel' => 'online', 'status' => 'Active']);
        $response = $this->post(route('event-tickets.checkout', $this->event->slug), [
            'customer_name' => 'Online Buyer', 'email' => 'online@example.test', 'qty' => [$free->id => 2],
        ]);
        $order = EventTicketOrder::where('email', 'online@example.test')->firstOrFail();
        $response->assertRedirect(route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token]));
        $this->assertSame('Paid', $order->status);
        $this->get(route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token]))->assertOk()->assertSee($order->reference);
        $this->get(route('event-tickets.view', ['reference' => $order->reference, 'token' => 'wrong']))->assertNotFound();
    }

    public function test_ticket_email_and_pdf_render_with_one_qr_per_person(): void
    {
        $order = $this->paidOrder([$this->family->id => 1]);

        $mail = new \App\Mail\EventTicketsMail($order->fresh());
        $mail->assertSeeInHtml($order->reference);
        $mail->assertSeeInHtml('not tax-deductible');
        $html = view('event-tickets.pdf', \App\Mail\EventTicketsMail::viewData($order->fresh()))->render();
        $this->assertSame(4, substr_count($html, 'data:image/png;base64'));

        $pdf = $this->get(route('event-tickets.pdf', ['reference' => $order->reference, 'token' => $order->access_token]));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_meal_add_ons_use_no_seats_and_are_collected_not_admitted(): void
    {
        $meal = EventTicketType::create(['event_id' => $this->event->event_id, 'name' => 'Meal pack', 'price' => 15, 'seats_per_ticket' => 0, 'quantity_limit' => 50, 'min_per_order' => 1, 'channel' => 'both', 'status' => 'Active']);
        $settings = EventTicketSetting::forEvent($this->event);

        // Full house (10 seats) still sells meals.
        $order = $this->paidOrder([$this->family->id => 2, $this->adult->id => 2, $meal->id => 3], [
            'answers' => ['attendees' => [['name' => 'P1'], ['name' => 'P2'], ['name' => 'P3'], ['name' => 'P4'], ['name' => 'P5'], ['name' => 'P6'], ['name' => 'P7'], ['name' => 'P8'], ['name' => 'P9'], ['name' => 'P10']]],
        ]);
        $this->assertSame(0, EventTicketService::seatsRemaining($this->event, $settings));
        $this->assertSame(47, EventTicketService::offer($this->event, 'counter')->firstWhere(fn ($o) => $o['type']->id === $meal->id)['remaining']);
        $this->assertSame(10, $order->seatCount());

        $mealPasses = $order->passes->where('ticket_type_id', $meal->id);
        $this->assertCount(3, $mealPasses);
        $this->assertSame(1, $mealPasses->first()->attendees->count(), 'One QR per meal');
        $this->assertSame('P10', $order->passes->where('ticket_type_id', $this->adult->id)->last()->attendees->first()->attendee_name, 'Meals take no names from the list');

        $door = $this->user();
        $mealQr = $mealPasses->first()->attendees->first();
        $this->actingAs($door)->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => $mealQr->token, 'auto' => true])
            ->assertJsonPath('result', 'admitted')->assertJsonPath('attendees.0.addon', true)->assertJsonPath('stats.in', 0)->assertJsonPath('stats.sold', 10);
        $this->actingAs($door)->postJson(route('admin.events.tickets.checkin.lookup', $this->event->slug), ['code' => $mealQr->token, 'auto' => true])
            ->assertJsonPath('result', 'already');

        $this->actingAs($door)->get(route('admin.events.tickets.doorList', $this->event->slug))->assertOk()->assertDontSee('Meal pack');
    }

    public function test_details_only_event_page_offers_tickets_once_they_are_on_sale(): void
    {
        DB::table('events')->where('event_id', $this->event->event_id)->update(['public_page_mode' => 'details']);

        $this->get(route('events.show', $this->event->slug))->assertOk()
            ->assertSee('Tickets are on sale now')->assertSee(route('event-tickets.show', $this->event->slug), false)
            ->assertDontSee('More details and tickets coming soon')->assertDontSee('Tickets coming soon');

        EventTicketSetting::where('event_id', $this->event->event_id)->update(['online_sales' => false]);
        $this->get(route('events.show', $this->event->slug))->assertOk()
            ->assertSee('More details and tickets coming soon')->assertDontSee('Tickets are on sale now');
    }

    public function test_ticket_page_links_to_a_donation_page_instead_of_the_add_on(): void
    {
        EventTicketSetting::where('event_id', $this->event->event_id)->update([
            'donation_addon' => false, 'donation_link' => '/events/kumbabishekam-2027', 'donation_addon_label' => 'Support the Kumbabishekam',
        ]);
        $this->get(route('event-tickets.show', $this->event->slug))->assertOk()
            ->assertSee('Support the Kumbabishekam')
            ->assertSee(url('/events/kumbabishekam-2027'), false)
            ->assertDontSee('id="donationInput"', false)
            ->assertSee('Booking summary');

        // Only site paths and https links are used.
        EventTicketSetting::where('event_id', $this->event->event_id)->update(['donation_link' => 'javascript:alert(1)']);
        $this->assertNull(EventTicketSetting::forEvent($this->event)->donationLinkUrl());
        $this->actingAs($this->user())->post(route('admin.events.tickets.settings', $this->event->slug), [
            'sold_out_action' => 'closed', 'max_per_order' => 10, 'hold_minutes' => 30, 'fee_mode' => 'buyer',
            'fee_percent' => 1.75, 'fee_fixed' => 0.30, 'fee_label' => 'Card fee', 'attendee_names' => 'booking',
            'donation_link' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('donation_link');
    }

    public function test_ticket_card_payments_ignore_the_donation_stripe_switch(): void
    {
        \App\Models\Setting::set('stripe_enabled', '0');
        config(['services.stripe.test_secret' => 'sk_test_x', 'services.stripe.live_secret' => 'sk_live_x']);
        $this->assertTrue(EventTicketStripe::available());

        config(['services.stripe.test_secret' => null, 'services.stripe.live_secret' => null]);
        $this->assertFalse(EventTicketStripe::available());
    }

    public function test_public_checkout_rejects_bots_and_paid_orders_without_stripe(): void
    {
        config(['services.stripe.test_secret' => null, 'services.stripe.live_secret' => null]);
        $this->post(route('event-tickets.checkout', $this->event->slug), [
            'customer_name' => 'Bot', 'email' => 'bot@example.test', 'qty' => [$this->adult->id => 1], 'website' => 'spam',
        ])->assertRedirect();
        $this->post(route('event-tickets.checkout', $this->event->slug), [
            'customer_name' => 'Buyer', 'email' => 'b@example.test', 'qty' => [$this->adult->id => 1],
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, EventTicketOrder::count());
    }

    public function test_ticket_page_says_opening_soon_or_closed_when_not_selling(): void
    {
        $url = route('event-tickets.show', $this->event->slug);

        // Switched off and nothing sold yet: opening soon, nothing to buy.
        EventTicketSetting::where('event_id', $this->event->event_id)->update(['enabled' => false]);
        $this->get($url)->assertOk()->assertSee('Tickets will open soon')->assertDontSee('id="buyForm"', false);
        $this->assertFalse(\App\Services\EventTicketAccess::sellingOnline($this->event->fresh()));

        // No ticket settings at all: still opening soon, not a 404.
        EventTicketSetting::where('event_id', $this->event->event_id)->delete();
        $this->get($url)->assertOk()->assertSee('Tickets will open soon');

        // A start time in the future names it.
        EventTicketSetting::create(['event_id' => $this->event->event_id, 'enabled' => true, 'online_sales' => true, 'sales_open_at' => now()->addDays(3)->setTime(9, 0)]);
        $this->get($url)->assertOk()->assertSee('Tickets will open soon')->assertSee('Online booking opens');

        // After the closing time: closed.
        EventTicketSetting::where('event_id', $this->event->event_id)->update(['sales_open_at' => null, 'sales_close_at' => now()->subHour()]);
        $this->get($url)->assertOk()->assertSee('Ticket sales have closed')->assertDontSee('Tickets will open soon');

        // Switched off after tickets were sold: closed.
        EventTicketSetting::where('event_id', $this->event->event_id)->update(['sales_close_at' => null]);
        EventTicketService::createOrder($this->event, ['channel' => 'counter', 'status' => 'Paid', 'payment_method' => 'Cash', 'cart' => [$this->adult->id => 1]]);
        EventTicketSetting::where('event_id', $this->event->event_id)->update(['enabled' => false]);
        $this->get($url)->assertOk()->assertSee('Ticket sales have closed');

        // Unknown events are still a 404.
        $this->get(route('event-tickets.show', 'no-such-event'))->assertNotFound();
    }

    public function test_test_mode_runs_one_events_tickets_on_the_sandbox_keys(): void
    {
        config([
            'services.stripe.test_secret' => 'sk_test_main', 'services.stripe.live_secret' => 'sk_live_main',
            'services.stripe_accounts.fundraiser.test_secret' => 'sk_test_fund', 'services.stripe_accounts.fundraiser.live_secret' => 'sk_live_fund',
            'services.stripe_accounts.fundraiser.test_webhook_secret' => 'whsec_fund_test', 'services.stripe_accounts.fundraiser.live_webhook_secret' => 'whsec_fund_live',
        ]);
        $this->app['env'] = 'production';
        \App\Models\Setting::set('stripe_mode', 'live');
        $settings = EventTicketSetting::where('event_id', $this->event->event_id)->first();
        $settings->update(['stripe_account' => 'fundraiser']);

        $this->assertSame('live', EventTicketStripe::modeFor($settings->fresh()));
        $settings->update(['stripe_test_mode' => true]);
        $this->assertSame('test', EventTicketStripe::modeFor($settings->fresh()));
        $this->assertSame('sk_test_fund', \App\Services\StripeConfigService::secretFor('fundraiser', 'test'));
        // Donations and the rest of the site stay live.
        $this->assertSame('live', \App\Services\StripeConfigService::mode());
        $this->assertSame('sk_live_main', \App\Services\StripeConfigService::secret());

        $this->get(route('event-tickets.show', $this->event->slug))->assertOk()->assertSee('Test mode.');

        // A sandbox order settles from the sandbox webhook on the same address...
        $order = $this->heldOnlineOrder('cs_sandbox', 'fundraiser');
        $order->update(['stripe_mode' => 'test']);
        $this->signedPost(route('stripe.webhook.account', 'fundraiser'), $this->completedEvent($order), 'whsec_fund_test')->assertOk();
        $this->assertSame('Paid', $order->fresh()->status);
        // ...and counts for no money on the portal.
        $summary = \App\Services\EventTicketPortalSummary::forEvent($this->event);
        $this->assertSame(0.0, (float) $summary['income']);

        // A live order still settles from the live webhook.
        $live = $this->heldOnlineOrder('cs_live', 'fundraiser');
        $live->update(['stripe_mode' => 'live']);
        $this->signedPost(route('stripe.webhook.account', 'fundraiser'), $this->completedEvent($live), 'whsec_fund_live')->assertOk();
        $this->assertSame('Paid', $live->fresh()->status);
    }

    public function test_only_a_system_admin_switches_ticket_test_mode(): void
    {
        $settingsUrl = route('admin.events.tickets.settings', $this->event->slug);
        $form = fn (array $extra = []) => array_merge([
            'enabled' => 1, 'online_sales' => 1, 'counter_sales' => 1, 'sold_out_action' => 'closed', 'max_per_order' => 20,
            'hold_minutes' => 30, 'fee_mode' => 'buyer', 'fee_percent' => 2, 'fee_fixed' => 0.30, 'fee_label' => 'Card fee',
            'attendee_names' => 'booking',
        ], $extra);

        $this->actingAs($this->user('Event Coordinator', 'manager'))->post($settingsUrl, $form(['stripe_test_mode' => 1]));
        $this->assertFalse((bool) EventTicketSetting::where('event_id', $this->event->event_id)->value('stripe_test_mode'));

        $this->actingAs($this->user('Admin'))->withSession(['active_role' => 'Admin'])->post($settingsUrl, $form(['stripe_test_mode' => 1]));
        $this->assertTrue((bool) EventTicketSetting::where('event_id', $this->event->event_id)->value('stripe_test_mode'));
    }

    public function test_settings_save(): void
    {
        $this->actingAs($this->user())->post(route('admin.events.tickets.settings', $this->event->slug), [
            'enabled' => 1, 'online_sales' => 1, 'counter_sales' => 1, 'capacity' => 300,
            'sold_out_action' => 'waitlist', 'max_per_order' => 10, 'hold_minutes' => 30,
            'fee_mode' => 'absorb', 'fee_percent' => 1.75, 'fee_fixed' => 0.30, 'fee_label' => 'Card fee',
            'attendee_names' => 'each', 'counter_payment_methods' => ['Cash'],
        ])->assertRedirect();
        $s = EventTicketSetting::where('event_id', $this->event->event_id)->first();
        $this->assertSame(300, $s->capacity);
        $this->assertSame('absorb', $s->fee_mode);
        $this->assertSame(['Cash'], $s->counterMethods());
    }

    // ------------------------------------------------------------------ per-event Stripe account

    private function fundraiserKeys(?string $webhookSecret = 'whsec_fund'): void
    {
        config([
            'services.stripe.test_secret' => 'sk_test_main', 'services.stripe.test_webhook_secret' => 'whsec_main',
            'services.stripe_accounts.fundraiser.label' => 'Fundraiser',
            'services.stripe_accounts.fundraiser.test_secret' => 'sk_test_fund',
            'services.stripe_accounts.fundraiser.test_webhook_secret' => $webhookSecret,
        ]);
    }

    private function signedPost(string $url, array $payload, string $secret)
    {
        $body = json_encode($payload);
        $ts = time();
        $sig = 't=' . $ts . ',v1=' . hash_hmac('sha256', $ts . '.' . $body, $secret);

        return $this->call('POST', $url, [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body);
    }

    private function heldOnlineOrder(string $session, ?string $account): EventTicketOrder
    {
        $order = EventTicketService::createOrder($this->event, ['channel' => 'online', 'status' => 'Held', 'cart' => [$this->adult->id => 1]]);
        $order->update(['stripe_session_id' => $session, 'stripe_account' => $account]);

        return $order->fresh();
    }

    private function completedEvent(EventTicketOrder $order): array
    {
        return [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => $order->stripe_session_id, 'payment_status' => 'paid', 'status' => 'complete',
                'amount_total' => (int) round((float) $order->total_amount * 100), 'payment_intent' => 'pi_' . $order->id,
                'metadata' => ['flow' => 'event_ticket'],
            ]],
        ];
    }

    public function test_main_account_is_the_default_and_a_chosen_account_needs_its_own_keys(): void
    {
        config(['services.stripe.test_secret' => 'sk_test_main', 'services.stripe_accounts.fundraiser.test_secret' => null]);
        $settings = EventTicketSetting::forEvent($this->event);
        $this->assertSame('main', EventTicketStripe::accountFor($settings));
        $this->assertTrue(EventTicketStripe::available($settings));

        $settings->update(['stripe_account' => 'fundraiser']);
        $this->assertSame('fundraiser', EventTicketStripe::accountFor($settings->fresh()));
        $this->assertFalse(EventTicketStripe::available($settings->fresh()));

        config(['services.stripe_accounts.fundraiser.test_secret' => 'sk_test_fund']);
        $this->assertTrue(EventTicketStripe::available($settings->fresh()));
        $this->assertSame('sk_test_fund', \App\Services\StripeConfigService::secretFor('fundraiser'));
        $this->assertSame('sk_test_main', \App\Services\StripeConfigService::secretFor('main'));

        // An account that isn't in the config falls back to main rather than failing open.
        $settings->update(['stripe_account' => 'nosuch']);
        $this->assertSame('main', EventTicketStripe::accountFor($settings->fresh()));
    }

    public function test_settings_save_the_stripe_account_and_reject_unknown_ones(): void
    {
        $base = [
            'enabled' => 1, 'online_sales' => 1, 'counter_sales' => 1, 'sold_out_action' => 'closed',
            'max_per_order' => 10, 'hold_minutes' => 30, 'fee_mode' => 'buyer', 'fee_percent' => 1.75,
            'fee_fixed' => 0.30, 'fee_label' => 'Card fee', 'attendee_names' => 'booking',
        ];
        $admin = $this->user();
        $url = route('admin.events.tickets.settings', $this->event->slug);
        $this->actingAs($admin)->post($url, $base + ['stripe_account' => 'fundraiser'])->assertRedirect();
        $this->assertSame('fundraiser', EventTicketSetting::where('event_id', $this->event->event_id)->value('stripe_account'));

        $this->actingAs($admin)->post($url, $base + ['stripe_account' => 'nosuch'])->assertSessionHasErrors('stripe_account');
        $this->assertSame('fundraiser', EventTicketSetting::where('event_id', $this->event->event_id)->value('stripe_account'));

        $this->actingAs($admin)->post($url, $base + ['stripe_account' => 'main'])->assertRedirect();
        $this->assertNull(EventTicketSetting::where('event_id', $this->event->event_id)->value('stripe_account'));

        $this->actingAs($admin)->get(route('admin.events.tickets', ['event' => $this->event->slug, 'tab' => 'settings']))
            ->assertOk()->assertSee('Stripe account for online ticket sales');
    }

    public function test_account_webhook_pays_its_own_orders_only_and_checks_the_signature(): void
    {
        $this->fundraiserKeys();
        $before = $this->donationCounts();
        $fund = $this->heldOnlineOrder('cs_fund', 'fundraiser');
        $main = $this->heldOnlineOrder('cs_main', null);
        $url = route('stripe.webhook.account', 'fundraiser');

        // Wrong signature: refused.
        $this->signedPost($url, $this->completedEvent($fund), 'whsec_wrong')->assertStatus(400);
        $this->assertSame('Held', $fund->fresh()->status);

        // A main-account order arriving on the fundraiser address is ignored.
        $this->signedPost($url, $this->completedEvent($main), 'whsec_fund')->assertOk();
        $this->assertSame('Held', $main->fresh()->status);

        $this->signedPost($url, $this->completedEvent($fund), 'whsec_fund')->assertOk();
        $this->assertSame('Paid', $fund->fresh()->status);
        $this->assertSame($before, $this->donationCounts());

        // The shared main webhook ignores fundraiser orders, even correctly signed for main.
        $fund2 = $this->heldOnlineOrder('cs_fund2', 'fundraiser');
        $this->signedPost(route('stripe.webhook'), $this->completedEvent($fund2), 'whsec_main')->assertOk();
        $this->assertSame('Held', $fund2->fresh()->status);

        // ...while main orders still settle there exactly as before.
        $this->signedPost(route('stripe.webhook'), $this->completedEvent($main), 'whsec_main')->assertOk();
        $this->assertSame('Paid', $main->fresh()->status);

        // Unknown accounts and "main" have no address of their own.
        $this->signedPost(route('stripe.webhook.account', 'nosuch'), $this->completedEvent($fund2), 'whsec_fund')->assertNotFound();
        $this->signedPost(route('stripe.webhook.account', 'main'), $this->completedEvent($fund2), 'whsec_main')->assertNotFound();
    }

    public function test_unsigned_account_webhook_is_not_trusted(): void
    {
        $this->fundraiserKeys(null);
        $fund = $this->heldOnlineOrder('cs_fund_unsigned', 'fundraiser');
        $this->postJson(route('stripe.webhook.account', 'fundraiser'), $this->completedEvent($fund))->assertOk();
        // It asked Stripe (which fails here with a fake key) instead of trusting the payload.
        $this->assertSame('Held', $fund->fresh()->status);
    }

    public function test_refunds_without_a_stripe_payment_are_refused_whatever_the_account(): void
    {
        $this->fundraiserKeys();
        $order = $this->heldOnlineOrder('cs_r', 'fundraiser');
        $this->assertSame('fundraiser', EventTicketStripe::accountOf($order));
        $this->assertSame('main', EventTicketStripe::accountOf($this->heldOnlineOrder('cs_r2', null)));
        [$ok] = EventTicketStripe::refund($order, 10);
        $this->assertFalse($ok);
    }

    public function test_live_stripe_keys_are_only_used_on_the_production_site(): void
    {
        \App\Models\Setting::set('stripe_mode', 'live');
        config(['services.stripe.test_secret' => 'sk_test_main', 'services.stripe.live_secret' => 'sk_live_main']);
        $this->assertSame('test', \App\Services\StripeConfigService::mode());
        $this->assertSame('sk_test_main', \App\Services\StripeConfigService::secret());

        $this->app['env'] = 'production';
        $this->assertSame('live', \App\Services\StripeConfigService::mode());
        $this->assertSame('sk_live_main', \App\Services\StripeConfigService::secret());
        $this->app['env'] = 'testing';
    }

    public function test_checkout_lines_are_itemised_and_add_up_or_fall_back_to_one_line(): void
    {
        $order = EventTicketService::createOrder($this->event, ['channel' => 'online', 'status' => 'Held', 'cart' => [$this->adult->id => 2, $this->family->id => 1]]);
        $order->load(['items', 'event']);
        $settings = EventTicketSetting::forEvent($this->event);
        $lines = EventTicketStripe::lineItems($order, $settings, 'Dinner');
        $this->assertGreaterThanOrEqual(3, count($lines)); // Adult, Family, card fee
        $sum = collect($lines)->sum(fn ($l) => $l['price_data']['unit_amount'] * $l['quantity']);
        $this->assertSame((int) round((float) $order->total_amount * 100), $sum);
        $this->assertContains('Adult', collect($lines)->pluck('price_data.product_data.name')->all());

        $order->update(['discount_amount' => 10, 'total_amount' => (float) $order->total_amount - 10]);
        $lines = EventTicketStripe::lineItems($order->fresh(['items', 'event']), $settings, 'Dinner');
        $this->assertCount(1, $lines);
        $this->assertSame((int) round(((float) $order->fresh()->total_amount) * 100), $lines[0]['price_data']['unit_amount']);
    }

    public function test_a_processing_bank_payment_keeps_seats_until_it_succeeds_or_fails(): void
    {
        $this->fundraiserKeys();
        $order = $this->heldOnlineOrder('cs_bank', 'fundraiser');
        $event = $this->completedEvent($order);
        $event['data']['object']['payment_status'] = 'unpaid';
        $url = route('stripe.webhook.account', 'fundraiser');

        $this->signedPost($url, $event, 'whsec_fund')->assertOk();
        $order->refresh();
        $this->assertSame('Held', $order->status);
        $this->assertTrue($order->hold_expires_at->gt(now()->addDays(6)));

        $failed = $event;
        $failed['type'] = 'checkout.session.async_payment_failed';
        $this->signedPost($url, $failed, 'whsec_fund')->assertOk();
        $this->assertSame('Expired', $order->fresh()->status);

        $other = $this->heldOnlineOrder('cs_bank2', 'fundraiser');
        $ok = $this->completedEvent($other);
        $ok['type'] = 'checkout.session.async_payment_succeeded';
        $this->signedPost($url, $ok, 'whsec_fund')->assertOk();
        $this->assertSame('Paid', $other->fresh()->status);
    }
}
