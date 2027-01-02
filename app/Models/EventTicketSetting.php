<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An event's ticketing configuration (one row per event). See EventTicketService for how
 * each setting is applied.
 */
class EventTicketSetting extends Model
{
    public const COUNTER_METHODS = ['Cash', 'EFT Terminal'];

    protected $fillable = [
        'event_id', 'enabled', 'online_sales', 'counter_sales', 'sales_open_at', 'sales_close_at',
        'capacity', 'sold_out_action', 'max_per_order', 'hold_minutes', 'fee_mode', 'fee_percent',
        'fee_fixed', 'fee_label', 'attendee_names', 'require_mobile', 'donation_addon',
        'donation_addon_label', 'donation_link', 'stripe_account', 'stripe_test_mode', 'refund_policy', 'terms', 'confirmation_message', 'ticket_note',
        'ticket_color', 'ticket_design', 'counter_payment_methods', 'seating_mode', 'reference_prefix',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'online_sales' => 'boolean',
        'counter_sales' => 'boolean',
        'require_mobile' => 'boolean',
        'donation_addon' => 'boolean',
        'stripe_test_mode' => 'boolean',
        'sales_open_at' => 'datetime',
        'sales_close_at' => 'datetime',
        'capacity' => 'integer',
        'max_per_order' => 'integer',
        'hold_minutes' => 'integer',
        'fee_percent' => 'decimal:2',
        'fee_fixed' => 'decimal:2',
        'counter_payment_methods' => 'array',
        'ticket_design' => 'array',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    /** The saved settings, or an unsaved row with every default filled in. */
    public static function forEvent(Event $event): self
    {
        $row = self::where('event_id', $event->event_id)->first();
        if ($row) {
            return $row;
        }

        $row = new self(['event_id' => $event->event_id]);
        foreach ([
            'enabled' => false, 'online_sales' => true, 'counter_sales' => true, 'sold_out_action' => 'closed',
            'max_per_order' => 20, 'hold_minutes' => 30, 'fee_mode' => 'buyer', 'fee_percent' => 1.75,
            'fee_fixed' => 0.30, 'fee_label' => 'Card processing fee', 'attendee_names' => 'booking',
            'require_mobile' => false, 'donation_addon' => false, 'seating_mode' => 'general', 'stripe_test_mode' => false,
        ] as $key => $value) {
            $row->{$key} = $value;
        }

        return $row;
    }

    /**
     * Where the ticket page's "Donate" link goes: an absolute https URL or a site path such
     * as /events/kumbabishekam-2027. Anything else (javascript:, other schemes) is ignored.
     */
    public function donationLinkUrl(): ?string
    {
        $link = trim((string) $this->donation_link);
        if ($link === '') {
            return null;
        }
        if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
            return url($link);
        }

        return preg_match('#^https://[^\s]+$#i', $link) ? $link : null;
    }

    public function buyerPaysFee(): bool
    {
        return $this->fee_mode !== 'absorb';
    }

    /** Payment methods the ticket counter offers (Cash and/or EFT Terminal). */
    public function counterMethods(): array
    {
        $saved = array_values(array_intersect((array) $this->counter_payment_methods, self::COUNTER_METHODS));

        return $saved ?: self::COUNTER_METHODS;
    }

    /** Short prefix for order references and ticket numbers, e.g. "KUMB". */
    public function prefix(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->reference_prefix));
        if ($prefix !== '') {
            return substr($prefix, 0, 8);
        }

        $name = $this->event?->event_name ?? 'EVT';
        $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', $name));

        return substr($letters ?: 'EVT', 0, 4);
    }

    /** Whether sales are inside the configured open/close window right now. */
    public function withinSalesWindow(): bool
    {
        $now = now();
        if ($this->sales_open_at && $now->lt($this->sales_open_at)) {
            return false;
        }
        if ($this->sales_close_at && $now->gt($this->sales_close_at)) {
            return false;
        }

        return true;
    }
}
