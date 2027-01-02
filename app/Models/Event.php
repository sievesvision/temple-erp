<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Event extends Model
{
    protected $table = 'events';
    protected $primaryKey = 'event_id';

    /** Donation counter colour schemes; 'maroon' is the default (stored as null). */
    public const POS_THEMES = ['maroon', 'navy'];

    protected $fillable = [
        'event_name',
        'slug',
        'description',
        'event_date',
        'date_tbc',
        'start_time',
        'end_time',
        'location',
        'status',
        'header_image',
        'flyer_image',
        'qr_code_image',
        'theme_primary_color',
        'theme_accent_color',
        'theme_dark_color',
        'theme_body_color',
        'theme_enabled',
        'pos_theme',
        'pos_history_days',
        'gallery_images',
        'enabled_payment_methods',
        'show_donation_summary',
        'public_page_mode',
        'donations_enabled',
        'require_donor_email',
        'require_donor_mobile',
        'coordinator_emails',
        'donation_account_name',
        'donation_bank_name',
        'donation_bsb',
        'donation_account_number',
        'donation_contact_email',
        'contacts',
    ];

    public const PUBLIC_PAGE_MODES = ['donate', 'details'];

    /** The public page shows only the event details (no donation form) — see public_page_mode. */
    public function isDetailsOnly(): bool
    {
        return $this->public_page_mode === 'details' || !$this->acceptsDonationsSwitch();
    }

    /** The event's "Donations" switch (Settings > Public Page). Off = no new donations at all. */
    public function acceptsDonationsSwitch(): bool
    {
        return $this->donations_enabled === null || (bool) $this->donations_enabled;
    }

    /** Tickets are switched on for this event (its ticket settings exist and are enabled). */
    public function ticketsEnabled(): bool
    {
        return \App\Models\EventTicketSetting::where('event_id', $this->event_id)->where('enabled', true)->exists();
    }

    protected $casts = [
        'show_donation_summary' => 'boolean',
        'donations_enabled' => 'boolean',
        'require_donor_email' => 'boolean',
        'require_donor_mobile' => 'boolean',
        'date_tbc' => 'boolean',
        'theme_enabled' => 'boolean',
    ];

    public function donationOptions()
    {
        return $this->hasMany(EventDonationOption::class, 'event_id', 'event_id')->orderBy('sort_order');
    }

    /**
     * Parse the comma-separated coordinator_emails field into a clean array of valid
     * addresses — invalid entries and blanks are silently dropped rather than erroring,
     * since this is a free-text admin field.
     */
    public function coordinatorEmailList(): array
    {
        if (!$this->coordinator_emails) {
            return [];
        }

        return collect(explode(',', $this->coordinator_emails))
            ->map(fn ($email) => trim($email))
            ->filter(fn ($email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();
    }

    /**
     * Completed and Cancelled events are done/off — the public donation page should stop
     * collecting new pledges for them rather than silently keep accepting money for
     * something that already happened or was called off.
     */
    public function isClosedForDonations(): bool
    {
        return in_array($this->status, ['Completed', 'Cancelled'], true);
    }

    /**
     * Parse the contacts JSON column ([{name, phone}, ...]) into a clean array, dropping
     * any row missing a name (a phone-only or fully blank row from an unused repeater slot).
     */
    public function contactList(): array
    {
        if (!$this->contacts) {
            return [];
        }

        $decoded = json_decode($this->contacts, true);
        if (!is_array($decoded)) {
            return [];
        }

        return collect($decoded)
            ->map(fn ($c) => ['name' => trim($c['name'] ?? ''), 'phone' => trim($c['phone'] ?? '')])
            ->filter(fn ($c) => $c['name'] !== '')
            ->values()
            ->all();
    }

    /**
     * Parse the gallery_images JSON column (a plain array of manually-typed image paths,
     * same convention as header_image/flyer_image/qr_code_image) into a clean list of
     * non-blank paths.
     */
    public function galleryImages(): array
    {
        if (!$this->gallery_images) {
            return [];
        }

        $decoded = json_decode($this->gallery_images, true);
        if (!is_array($decoded)) {
            return [];
        }

        return collect($decoded)
            ->map(fn ($path) => trim((string) $path))
            ->filter(fn ($path) => $path !== '')
            ->values()
            ->all();
    }

    /**
     * This event's own donation bank account details, or the temple's global ones from
     * Settings when left blank. Read live from Settings each time rather than copied once,
     * so an event that never overrides these automatically tracks later changes to the
     * global values — but an event that does set its own sticks with it regardless of what
     * the global settings change to afterwards.
     */
    public function effectiveDonationAccountName(): string
    {
        return $this->donation_account_name ?: Setting::get('donation_account_name', '');
    }

    public function effectiveDonationBankName(): string
    {
        return $this->donation_bank_name ?: Setting::get('donation_bank_name', '');
    }

    public function effectiveDonationBsb(): string
    {
        return $this->donation_bsb ?: Setting::get('donation_bsb', '');
    }

    public function effectiveDonationAccountNumber(): string
    {
        return $this->donation_account_number ?: Setting::get('donation_account_number', '');
    }

    /**
     * The email(s) shown publicly on this event's donation page (e.g. "send your transfer
     * receipt to ..."), distinct from coordinator_emails (an internal CC list, never shown
     * to donors). Falls back to the global donation receipt email when not set.
     */
    public function effectiveDonationContactEmail(): string
    {
        return $this->donation_contact_email ?: Setting::get('donation_receipt_email', '');
    }

    /**
     * Parse the comma-separated donation_contact_email field into a clean list of valid
     * addresses, same defensive style as coordinatorEmailList().
     */
    public function donationContactEmailList(): array
    {
        return collect(explode(',', $this->effectiveDonationContactEmail()))
            ->map(fn ($email) => trim($email))
            ->filter(fn ($email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();
    }

    /**
     * This event's own payment-method override, or null to inherit whatever is configured
     * globally (Settings::get('enabled_payment_methods') + the global Stripe toggle).
     */
    /** Counter staff (pos level) see this event's transactions from the last N days. */
    public const POS_HISTORY_DAYS_DEFAULT = 7;

    public function posHistoryDays(): int
    {
        $days = (int) ($this->pos_history_days ?? self::POS_HISTORY_DAYS_DEFAULT);
        return max(1, min(365, $days ?: self::POS_HISTORY_DAYS_DEFAULT));
    }

    /** The earliest moment counter staff can see: the start of the day N days ago. */
    public function posHistoryStart(): \Illuminate\Support\Carbon
    {
        return now()->subDays($this->posHistoryDays())->startOfDay();
    }

    /**
     * Can counter staff (pos level) reach this donation? Pledges the donor made on the
     * public page always (they come to the counter to pay, however long ago); anything
     * recorded at the counter or in the portal only within the last N days.
     */
    public function posStaffCanSee(object $donation): bool
    {
        return ($donation->source_channel ?? null) === \App\Services\TransactionChannel::PUBLIC
            || \Illuminate\Support\Carbon::parse($donation->created_at)->gte($this->posHistoryStart());
    }

    public function paymentMethodsOverride(): ?array
    {
        if ($this->enabled_payment_methods === null || $this->enabled_payment_methods === '') {
            return null;
        }

        $decoded = json_decode($this->enabled_payment_methods, true);
        return is_array($decoded) ? array_values($decoded) : null;
    }

    /**
     * This event's own public-page colour theme, merged over the temple's global defaults —
     * each of the four channels (primary/accent/dark/body) falls back independently, so an
     * event can override just one or two colours and still inherit the rest. See
     * resources/views/frontend/event-donate.blade.php's :root block.
     *
     * theme_enabled is a separate on/off switch from whether these columns hold values —
     * switching it off always reverts to the temple's default theme (the "previous" look)
     * without discarding whatever custom colours are saved, so switching back on again a
     * moment (or a month) later needs no re-entry. Optional and fully reversible by design.
     *
     * @param array{primary_color: string, accent_color: string, dark_color: string} $templeDefaults
     * @return array{primary: string, accent: string, dark: string, body: string}
     */
    public function themeColors(array $templeDefaults): array
    {
        if (!$this->theme_enabled) {
            return [
                'primary' => $templeDefaults['primary_color'],
                'accent' => $templeDefaults['accent_color'],
                'dark' => $templeDefaults['dark_color'],
                'body' => '#fbf8f1',
            ];
        }

        return [
            'primary' => $this->theme_primary_color ?: $templeDefaults['primary_color'],
            'accent' => $this->theme_accent_color ?: $templeDefaults['accent_color'],
            'dark' => $this->theme_dark_color ?: $templeDefaults['dark_color'],
            'body' => $this->theme_body_color ?: '#fbf8f1',
        ];
    }

    /**
     * Suggest a readable "event-name-date" slug base (no id) — used as the default
     * when an admin leaves the slug field blank when creating/editing an event.
     * The caller is responsible for resolving collisions against other events.
     */
    public static function suggestSlug(string $eventName, ?string $eventDate): string
    {
        $datePart = $eventDate ? date('Y-m-d', strtotime($eventDate)) : '';
        return Str::slug(trim($eventName . ' ' . $datePart));
    }

    /**
     * Resolve a slug for a create/update request: honour a manually supplied slug
     * (sanitised to be URL-safe), or fall back to suggestSlug(), then de-duplicate
     * against any other event's slug by appending -2, -3, etc.
     */
    public static function resolveSlug(?string $requestedSlug, string $eventName, ?string $eventDate, ?int $ignoreEventId = null): string
    {
        $base = $requestedSlug ? Str::slug($requestedSlug) : self::suggestSlug($eventName, $eventDate);
        if ($base === '') {
            $base = self::suggestSlug($eventName, $eventDate);
        }

        $slug = $base;
        $suffix = 2;
        while (
            self::where('slug', $slug)
                ->when($ignoreEventId, fn ($q) => $q->where('event_id', '!=', $ignoreEventId))
                ->exists()
        ) {
            $slug = $base . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }
}
