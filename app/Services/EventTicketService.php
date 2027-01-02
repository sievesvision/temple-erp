<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventTicketAttendee;
use App\Models\EventTicketBook;
use App\Models\EventTicketOrder;
use App\Models\EventTicketOrderItem;
use App\Models\EventTicketPass;
use App\Models\EventTicketPromoCode;
use App\Models\EventTicketQuestion;
use App\Models\EventTicketSession;
use App\Models\EventTicketSetting;
use App\Models\EventTicketType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Event ticketing: what's on sale, how many seats are left, pricing, creating orders,
 * issuing tickets (passes + one attendee/QR per seat), paper books, check-in and refunds.
 *
 * Capacity is counted in seats. A ticket type says how many seats one ticket uses (a
 * family ticket = 4). Seats are taken by issued tickets (valid), tickets printed in a
 * paper book that hasn't come back yet (unsold), and online bookings still inside their
 * payment hold.
 */
class EventTicketService
{
    // ------------------------------------------------------------------ availability

    public static function sessions(Event $event): Collection
    {
        return EventTicketSession::where('event_id', $event->event_id)->active()->orderBy('sort_order')->orderBy('starts_at')->get();
    }

    /** Whether this channel ('online'|'counter') is selling right now. */
    public static function isSelling(Event $event, string $channel, ?EventTicketSetting $settings = null): bool
    {
        $settings ??= EventTicketSetting::forEvent($event);
        if (!$settings->exists || !$settings->enabled) {
            return false;
        }
        if ($channel === 'online' && !$settings->online_sales) {
            return false;
        }
        if ($channel === 'counter' && !$settings->counter_sales) {
            return false;
        }

        return $settings->withinSalesWindow();
    }

    /**
     * Why online sales aren't open, for the public page: "soon" (not started yet, or not
     * switched on and nothing sold) or "closed" (the closing time or the event has passed,
     * or sales were switched off after tickets were sold).
     */
    public static function closedStatus(Event $event, EventTicketSetting $settings): string
    {
        $now = now();
        if ($settings->sales_close_at && $now->gt($settings->sales_close_at)) {
            return 'closed';
        }
        if ($event->event_date && \Illuminate\Support\Carbon::parse($event->event_date)->endOfDay()->lt($now)) {
            return 'closed';
        }
        if ($settings->enabled && $settings->online_sales && $settings->sales_open_at && $now->lt($settings->sales_open_at)) {
            return 'soon';
        }
        $sold = $settings->exists && EventTicketOrder::where('event_id', $event->event_id)->whereIn('status', ['Paid', 'Refunded'])->exists();

        return $sold ? 'closed' : 'soon';
    }

    /** Seats used by tickets and live holds, for the whole event or one session. */
    public static function seatsTaken(int $eventId, ?int $sessionId = null, bool $wholeEvent = false): int
    {
        $passes = EventTicketPass::where('event_id', $eventId)->whereIn('status', ['valid', 'unsold']);
        if (!$wholeEvent) {
            $passes->where('session_id', $sessionId);
        }
        $seats = (int) $passes->sum('seats');

        $held = EventTicketOrderItem::join('event_ticket_orders', 'event_ticket_orders.id', '=', 'event_ticket_order_items.order_id')
            ->where('event_ticket_orders.event_id', $eventId)
            ->where('event_ticket_orders.status', 'Held')
            ->where('event_ticket_orders.hold_expires_at', '>', now());
        if (!$wholeEvent) {
            $held->where('event_ticket_orders.session_id', $sessionId);
        }
        $seats += (int) $held->sum(DB::raw('event_ticket_order_items.quantity * event_ticket_order_items.seats_per_ticket'));

        return $seats;
    }

    /** Tickets of one type taken (issued, in a book, or held), optionally within a session. */
    public static function typeTaken(EventTicketType $type, ?int $sessionId = null): int
    {
        $passes = EventTicketPass::where('ticket_type_id', $type->id)->whereIn('status', ['valid', 'unsold']);
        $held = EventTicketOrderItem::join('event_ticket_orders', 'event_ticket_orders.id', '=', 'event_ticket_order_items.order_id')
            ->where('event_ticket_order_items.ticket_type_id', $type->id)
            ->where('event_ticket_orders.status', 'Held')
            ->where('event_ticket_orders.hold_expires_at', '>', now());
        if ($sessionId) {
            $passes->where('session_id', $sessionId);
            $held->where('event_ticket_orders.session_id', $sessionId);
        }

        return (int) $passes->count() + (int) $held->sum('event_ticket_order_items.quantity');
    }

