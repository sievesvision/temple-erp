<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventTicketOrder;
use App\Models\EventTicketSession;
use RuntimeException;

/**
 * Glue between the ticket counter and the shared EFT terminal flows (Linkly and CBA):
 * the counter posts record_type=event_ticket_order with cart_json holding
 * {session_id, cart: {type_id: qty}, promo_code, donation}; the terminal controllers call
 * these to price the charge, stash the cart on the ledger row, and create the order once
 * the terminal approves.
 */
class EventTicketCounter
{
    /** @return array{session_id: ?int, cart: array, promo_code: ?string, donation: float} */
    public static function decode(?string $json): array
    {
        $data = json_decode((string) $json, true);
        if (!is_array($data)) {
            $data = [];
        }
        $cart = [];
        foreach ((array) ($data['cart'] ?? []) as $typeId => $qty) {
            if ((int) $qty > 0) {
                $cart[(int) $typeId] = (int) $qty;
            }
        }

        return [
            'session_id' => !empty($data['session_id']) ? (int) $data['session_id'] : null,
            'cart' => $cart,
            'promo_code' => isset($data['promo_code']) ? (string) $data['promo_code'] : null,
            'donation' => max(0, (float) ($data['donation'] ?? 0)),
        ];
    }

    public static function session(Event $event, ?int $sessionId): ?EventTicketSession
    {
        return $sessionId ? EventTicketSession::where('event_id', $event->event_id)->find($sessionId) : null;
    }

    /** The server's price for the cart — what the terminal is asked to charge. */
    public static function quoteForCharge(Event $event, string $cartJson): float
    {
        if (!EventTicketService::isSelling($event, 'counter')) {
            throw new RuntimeException('Ticket sales are closed for this event.');
        }
        $p = self::decode($cartJson);
        $quote = EventTicketService::quote($event, $p['cart'], 'counter', self::session($event, $p['session_id']), $p['promo_code'], $p['donation']);
        if ($quote['total'] <= 0) {
            throw new RuntimeException('Nothing to charge for this order.');
        }

        return $quote['total'];
    }

    public static function ledgerMeta(Event $event, array $validated, int $userId): array
    {
        return [
            'record_type' => 'event_ticket_order',
            'event_id' => $event->event_id,
            'ticket' => self::decode($validated['cart_json'] ?? ''),
            'customer_name' => $validated['donor_name'] ?? null,
            'email' => $validated['email'] ?? null,
            'mobile' => $validated['mobile'] ?? null,
            'sold_by' => $userId,
        ];
    }

    /**
     * Records the order once the terminal has approved the charge. Seat limits are not
     * re-checked here: the money has already been taken, so the sale must be recorded.
     */
    public static function createFromLedgerMeta(array $meta, ?string $transactionRef): ?int
    {
        $event = Event::find($meta['event_id'] ?? null);
        $ticket = $meta['ticket'] ?? [];
        if (!$event || empty($ticket['cart'])) {
            return null;
        }

        // Two status polls arriving together must not record the same approved charge twice.
        $lock = \Illuminate\Support\Facades\Cache::lock('event-ticket-eft-' . sha1($event->event_id . '|' . $transactionRef . '|' . json_encode($meta)), 30);
        if (!$lock->block(10)) {
            return null;
        }
        try {
            if ($transactionRef) {
                $existing = EventTicketOrder::where('event_id', $event->event_id)->where('payment_method', 'EFT Terminal')
                    ->where('transaction_id', $transactionRef)->value('id');
                if ($existing) {
                    return (int) $existing;
                }
            }

            return self::recordApproved($event, $meta, $ticket, $transactionRef);
        } finally {
            $lock->release();
        }
    }

    private static function recordApproved(Event $event, array $meta, array $ticket, ?string $transactionRef): ?int
    {
        try {
            $order = EventTicketService::createOrder($event, [
                'channel' => 'counter',
                'status' => 'Paid',
                'session_id' => $ticket['session_id'] ?? null,
                'cart' => $ticket['cart'],
                'promo_code' => $ticket['promo_code'] ?? null,
                'donation' => (float) ($ticket['donation'] ?? 0),
                'customer_name' => $meta['customer_name'] ?? null,
                'email' => $meta['email'] ?? null,
                'mobile' => $meta['mobile'] ?? null,
                'payment_method' => 'EFT Terminal',
                'transaction_id' => $transactionRef,
                'sold_by' => $meta['sold_by'] ?? null,
                'enforce_availability' => false,
            ]);
        } catch (RuntimeException $e) {
            \Illuminate\Support\Facades\Log::error('Approved EFT ticket charge could not be recorded: ' . $e->getMessage(), ['meta' => $meta]);

            return null;
        }

        return $order->id;
    }

    public static function markRefundedFromTerminal(int $orderId, float $amount): void
    {
        $order = EventTicketOrder::find($orderId);
        if ($order && $order->status === 'Paid') {
            EventTicketService::cancel($order, $amount, 'Refunded on the EFT terminal', null);
        }
    }
}
