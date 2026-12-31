<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Resolves which Stripe key pair (Test or Live) is actually active, based on the
 * "stripe_mode" Setting — admin-configurable from Settings > Donations & Payments,
 * no server access needed to switch. The key material itself always stays in .env,
 * never in the database; only the mode selector is stored as a Setting.
 */
class StripeConfigService
{
    /**
     * Live keys are only ever used on the production site (APP_ENV=production). Staging,
     * local and test copies always run on the sandbox keys, whatever the setting says.
     */
    public static function liveAllowed(): bool
    {
        return app()->environment('production');
    }

    public static function mode(): string
    {
        return self::liveAllowed() && Setting::get('stripe_mode', 'test') === 'live' ? 'live' : 'test';
    }

    public static function isLive(): bool
    {
        return self::mode() === 'live';
    }

    public static function key(): ?string
    {
        return self::isLive()
            ? config('services.stripe.live_key')
            : config('services.stripe.test_key');
    }

    public static function secret(): ?string
    {
        return self::isLive()
            ? config('services.stripe.live_secret')
            : config('services.stripe.test_secret');
    }

    public static function webhookSecret(): ?string
    {
        return self::isLive()
            ? config('services.stripe.live_webhook_secret')
            : config('services.stripe.test_webhook_secret');
    }

    // ---------------------------------------------------------------- named accounts
    // "main" is the account above (donations, devotee payments, etc.). Others come from
    // config('services.stripe_accounts') and are only used by event ticket sales.

    public const MAIN = 'main';

    /** Account key => label, main first. */
    public static function accounts(): array
    {
        $list = [self::MAIN => 'Main temple account'];
        foreach ((array) config('services.stripe_accounts', []) as $key => $cfg) {
            if (is_string($key) && preg_match('/^[a-z0-9_-]{1,30}$/', $key) && $key !== self::MAIN) {
                $list[$key] = (string) ($cfg['label'] ?? ucfirst($key));
            }
        }

        return $list;
    }

    public static function normalizeAccount(?string $account): string
    {
        return ($account && $account !== self::MAIN && array_key_exists($account, self::accounts())) ? $account : self::MAIN;
    }

    public static function secretFor(?string $account): ?string
    {
        $account = self::normalizeAccount($account);
        if ($account === self::MAIN) {
            return self::secret();
        }

        return config('services.stripe_accounts.' . $account . '.' . self::mode() . '_secret') ?: null;
    }

    public static function webhookSecretFor(?string $account): ?string
    {
        $account = self::normalizeAccount($account);
        if ($account === self::MAIN) {
            return self::webhookSecret();
        }

        return config('services.stripe_accounts.' . $account . '.' . self::mode() . '_webhook_secret') ?: null;
    }
}
