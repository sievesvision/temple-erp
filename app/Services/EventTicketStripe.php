<?php

namespace App\Services;

use App\Models\EventTicketOrder;
use App\Models\EventTicketSetting;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Stripe\StripeClient;

/**
 * Online ticket payments through Stripe Checkout, on the main account (the one donations
 * use) or on another account chosen in the event's ticket settings. Ticket sessions carry metadata flow=event_ticket so the shared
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
    public static function available(?EventTicketSetting $settings = null): bool
    {
        return (bool) StripeConfigService::secretFor(self::accountFor($settings), self::modeFor($settings));
    }

    /**
     * "test" when this event's ticket sales are switched to the Stripe sandbox, otherwise
     * the site-wide mode. Lets an event be tested end to end on the live site without
     * touching donations, which keep the site-wide mode.
     */
    public static function modeFor(?EventTicketSetting $settings): string
    {
        return $settings?->stripe_test_mode ? 'test' : StripeConfigService::mode();
    }

    /** The mode an existing order was charged in (orders from before this option = site mode). */
    public static function modeOf(EventTicketOrder $order): string
    {
        return in_array($order->stripe_mode, ['test', 'live'], true) ? $order->stripe_mode : StripeConfigService::mode();
    }

    public static function isTestOrder(EventTicketOrder $order): bool
    {
        return $order->stripe_mode === 'test';
    }

    /** The Stripe account this event's online sales are paid into ("main" unless chosen). */
    public static function accountFor(?EventTicketSetting $settings): string
    {
        return StripeConfigService::normalizeAccount($settings?->stripe_account);
    }

    /** The account an existing order was charged on (orders from before this option = main). */
    public static function accountOf(EventTicketOrder $order): string
    {
        return $order->stripe_account ?: StripeConfigService::MAIN;
    }

    private static function client(string $account, ?string $mode = null): StripeClient
    {
        return new StripeClient(StripeConfigService::secretFor($account, $mode));
    }

    /** Creates the Checkout Session for a Held order and returns its URL. */
    public static function startCheckout(EventTicketOrder $order): string
    {
        $order->loadMissing(['items', 'event']);
        $settings = $order->event ? EventTicketSetting::forEvent($order->event) : null;
        $account = self::accountFor($settings);
        $mode = self::modeFor($settings);
        $eventName = $order->event->event_name ?? 'Event';

        $session = self::client($account, $mode)->checkout->sessions->create([
            'mode' => 'payment',
            // No payment_method_types: Stripe shows whatever methods are switched on in this
            // account's dashboard (cards, Apple Pay, Google Pay, Link, PayPal, Afterpay...).
            'customer_email' => $order->email ?: null,
            'line_items' => self::lineItems($order, $settings, $eventName),
            'submit_type' => 'book',
            'custom_text' => ['submit' => ['message' => 'Your e-tickets will be emailed straight after payment. Booking reference ' . $order->reference . '.']],
            // Matches the seat hold, so an abandoned checkout releases its seats.
            'expires_at' => max(now()->addMinutes(30)->timestamp + 5, $order->hold_expires_at?->timestamp ?? 0),
            'success_url' => route('event-tickets.stripe.success') . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('event-tickets.stripe.cancel', ['reference' => $order->reference, 'token' => $order->access_token]),
            'metadata' => ['flow' => self::FLOW, 'ticket_order_id' => (string) $order->id, 'reference' => $order->reference],
            'payment_intent_data' => [
                'description' => 'Tickets ' . $order->reference . ' — ' . $eventName,
                'metadata' => ['flow' => self::FLOW, 'reference' => $order->reference],
            ],
        ]);

        $order->stripe_session_id = $session->id;
        $order->stripe_account = $account === StripeConfigService::MAIN ? null : $account;
        $order->stripe_mode = $mode;
        $order->save();

        return $session->url;
    }

    /**
     * One Checkout line per ticket type, plus the card fee and any donation, so the buyer
     * sees an itemised booking. Falls back to a single line when a promo discount applies
     * (Stripe lines can't be negative) or the lines wouldn't add up to the order total.
     */
    public static function lineItems(EventTicketOrder $order, ?EventTicketSetting $settings, string $eventName): array
    {
        $currency = strtolower(Setting::get('currency_code', 'AUD'));
        $image = null;
        $path = ($order->event->flyer_image ?? null) ?: ($order->event->header_image ?? null);
        if ($path) {
            $url = preg_match('#^https?://#i', $path) ? $path : asset($path);
            $image = str_starts_with($url, 'https://') ? $url : null;
        }
        $line = function (string $name, int $cents, int $qty, ?string $description = null, bool $withImage = true) use ($currency, $image) {
            $product = ['name' => mb_substr($name, 0, 250)];
            if ($description) {
                $product['description'] = mb_substr($description, 0, 500);
            }
            if ($image && $withImage) {
                $product['images'] = [$image];
            }

            return ['price_data' => ['currency' => $currency, 'unit_amount' => $cents, 'product_data' => $product], 'quantity' => $qty];
        };
        $total = (int) round((float) $order->total_amount * 100);

        $lines = [];
        $sum = 0;
        if ((float) $order->discount_amount <= 0) {
            foreach ($order->items as $item) {
                $cents = (int) round((float) $item->unit_price * 100);
                $lines[] = $line($item->ticket_name, $cents, (int) $item->quantity, $eventName);
                $sum += $cents * (int) $item->quantity;
            }
            foreach ([[(float) $order->fee_amount, $settings->fee_label ?? 'Card processing fee'], [(float) $order->donation_amount, 'Donation']] as [$amount, $label]) {
                if ($amount > 0) {
                    $cents = (int) round($amount * 100);
                    $lines[] = $line($label, $cents, 1, null, false);
                    $sum += $cents;
                }
            }
        }
        if (!$lines || $sum !== $total) {
            $summary = $order->items->map(fn ($i) => $i->quantity . ' × ' . $i->ticket_name)->implode(', ');
            if ((float) $order->discount_amount > 0) {
                $summary .= ' · promo ' . ($order->promo_code ?: 'discount') . ' applied';
            }
            if ((float) $order->donation_amount > 0) {
                $summary .= ' + donation';
            }

            return [$line('Tickets — ' . $eventName, $total, 1, $summary . ' · Booking ' . $order->reference)];
        }

        return $lines;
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
            $session = self::client(self::accountOf($order), self::modeOf($order))->checkout->sessions->retrieve($sessionId);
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
        // A delayed method (e.g. bank debit) finished checkout but is still processing:
        // keep the seats held until Stripe tells us it succeeded or failed.
        if (($session->status ?? null) === 'complete' && ($session->payment_status ?? null) === 'unpaid' && $order->status === 'Held') {
            $until = now()->addDays(7);
            if (!$order->hold_expires_at || $order->hold_expires_at->lt($until)) {
                $order->hold_expires_at = $until;
                $order->save();
            }

            return $order;
        }
        if (($session->status ?? null) === 'expired' && $order->status === 'Held') {
            $order->status = 'Expired';
            $order->save();
        }

        return $order;
    }

    /**
     * Called from a Stripe webhook for flow=event_ticket sessions. $account is the account
     * whose webhook address received it: the shared /stripe/webhook is "main", and
     * /stripe/webhook/{account} is that account. Orders charged on another account are ignored.
     */
    public static function handleWebhook(string $type, object $session, string $account = StripeConfigService::MAIN, ?string $mode = null): void
    {
        $order = EventTicketOrder::where('stripe_session_id', $session->id ?? '')->first();
        if (!$order || self::accountOf($order) !== $account) {
            return;
        }
        $mode = StripeConfigService::resolveMode($mode);
        if (!in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired'], true)) {
            return;
        }
        if ($type === 'checkout.session.async_payment_failed') {
            // Only act on a signature-verified event: the bank payment failed, so release the seats.
            if (self::modeOf($order) === $mode && StripeConfigService::webhookSecretFor($account, $mode) && $order->status === 'Held') {
                $order->status = 'Expired';
                $order->save();
            }

            return;
        }
        // Without a webhook secret the payload's signature was never checked, so never
        // trust it: ask Stripe for the session instead. Same when the order was charged in
        // the other mode (a sandbox order reaching the live endpoint, or the reverse).
        if (self::modeOf($order) !== $mode || !StripeConfigService::webhookSecretFor($account, $mode)) {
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
            self::client(self::accountOf($order), self::modeOf($order))->refunds->create([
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
