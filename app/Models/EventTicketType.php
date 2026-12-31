<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sellable ticket type for an event (Adult, Child, Family, Sponsor table...). */
class EventTicketType extends Model
{
    protected $fillable = [
        'event_id', 'session_id', 'name', 'description', 'category', 'price', 'early_bird_price',
        'early_bird_until', 'seats_per_ticket', 'seat_labels', 'quantity_limit', 'min_per_order',
        'max_per_order', 'sales_start_at', 'sales_end_at', 'channel', 'hidden', 'color', 'status',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'early_bird_price' => 'decimal:2',
        'early_bird_until' => 'datetime',
        'sales_start_at' => 'datetime',
        'sales_end_at' => 'datetime',
        'seats_per_ticket' => 'integer',
        'quantity_limit' => 'integer',
        'min_per_order' => 'integer',
        'max_per_order' => 'integer',
        'hidden' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function session()
    {
        return $this->belongsTo(EventTicketSession::class, 'session_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }

    public function isEarlyBird(): bool
    {
        return $this->early_bird_price !== null && $this->early_bird_until && now()->lte($this->early_bird_until);
    }

    /** The price that applies right now (early-bird until its end date). */
    public function currentPrice(): float
    {
        return $this->isEarlyBird() ? (float) $this->early_bird_price : (float) $this->price;
    }

    /** Seats one ticket uses. 0 = an add-on (e.g. a meal) that doesn't use a seat. */
    public function seats(): int
    {
        return $this->seats_per_ticket === null ? 1 : max(0, (int) $this->seats_per_ticket);
    }

    /** An add-on (meal, parking …): no seat, not an entry ticket, its QR is marked collected. */
    public function isAddon(): bool
    {
        return $this->seats() === 0;
    }

    /** QR codes per ticket: one per seat, or one for an add-on. */
    public function qrCount(): int
    {
        return max(1, $this->seats());
    }

    /** One label per seat, e.g. ["Adult","Adult","Child","Child"]; blank labels fall back to the type name. */
    public function seatLabelList(): array
    {
        $labels = array_values(array_filter(array_map('trim', explode(',', (string) $this->seat_labels)), fn ($l) => $l !== ''));
        $list = [];
        for ($i = 0; $i < $this->qrCount(); $i++) {
            $list[] = $labels[$i] ?? ($this->seats() > 1 ? $this->name . ' ' . ($i + 1) : $this->name);
        }

        return $list;
    }

    public function sellsOn(string $channel): bool
    {
        return $this->channel === 'both' || $this->channel === $channel;
    }

    public function withinSalesWindow(): bool
    {
        $now = now();
        if ($this->sales_start_at && $now->lt($this->sales_start_at)) {
            return false;
        }
        if ($this->sales_end_at && $now->gt($this->sales_end_at)) {
            return false;
        }

        return true;
    }
}
