<?php

namespace App\Services;

use App\Models\Setting;

/**
 * The ONE list of payment methods the ERP accepts — Settings › Payment methods.
 *
 *   Global list   enabled_payment_methods (Cash / Bank Transfer / EFT Terminal / Cheque)
 *                 + Stripe, which keeps its own on/off switch (stripe_enabled).
 *   Narrowing     an event's own list, a kiosk's own list and the Ticket POS override can
 *                 only pick FROM the global list — switching a method off in Settings
 *                 removes it from every POS, console, kiosk, form and filter at once.
 *   Validation    once the list has been saved in Settings, a switched-off method is
 *                 rejected server-side too (rule()). Until then (a fresh install, the test
 *                 suite) every catalogue method is accepted, exactly as before.
 *
 * "Bank" (the public form's own value) is the same method as "Bank Transfer"; "EFT Manual"
 * (a card payment keyed in by hand) belongs to "EFT Terminal".
 */
class PaymentMethods
{
    /** Methods the Settings checkboxes control, in display order. */
    public const OFFLINE = ['Cash', 'Bank Transfer', 'EFT Terminal', 'Cheque'];

    /** Used only while nothing has been saved in Settings (unchanged historical default). */
    public const DEFAULT = ['Cash', 'Bank Transfer', 'Cheque'];

    public const CATALOG = [
        'Cash' => ['label' => 'Cash', 'icon' => 'bi-cash-coin'],
        'Bank Transfer' => ['label' => 'Bank transfer', 'icon' => 'bi-bank2'],
        'EFT Terminal' => ['label' => 'EFT / card terminal', 'icon' => 'bi-credit-card-2-front-fill'],
        'Cheque' => ['label' => 'Cheque', 'icon' => 'bi-postcard-fill'],
        'Stripe' => ['label' => 'Online card (Stripe)', 'icon' => 'bi-credit-card'],
    ];

    /**
     * Has an admin saved Settings › Payment methods? (A migration seeds the list itself on
     * every install, so its presence says nothing — the Settings save sets this flag.)
     * Forms and filters follow the list either way; only server-side refusal waits for it.
     */
    public static function configured(): bool
    {
        return Setting::get('payment_methods_enforced') === '1';
    }

    /** The checkbox-controlled methods that are switched on, in display order. */
    public static function offline(): array
    {
        $saved = json_decode((string) Setting::get('enabled_payment_methods', json_encode(self::DEFAULT)), true);
        $saved = is_array($saved) ? $saved : [];
        return array_values(array_intersect(self::OFFLINE, $saved));
    }

    public static function stripeEnabled(): bool
    {
        return (bool) Setting::get('stripe_enabled', true);
    }

    /** Every method switched on across the ERP. */
    public static function enabled(): array
    {
        $methods = self::offline();
        if (self::stripeEnabled()) {
            $methods[] = 'Stripe';
        }
        return $methods;
    }

    public static function canonical(?string $method): ?string
    {
        return match ($method) {
            'Bank' => 'Bank Transfer',
            'EFT Manual' => 'EFT Terminal',
            null, '' => null,
            default => $method,
        };
    }

    public static function isEnabled(?string $method): bool
    {
        return in_array(self::canonical($method), self::enabled(), true);
    }

    /** A narrower list (event / kiosk / ticket override) limited to what is switched on globally. */
    public static function within(?array $override): array
    {
        $enabled = self::enabled();
        if ($override === null) {
            return $enabled;
        }
        return array_values(array_filter($enabled, fn ($m) => in_array($m, $override, true)));
    }

    /**
     * Options for a payment-method <select> on an edit form: the enabled methods (plus
     * "EFT Manual" when card is on, if asked for), and — so editing an old record never
     * silently changes it — the record's own current method even if it has since been
     * switched off.
     */
    public static function options(?string $current = null, bool $withManualCard = false, array $exclude = []): array
    {
        $list = self::enabled();
        if ($withManualCard && in_array('EFT Terminal', $list, true)) {
            array_splice($list, array_search('EFT Terminal', $list, true) + 1, 0, ['EFT Manual']);
        }
        $list = array_values(array_diff($list, $exclude));
        if ($current && !in_array($current, $list, true) && $current !== 'Bank') {
            $list[] = $current;
        }
        return $list;
    }

    /**
     * options() for a guest (donations_without_logins) form, whose rows store "Bank" for a
     * bank transfer and never take a cheque.
     */
    public static function guestOptions(?string $current = null, bool $withManualCard = false, array $exclude = []): array
    {
        $list = array_map(fn ($m) => $m === 'Bank Transfer' ? 'Bank' : $m, self::options(null, $withManualCard, $exclude));
        $list = array_values(array_diff($list, ['Cheque']));
        if ($current && !in_array($current, $list, true)) {
            $list[] = $current;
        }
        return $list;
    }

    /**
     * A Laravel "in:" rule for a submitted payment method. $allowed is the field's own
     * candidate list (what that form can ever send); once Settings has been saved, the
     * methods switched off there are removed from it.
     */
    public static function rule(array $allowed): string
    {
        if (self::configured()) {
            $allowed = array_values(array_filter($allowed, fn ($m) => self::isEnabled($m)));
        }
        return 'in:' . implode(',', $allowed ?: ['__none__']);
    }

    public static function label(?string $method): string
    {
        $c = self::canonical($method);
        if ($method === 'EFT Manual') {
            return 'Card (keyed in)';
        }
        return self::CATALOG[$c]['label'] ?? ($method ?: '—');
    }

    public static function icon(?string $method): string
    {
        return self::CATALOG[self::canonical($method)]['icon'] ?? 'bi-wallet2';
    }
}