    /** Seats still free (null = no limit set). Applies the event limit and the session limit. */
    public static function seatsRemaining(Event $event, EventTicketSetting $settings, ?EventTicketSession $session = null): ?int
    {
        $limits = [];
        if ($settings->capacity) {
            $limits[] = $settings->capacity - self::seatsTaken($event->event_id, null, true);
        }
        if ($session && $session->capacity) {
            $limits[] = $session->capacity - self::seatsTaken($event->event_id, $session->id);
        }

        return $limits ? max(0, min($limits)) : null;
    }

    /** How many more tickets of this type can be sold (null = no limit). */
    public static function typeRemaining(EventTicketType $type, ?int $seatsRemaining, ?EventTicketSession $session = null): ?int
    {
        $limits = [];
        if ($type->quantity_limit) {
            $limits[] = $type->quantity_limit - self::typeTaken($type, $type->session_id ? null : $session?->id);
        }
        if ($seatsRemaining !== null && !$type->isAddon()) {
            $limits[] = intdiv($seatsRemaining, $type->seats());
        }

        return $limits ? max(0, min($limits)) : null;
    }

    /**
     * Ticket types on offer for a channel/session, each with price and how many are left.
     *
     * @return Collection<int, array{type: EventTicketType, price: float, remaining: ?int, early_bird: bool}>
     */
    public static function offer(Event $event, string $channel, ?EventTicketSession $session = null, ?EventTicketPromoCode $promo = null): Collection
    {
        $settings = EventTicketSetting::forEvent($event);
        $seatsRemaining = self::seatsRemaining($event, $settings, $session);

        return EventTicketType::where('event_id', $event->event_id)->active()
            ->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn ($t) => $t->sellsOn($channel))
            ->filter(fn ($t) => !$t->session_id || !$session || $t->session_id === $session->id)
            ->filter(fn ($t) => !$t->hidden || ($promo && $promo->unlocksType($t->id)) || $channel === 'counter')
            ->filter(fn ($t) => $t->withinSalesWindow())
            ->map(fn ($t) => [
                'type' => $t,
                'price' => $t->currentPrice(),
                'early_bird' => $t->isEarlyBird(),
                'remaining' => self::typeRemaining($t, $seatsRemaining, $session),
            ])
            ->values();
    }

    public static function isSoldOut(Event $event, ?EventTicketSession $session = null): bool
    {
        $offer = self::offer($event, 'online', $session);

        return $offer->isNotEmpty() && $offer->every(fn ($o) => $o['remaining'] === 0);
    }

    // ------------------------------------------------------------------ pricing

    public static function findPromo(Event $event, ?string $code): ?EventTicketPromoCode
    {
        $code = EventTicketPromoCode::normalise($code);
        if ($code === '') {
            return null;
        }

        return EventTicketPromoCode::where('event_id', $event->event_id)->where('code', $code)->first();
    }

    /**
     * Prices a cart. $cart is [type_id => quantity]. Throws RuntimeException with a
     * buyer-friendly message when the cart can't be sold.
     *
     * @return array{lines: array, subtotal: float, discount: float, donation: float, fee: float, total: float, seats: int, tickets: int, promo: ?EventTicketPromoCode}
     */
    public static function quote(Event $event, array $cart, string $channel, ?EventTicketSession $session, ?string $promoCode = null, float $donation = 0.0, bool $enforceAvailability = true): array
    {
        $settings = EventTicketSetting::forEvent($event);

        $promo = null;
        if ($promoCode !== null && trim($promoCode) !== '') {
            $promo = self::findPromo($event, $promoCode);
            if (!$promo) {
                throw new RuntimeException('That promo code was not found.');
            }
            if ($enforceAvailability && ($reason = $promo->unusableReason())) {
                throw new RuntimeException($reason);
            }
        }

        $offer = self::offer($event, $channel, $session, $promo)->keyBy(fn ($o) => $o['type']->id);
        $lines = [];
        $tickets = 0;
        $seats = 0;
        foreach ($cart as $typeId => $qty) {
            $qty = (int) $qty;
            if ($qty < 1) {
                continue;
            }
            $o = $offer->get((int) $typeId);
            if (!$o && !$enforceAvailability) {
                // Already paid for (an approved terminal charge): record it even if the
                // type has since been switched off.
                $fallback = EventTicketType::where('event_id', $event->event_id)->find((int) $typeId);
                $o = $fallback ? ['type' => $fallback, 'price' => $fallback->currentPrice(), 'remaining' => null] : null;
            }
            if (!$o) {
                throw new RuntimeException('One of the selected tickets is not available.');
            }
            $type = $o['type'];
            if ($enforceAvailability && $qty < max(1, (int) $type->min_per_order)) {
                throw new RuntimeException("{$type->name}: at least {$type->min_per_order} per booking.");
            }
            if ($enforceAvailability && $type->max_per_order && $qty > $type->max_per_order) {
                throw new RuntimeException("{$type->name}: at most {$type->max_per_order} per booking.");
            }
            if ($enforceAvailability && $o['remaining'] !== null && $qty > $o['remaining']) {
                throw new RuntimeException($o['remaining'] === 0
                    ? "{$type->name} is sold out."
                    : "Only {$o['remaining']} {$type->name} ticket(s) left.");
            }
            $lines[] = [
                'type' => $type,
                'ticket_type_id' => $type->id,
                'name' => $type->name,
                'unit_price' => round($o['price'], 2),
                'quantity' => $qty,
                'seats_per_ticket' => $type->seats(),
                'line_total' => round($o['price'] * $qty, 2),
            ];
            $tickets += $qty;
            $seats += $qty * $type->seats();
        }

        if (!$lines) {
            throw new RuntimeException('Please choose at least one ticket.');
        }
        if ($channel === 'online' && $settings->max_per_order && $tickets > $settings->max_per_order) {
            throw new RuntimeException("At most {$settings->max_per_order} tickets per booking.");
        }
        if ($enforceAvailability) {
            $seatsLeft = self::seatsRemaining($event, $settings, $session);
            if ($seatsLeft !== null && $seats > $seatsLeft) {
                throw new RuntimeException($seatsLeft === 0 ? 'Sorry, this event is sold out.' : "Only {$seatsLeft} seat(s) left.");
            }
        }

        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);

        $discount = 0.0;
        if ($promo && $promo->discount_type !== 'none') {
            $eligible = round(array_sum(array_map(fn ($l) => $promo->appliesToType($l['ticket_type_id']) ? $l['line_total'] : 0, $lines)), 2);
            $discount = $promo->discount_type === 'percent'
                ? round($eligible * min(100, (float) $promo->discount_value) / 100, 2)
                : min($eligible, round((float) $promo->discount_value, 2));
        }

        $donation = $settings->donation_addon && $event->acceptsDonationsSwitch() && $channel !== 'comp' ? max(0.0, round($donation, 2)) : 0.0;
        $beforeFee = round($subtotal - $discount + $donation, 2);
        $fee = 0.0;
        if ($channel === 'online' && $settings->buyerPaysFee() && $beforeFee > 0) {
            $fee = round($beforeFee * (float) $settings->fee_percent / 100 + (float) $settings->fee_fixed, 2);
        }

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'donation' => $donation,
            'fee' => $fee,
            'total' => round($beforeFee + $fee, 2),
            'seats' => $seats,
            'tickets' => $tickets,
            'promo' => $promo,
        ];
    }

    // ------------------------------------------------------------------ orders

    public static function newReference(EventTicketSetting $settings): string
    {
        do {
            $ref = $settings->prefix() . '-' . strtoupper(Str::random(6));
            $ref = str_replace(['0', 'O', 'I', '1'], ['7', 'P', 'K', '8'], $ref);
        } while (EventTicketOrder::where('reference', $ref)->exists());

        return $ref;
    }

    /**
     * Creates an order. $data keys: channel (online|counter|comp), session_id, cart
     * [type_id => qty], promo_code, donation, customer_name, email, mobile, answers
     * (['booking' => [qid => value], 'attendees' => [[name, answers]...]]), payment_method,
     * transaction_id, status (Held|Paid), sold_by, notes, enforce_availability.
     *
     * Runs under a lock on the event's settings row so two buyers can't take the last seats.
     */
    public static function createOrder(Event $event, array $data): EventTicketOrder
    {
        $order = DB::transaction(function () use ($event, $data) {
            $settings = EventTicketSetting::where('event_id', $event->event_id)->lockForUpdate()->first()
                ?? EventTicketSetting::forEvent($event);
            $session = !empty($data['session_id'])
                ? EventTicketSession::where('event_id', $event->event_id)->find($data['session_id'])
                : null;

            $channel = $data['channel'] ?? 'online';
            $quote = self::quote(
                $event,
                $data['cart'] ?? [],
                $channel === 'comp' ? 'counter' : $channel,
                $session,
                $data['promo_code'] ?? null,
                (float) ($data['donation'] ?? 0),
                $data['enforce_availability'] ?? true
            );

            $status = $data['status'] ?? 'Held';
            $total = $channel === 'comp' ? 0.0 : $quote['total'];

            $order = EventTicketOrder::create([
                'event_id' => $event->event_id,
                'session_id' => $session?->id,
                'reference' => self::newReference($settings),
                'access_token' => Str::random(40),
                'status' => $status,
                'channel' => $channel,
                'customer_name' => $data['customer_name'] ?? null,
                'email' => $data['email'] ?? null,
                'mobile' => $data['mobile'] ?? null,
                'payment_method' => $channel === 'comp' ? 'Complimentary' : ($data['payment_method'] ?? null),
                'transaction_id' => $data['transaction_id'] ?? null,
                'subtotal' => $quote['subtotal'],
                'discount_amount' => $channel === 'comp' ? $quote['subtotal'] : $quote['discount'],
                'fee_amount' => $channel === 'comp' ? 0 : $quote['fee'],
                'donation_amount' => $channel === 'comp' ? 0 : $quote['donation'],
                'total_amount' => $total,
                'promo_code_id' => $quote['promo']?->id,
                'promo_code' => $quote['promo']?->code,
                'answers' => $data['answers'] ?? null,
                'notes' => $data['notes'] ?? null,
                'hold_expires_at' => $status === 'Held' ? now()->addMinutes(max(30, (int) $settings->hold_minutes)) : null,
                'sold_by' => $data['sold_by'] ?? null,
                'book_id' => $data['book_id'] ?? null,
            ]);

            foreach ($quote['lines'] as $line) {
                EventTicketOrderItem::create([
                    'order_id' => $order->id,
                    'ticket_type_id' => $line['ticket_type_id'],
                    'ticket_name' => $line['name'],
                    'unit_price' => $line['unit_price'],
                    'quantity' => $line['quantity'],
                    'seats_per_ticket' => $line['seats_per_ticket'],
                    'line_total' => $line['line_total'],
                ]);
            }

            return $order;
        });

        AuditLogService::log("Ticket order {$order->reference} created ({$order->channel}, {$order->status}, {$order->total_amount})", null, $event->event_id);

        if ($order->status === 'Paid') {
            $order->paid_at = now();
            $order->save();
            self::issue($order);
        }

        return $order->fresh(['items', 'passes.attendees']);
    }

    /**
     * Confirms payment for a Held order: marks it Paid, issues its tickets, records any
     * donation add-on and emails the tickets. Safe to call more than once.
     */
    public static function markPaid(EventTicketOrder $order, string $paymentMethod, ?string $transactionId = null): EventTicketOrder
    {
        $updated = EventTicketOrder::where('id', $order->id)
            ->whereIn('status', ['Held', 'Expired', 'Cancelled'])
            ->whereNull('paid_at')
            ->update([
                'status' => 'Paid',
                'payment_method' => $paymentMethod,
                'transaction_id' => $transactionId ?? $order->transaction_id,
                'paid_at' => now(),
                'hold_expires_at' => null,
                'updated_at' => now(),
            ]);

        $order = $order->fresh();
        if ($updated) {
            AuditLogService::log("Ticket order {$order->reference} paid ({$paymentMethod}, {$order->total_amount})", null, $order->event_id);
            self::issue($order);
        }

        return $order->fresh(['items', 'passes.attendees']);
    }

    /** Issues tickets (passes + attendees) for a Paid order that has none yet, then emails them. */
    public static function issue(EventTicketOrder $order): void
    {
        if ($order->status !== 'Paid' || $order->passes()->exists()) {
            return;
        }

        $attendeeInfo = array_values((array) (($order->answers ?? [])['attendees'] ?? []));
        $seatIndex = 0;

        DB::transaction(function () use ($order, $attendeeInfo, &$seatIndex) {
            foreach ($order->items()->with('type')->get() as $item) {
                $labels = $item->type ? $item->type->seatLabelList() : array_fill(0, max(1, $item->seats_per_ticket), $item->ticket_name);
                $isAddon = (int) $item->seats_per_ticket === 0;
                for ($q = 0; $q < $item->quantity; $q++) {
                    $pass = self::createPass($order->event_id, $order->session_id, $item->ticket_type_id, max(0, (int) $item->seats_per_ticket), 'valid', [
                        'order_id' => $order->id,
                        'order_item_id' => $item->id,
                    ], $labels);
                    foreach ($pass->attendees as $attendee) {
                        // Add-ons (meals …) aren't people: they don't take a name from the list.
                        $info = $isAddon ? null : ($attendeeInfo[$seatIndex] ?? null);
                        if (!$isAddon) {
                            $seatIndex++;
                        }
                        $name = trim((string) ($info['name'] ?? ''));
                        $attendee->attendee_name = $name !== '' ? $name : $order->customer_name;
                        $attendee->answers = $info['answers'] ?? null;
                        $attendee->save();
                    }
                }
            }
        });

        // A sandbox (test mode) payment moved no real money: never record its donation.
        if ((float) $order->donation_amount > 0 && !$order->donation_record_id && $order->stripe_mode !== 'test') {
            self::recordDonation($order->fresh());
        }

        self::sendTickets($order->fresh());
    }

    /**
     * The next ticket number for a prefix: PREFIX-00001, -00002, … in one unbroken run for the
     * event, whichever way the ticket was issued (online, counter, paper book). Call inside a
     * transaction holding the event's settings lock.
     */
    public static function nextPassNumber(string $prefix): string
    {
        $last = EventTicketPass::where('pass_number', 'like', $prefix . '-%')
            ->orderByRaw('LENGTH(pass_number) DESC')->orderByDesc('pass_number')
            ->lockForUpdate()->value('pass_number');
        $n = 0;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $n = (int) $m[1];
        }

        return $prefix . '-' . str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
    }

    /** Creates a pass and one attendee per seat. */
    public static function createPass(int $eventId, ?int $sessionId, ?int $typeId, int $seats, string $status, array $extra = [], array $labels = []): EventTicketPass
    {
        $pass = DB::transaction(function () use ($eventId, $sessionId, $typeId, $seats, $status, $extra) {
            // Lock the event's settings row so two sales at once cannot take the same number.
            $settings = EventTicketSetting::where('event_id', $eventId)->lockForUpdate()->first();
            $prefix = $settings ? $settings->prefix() : 'EVT';

            return EventTicketPass::create(array_merge([
                'event_id' => $eventId,
                'session_id' => $sessionId,
                'ticket_type_id' => $typeId,
                'pass_number' => self::nextPassNumber($prefix),
                'token' => self::newToken(),
                'status' => $status,
                'seats' => $seats,
            ], $extra));
        });

        // One QR per seat; an add-on (0 seats) still gets one QR, marked collected when scanned.
        for ($s = 1; $s <= max(1, $seats); $s++) {
            EventTicketAttendee::create([
                'pass_id' => $pass->id,
                'event_id' => $eventId,
                'seat_no' => $s,
                'seat_label' => $labels[$s - 1] ?? null,
                'token' => self::newToken(),
            ]);
        }

        return $pass->load('attendees');
    }

    private static function newToken(): string
    {
        return strtolower(Str::random(24));
    }

    /**
     * Records the "add a donation" part of a ticket order as an ordinary paid guest
     * donation for the event, so it gets a donation receipt and counts toward the
     * event's donation totals. Never blocks the ticket order if it fails.
     */
    public static function recordDonation(EventTicketOrder $order): void
    {
        try {
            $method = match (true) {
                $order->channel === 'online' => 'Stripe',
                $order->payment_method === 'EFT Terminal' => 'EFT Terminal',
                default => 'Cash',
            };
            $donationId = DB::table('donations_without_logins')->insertGetId([
                'donor_name' => $order->customer_name ?: 'Ticket buyer',
                'event_id' => $order->event_id,
                'email' => $order->email,
                'mobile' => $order->mobile,
                'amount' => $order->donation_amount,
                'purpose' => 'Donation with tickets',
                'purpose_details' => 'Added to ticket order ' . $order->reference,
                'payment_method' => $method,
                'payment_status' => 'Pending',
                'source_channel' => $order->channel === 'online' ? TransactionChannel::PUBLIC : TransactionChannel::POS,
                'transaction_id' => $order->reference,
                'donation_date' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DonationPaymentService::recordPayment('guest', $donationId, [
                'amount' => $order->donation_amount,
                'payment_method' => $method,
                'payment_status' => 'Completed',
                'transaction_id' => $order->reference,
                'received_at' => now(),
                'created_by' => $order->sold_by,
            ]);
            $order->donation_record_id = $donationId;
            $order->save();

            $row = DB::table('donations_without_logins')->where('id', $donationId)->first();
            DonationReceiptService::send(DonationReceiptService::payloadForRow('donations_without_logins', $row));
        } catch (\Throwable $e) {
            Log::warning("Ticket order {$order->reference}: donation add-on could not be recorded: " . $e->getMessage());
        }
    }

    public static function sendTickets(EventTicketOrder $order, ?string $toEmail = null): void
    {
        $to = $toEmail ?: $order->email;
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $orderId = $order->id;

        dispatch(function () use ($orderId, $to) {
            $order = EventTicketOrder::with(['items', 'passes.attendees', 'passes.type', 'event', 'session'])->find($orderId);
            if (!$order) {
                return;
            }
            try {
                \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\EventTicketsMail($order));
                $order->emailed_at = now();
                $order->save();
            } catch (\Throwable $e) {
                Log::warning("Ticket email for {$order->reference} failed: " . $e->getMessage());
            }
        })->afterResponse();
    }

    /** Marks Held orders whose hold has run out as Expired, freeing their seats. */
    public static function expireHolds(?int $eventId = null): int
    {
        $q = EventTicketOrder::where('status', 'Held')->where('hold_expires_at', '<=', now());
        if ($eventId) {
            $q->where('event_id', $eventId);
        }

        return $q->update(['status' => 'Expired', 'updated_at' => now()]);
    }

    /**
     * Cancels an order (or records a refund) and voids its tickets so the seats go back
     * on sale. $refundAmount null = cancel without money back (e.g. a Held order).
     */
    public static function cancel(EventTicketOrder $order, ?float $refundAmount, ?string $note, ?int $userId): EventTicketOrder
    {
        DB::transaction(function () use ($order, $refundAmount, $note, $userId) {
            $order->status = $refundAmount !== null && $refundAmount > 0 ? 'Refunded' : 'Cancelled';
            $order->refunded_amount = $refundAmount !== null ? round(min($refundAmount, (float) $order->total_amount), 2) : 0;
            $order->cancelled_at = now();
            $order->hold_expires_at = null;
            $order->notes = trim(($order->notes ? $order->notes . "\n" : '') . ($note ?? ''));
            $order->save();
            EventTicketPass::where('order_id', $order->id)->update(['status' => 'void', 'updated_at' => now()]);
        });
        AuditLogService::log("Ticket order {$order->reference} {$order->status}" . ($refundAmount ? " (refund {$refundAmount})" : ''), $userId, $order->event_id);

        return $order->fresh();
    }

    // ------------------------------------------------------------------ paper books

    public static function createBooks(Event $event, EventTicketType $type, ?int $sessionId, int $books, int $perBook, string $labelPrefix, ?int $userId): Collection
    {
        $created = collect();
        DB::transaction(function () use ($event, $type, $sessionId, $books, $perBook, $labelPrefix, &$created) {
            $start = EventTicketBook::where('event_id', $event->event_id)->count();
            for ($b = 1; $b <= $books; $b++) {
                $book = EventTicketBook::create([
                    'event_id' => $event->event_id,
                    'session_id' => $sessionId,
                    'ticket_type_id' => $type->id,
                    'label' => trim($labelPrefix . ' ' . ($start + $b)),
                    'ticket_count' => $perBook,
                    'status' => 'unissued',
                ]);
                for ($t = 0; $t < $perBook; $t++) {
                    self::createPass($event->event_id, $sessionId, $type->id, $type->seats(), 'unsold', ['book_id' => $book->id], $type->seatLabelList());
                }
                $created->push($book);
            }
        });
        AuditLogService::log("Created {$books} ticket book(s) of {$perBook} {$type->name} tickets", $userId, $event->event_id);

        return $created;
    }

    /**
     * Records a book's return: which of its tickets were sold (become valid, paid in cash
     * under one 'book' order) and which come back unsold (voided, seats freed).
     */
    public static function returnBook(EventTicketBook $book, array $soldPassIds, float $cashReceived, ?string $note, ?int $userId): EventTicketBook
    {
        DB::transaction(function () use ($book, $soldPassIds, $cashReceived, $note, $userId) {
            $pending = EventTicketPass::where('book_id', $book->id)->where('status', 'unsold')->get();
            $sold = $pending->whereIn('id', array_map('intval', $soldPassIds));
            $unsold = $pending->whereNotIn('id', $sold->pluck('id'));

            if ($sold->isNotEmpty()) {
                $type = $book->type;
                $price = $type ? (float) $type->price : 0.0;
                $settings = EventTicketSetting::where('event_id', $book->event_id)->first() ?? new EventTicketSetting(['event_id' => $book->event_id]);
                $order = EventTicketOrder::create([
                    'event_id' => $book->event_id,
                    'session_id' => $book->session_id,
                    'reference' => self::newReference($settings),
                    'access_token' => Str::random(40),
                    'status' => 'Paid',
                    'channel' => 'book',
                    'customer_name' => 'Book ' . $book->label . ($book->issued_to ? ' · ' . $book->issued_to : ''),
                    'payment_method' => 'Cash',
                    'subtotal' => round($price * $sold->count(), 2),
                    'total_amount' => round($price * $sold->count(), 2),
                    'paid_at' => now(),
                    'sold_by' => $userId,
                    'book_id' => $book->id,
                    'notes' => $note,
                ]);
                $item = EventTicketOrderItem::create([
                    'order_id' => $order->id,
                    'ticket_type_id' => $type?->id,
                    'ticket_name' => $type?->name ?? 'Ticket',
                    'unit_price' => $price,
                    'quantity' => $sold->count(),
                    'seats_per_ticket' => $type ? $type->seats() : 1,
                    'line_total' => round($price * $sold->count(), 2),
                ]);
                EventTicketPass::whereIn('id', $sold->pluck('id'))->update([
                    'status' => 'valid', 'order_id' => $order->id, 'order_item_id' => $item->id, 'updated_at' => now(),
                ]);
            }

            if ($unsold->isNotEmpty()) {
                EventTicketPass::whereIn('id', $unsold->pluck('id'))->update(['status' => 'void', 'updated_at' => now()]);
            }

            $book->status = 'returned';
            $book->returned_at = now();
            $book->returned_by = $userId;
            $book->cash_received = round((float) $book->cash_received + $cashReceived, 2);
            $book->notes = trim(($book->notes ? $book->notes . "\n" : '') . ($note ?? ''));
            $book->save();
        });
        AuditLogService::log("Ticket book {$book->label} returned: " . count($soldPassIds) . " sold, cash {$cashReceived}", $userId, $book->event_id);

        return $book->fresh();
    }

    /** Expected money for a book's sold tickets. */
    public static function bookExpected(EventTicketBook $book): float
    {
        return round((float) EventTicketOrder::where('book_id', $book->id)->where('status', 'Paid')->sum('total_amount'), 2);
    }

    // ------------------------------------------------------------------ check-in

    /**
     * Finds what a scanned/typed code refers to: an attendee QR (one seat), a ticket QR or
     * ticket number (all seats on that ticket), or an order reference (every ticket on it).
     *
     * @return array{kind: string, attendees: Collection, order: ?EventTicketOrder, pass: ?EventTicketPass}|null
     */
    public static function lookup(Event $event, string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        // A QR may hold a URL ending in the token.
        if (str_contains($code, '/')) {
            $code = trim((string) Str::afterLast(rtrim($code, '/'), '/'));
        }

        $attendee = EventTicketAttendee::where('event_id', $event->event_id)->where('token', strtolower($code))->first();
        if ($attendee) {
            return ['kind' => 'seat', 'attendees' => collect([$attendee->load('pass.type', 'pass.order')]), 'order' => $attendee->pass?->order, 'pass' => $attendee->pass];
        }

        $pass = EventTicketPass::where('event_id', $event->event_id)
            ->where(fn ($q) => $q->where('token', strtolower($code))->orWhere('pass_number', strtoupper($code)))
            ->first();
        if ($pass) {
            return ['kind' => 'ticket', 'attendees' => $pass->attendees()->with('pass.type', 'pass.order')->get(), 'order' => $pass->order, 'pass' => $pass];
        }

        $order = EventTicketOrder::where('event_id', $event->event_id)->where('reference', strtoupper($code))->first();
        if ($order) {
            $attendees = EventTicketAttendee::whereIn('pass_id', $order->passes()->pluck('id'))->with('pass.type', 'pass.order')->orderBy('pass_id')->orderBy('seat_no')->get();

            return ['kind' => 'order', 'attendees' => $attendees, 'order' => $order, 'pass' => null];
        }

        return null;
    }

    /** Why an attendee can't be admitted, or null if they can. */
    public static function admitProblem(EventTicketAttendee $attendee, ?int $sessionId = null): ?string
    {
        $pass = $attendee->pass;
        if (!$pass || $pass->status === 'void') {
            return 'Ticket cancelled or refunded';
        }
        if ($pass->status === 'unsold') {
            return 'Ticket not sold (still in a paper book)';
        }
        if ($sessionId && $pass->session_id && (int) $pass->session_id !== (int) $sessionId) {
            return 'Ticket is for a different session';
        }

        return null;
    }

    /** Checks in the given attendees; returns how many were newly admitted. */
    public static function checkIn(Event $event, array $attendeeIds, ?int $userId, ?int $sessionId = null): int
    {
        $count = 0;
        $attendees = EventTicketAttendee::where('event_id', $event->event_id)->whereIn('id', $attendeeIds)->whereNull('checked_in_at')->with('pass')->get();
        foreach ($attendees as $attendee) {
            if (self::admitProblem($attendee, $sessionId)) {
                continue;
            }
            $attendee->checked_in_at = now();
            $attendee->checked_in_by = $userId;
            $attendee->save();
            $count++;
        }

        return $count;
    }

    // ------------------------------------------------------------------ reporting

    /** Headline figures for the ticket dashboard. */
    public static function summary(Event $event): array
    {
        $eventId = $event->event_id;
        $settings = EventTicketSetting::forEvent($event);
        $paid = EventTicketOrder::where('event_id', $eventId)->whereIn('status', ['Paid', 'Refunded'])->get();

        $byChannel = [];
        foreach (EventTicketOrder::CHANNELS as $key => $label) {
            $rows = $paid->where('channel', $key);
            $byChannel[$key] = ['label' => $label, 'orders' => $rows->count(), 'amount' => round($rows->sum(fn ($o) => $o->netAmount()), 2)];
        }

        $validPasses = EventTicketPass::where('event_id', $eventId)->where('status', 'valid');
        $seatsSold = (int) (clone $validPasses)->sum('seats');
        $checkedIn = EventTicketAttendee::where('event_id', $eventId)->whereNotNull('checked_in_at')
            ->whereIn('pass_id', (clone $validPasses)->where('seats', '>', 0)->pluck('id'))->count();

        $types = EventTicketType::where('event_id', $eventId)->orderBy('sort_order')->orderBy('id')->get()->map(function ($type) {
            $sold = EventTicketPass::where('ticket_type_id', $type->id)->where('status', 'valid')->count();
            $inBooks = EventTicketPass::where('ticket_type_id', $type->id)->where('status', 'unsold')->count();
            $revenue = (float) EventTicketOrderItem::join('event_ticket_orders', 'event_ticket_orders.id', '=', 'event_ticket_order_items.order_id')
                ->where('event_ticket_order_items.ticket_type_id', $type->id)
                ->where('event_ticket_orders.status', 'Paid')
                ->sum('event_ticket_order_items.line_total');

            $left = $type->quantity_limit ? max(0, (int) $type->quantity_limit - self::typeTaken($type)) : null;

            return ['type' => $type, 'sold' => $sold, 'in_books' => $inBooks, 'left' => $left, 'revenue' => round($revenue, 2)];
        });

        return [
            'settings' => $settings,
            'orders' => $paid->count(),
            'gross' => round($paid->sum(fn ($o) => (float) $o->total_amount), 2),
            'net' => round($paid->sum(fn ($o) => $o->netAmount()), 2),
            'ticket_income' => round($paid->sum(fn ($o) => (float) $o->subtotal - (float) $o->discount_amount), 2),
            'fees' => round($paid->sum(fn ($o) => (float) $o->fee_amount), 2),
            'donations' => round($paid->sum(fn ($o) => (float) $o->donation_amount), 2),
            'discounts' => round($paid->where('channel', '!=', 'comp')->sum(fn ($o) => (float) $o->discount_amount), 2),
            'refunded' => round($paid->sum(fn ($o) => (float) $o->refunded_amount), 2),
            'by_channel' => $byChannel,
            'seats_sold' => $seatsSold,
            'seats_held' => self::seatsTaken($eventId, null, true) - $seatsSold - (int) EventTicketPass::where('event_id', $eventId)->where('status', 'unsold')->sum('seats'),
            'seats_in_books' => (int) EventTicketPass::where('event_id', $eventId)->where('status', 'unsold')->sum('seats'),
            'capacity' => $settings->capacity,
            'checked_in' => $checkedIn,
            'types' => $types,
            'promo_uses' => EventTicketOrder::where('event_id', $eventId)->where('status', 'Paid')->whereNotNull('promo_code')
                ->select('promo_code', DB::raw('count(*) as uses'), DB::raw('sum(discount_amount) as discount'))->groupBy('promo_code')->get(),
        ];
    }

    /** Validates booking/attendee answers against the event's questions. Returns error messages. */
    public static function answerErrors(Event $event, array $bookingAnswers, array $attendees, int $seatCount, bool $namesForEach): array
    {
        $errors = [];
        $questions = EventTicketQuestion::where('event_id', $event->event_id)->active()->orderBy('sort_order')->get();
        foreach ($questions->where('applies_to', 'booking') as $q) {
            if ($q->required && trim((string) ($bookingAnswers[$q->id] ?? '')) === '') {
                $errors[] = "Please answer: {$q->label}";
            }
        }
        for ($i = 0; $i < $seatCount; $i++) {
            $a = $attendees[$i] ?? [];
            if ($namesForEach && trim((string) ($a['name'] ?? '')) === '') {
                $errors[] = 'Please enter a name for attendee ' . ($i + 1) . '.';
            }
            foreach ($questions->where('applies_to', 'attendee') as $q) {
                if ($q->required && trim((string) (($a['answers'] ?? [])[$q->id] ?? '')) === '') {
                    $errors[] = "Attendee " . ($i + 1) . ": please answer {$q->label}";
                }
            }
        }

        return array_values(array_unique($errors));
    }
}
