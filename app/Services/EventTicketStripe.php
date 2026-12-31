<?php

namespace App\Services;

use App\Models\EventTicketOrder;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Stripe\StripeClient;

/**
 * Online ticket payments through the same Stripe account and Checkout flow the event's
 * online donations use. Ticket sessions carry metadata flow=event_ticket so the shared
 * webhook hands them here before its donation handling runs.
 */
class EventTicketStripe
{
    public const FLOW = 'event_ticket';

    /**
     * Card payments for tickets need only the Stripe keys. They don't follow the site-wide
     * "Stripe" switch, which controls card payments on the donation pages: each event's
     * ticket settings have their own "online sales" switch.
     */
    public static function available(): bool
    {
        return (bool) StripeConfigService::secret();
    }

    private static function client(): StripeClient
    {
        return new StripeClient(StripeConfigService::secret());
    }

    /** Creates the Checkout Session for a Held order and returns its URL. */
    public static function startCheckout(EventTicketOrder $order): string
    {
        $order->loadMissing(['items', 'event']);
        $currency = strtolower(Setting::get('currency_code', 'AUD'));
        $summary = $order->items->map(fn ($i) => $i->quantity . ' × ' . $i->ticket_name)->implode(', ');
        if ((float) $order->donation_amount > 0) {
            $summary .= ' + donation';
        }

        $session = self::client()->checkout->sessions->create([
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'customer_email' => $order->email ?: null,
            'line_items' => [[
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => (int) round((float) $order->total_amount * 100),
                    'product_data' => [
                        'name' => 'Tickets — ' . ($order->event->event_name ?? 'Event'),
                        'description' => $summary . ' · Booking ' . $order->reference,
                    ],
                ],
                'quantity' => 1,
            ]],
            // Matches the seat hold, so an abandoned checkout releases its seats.
            'expires_at' => max(now()->addMinutes(30)->timestamp + 5, $order->hold_expires_at?->timestamp ?? 0),
            'success_url' => route('event-tickets.stripe.success') . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('event-tickets.stripe.cancel', ['reference' => $order->reference, 'token' => $order->access_token]),
            'metadata' => ['flow' => self::FLOW, 'ticket_order_id' => (string) $order->id, 'reference' => $order->reference],
            'payment_intent_data' => ['metadata' => ['flow' => self::FLOW, 'reference' => $order->reference]],
        ]);

        $order->stripe_session_id = $session->id;
        $order->save();

        return $session->url;
    }

    /**
     * Checks a Checkout Session with Stripe and settles the order it belongs to. Returns the
     * order (or null if the session isn't one of ours).
     */
    public static function reconcile(string $sessionId): ?EventTicketOrder
    {
        $order = EventTicketOrder::where('stripe_session_id', $sessionId)->first();
        if (!$order) {
            return null;
        }
        try {
            $session = self::client()->checkout->sessions->retrieve($sessionId);
        } catch (\Throwable $e) {
            Log::warning("Stripe ticket session {$sessionId} could not be checked: " . $e->getMessage());

            return $order;
        }

        return self::applySession($order, $session);
    }

    /** Applies a Stripe Checkout Session object (from the API or a webhook) to its order. */
    public static function applySession(EventTicketOrder $order, object $session): EventTicketOrder
    {
        $paid = ($session->payment_status ?? null) === 'paid';
        if ($paid && $order->status !== 'Paid') {
            $expected = (int) round((float) $order->total_amount * 100);
            $paidCents = (int) ($session->amount_total ?? $expected);
            if ($paidCents < $expected) {
                // Never issue tickets for less than the booking total; leave it for a coordinator.
                Log::warning("Stripe ticket session for {$order->reference} paid {$paidCents} cents, expected {$expected}; not issuing tickets.");

                return $order;
            }
            $intent = is_string($session->payment_intent ?? null) ? $session->payment_intent : ($session->payment_intent->id ?? $session->id);

            return EventTicketService::markPaid($order, 'Stripe', $intent);
        }
        if (($session->status ?? null) === 'expired' && $order->status === 'Held') {
            $order->status = 'Expired';
            $order->save();
        }

        return $order;
    }

    /** Called from the shared Stripe webhook for flow=event_ticket sessions. */
    public static function handleWebhook(string $type, object $session): void
    {
        $order = EventTicketOrder::where('stripe_session_id', $session->id ?? '')->first();
        if (!$order) {
            return;
        }
        if (!in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.expired'], true)) {
            return;
        }
        // Without a webhook secret the payload's signature was never checked, so never
        // trust it: ask Stripe for the session instead.
        if (!StripeConfigService::webhookSecret()) {
            self::reconcile($order->stripe_session_id);

            return;
        }
        self::applySession($order, $session);
    }

    /** Refunds through Stripe. Returns [success, message]. */
    public static function refund(EventTicketOrder $order, float $amount): array
    {
        if (!$order->transaction_id || !str_starts_with($order->transaction_id, 'pi_')) {
            return [false, 'No Stripe payment is linked to this order.'];
        }
        try {
            self::client()->refunds->create([
                'payment_intent' => $order->transaction_id,
                'amount' => (int) round($amount * 100),
                'metadata' => ['reference' => $order->reference],
            ]);
        } catch (\Throwable $e) {
            Log::warning("Stripe refund for {$order->reference} failed: " . $e->getMessage());

            return [false, 'Stripe refused the refund: ' . $e->getMessage()];
        }

        return [true, 'Refunded through Stripe.'];
    }
}
