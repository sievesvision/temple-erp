<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventTicketPromoCode extends Model
{
    protected $fillable = [
        'event_id', 'code', 'description', 'discount_type', 'discount_value', 'applies_to', 'unlocks',
        'max_uses', 'valid_from', 'valid_until', 'status',
    ];

    protected $casts = [
        'discount_value' => 'decimal:2',
        'applies_to' => 'array',
        'unlocks' => 'array',
        'max_uses' => 'integer',
        'valid_from' => 'datetime',
        'valid_until' => 'datetime',
    ];

    public static function normalise(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    /** Paid orders (and live holds) that used this code. */
    public function timesUsed(): int
    {
        return EventTicketOrder::where('promo_code_id', $this->id)
            ->where(fn ($q) => $q->where('status', 'Paid')
                ->orWhere(fn ($q2) => $q2->where('status', 'Held')->where('hold_expires_at', '>', now())))
            ->count();
    }

    /** Null when the code can be used now, otherwise the reason it can't. */
    public function unusableReason(): ?string
    {
        if ($this->status !== 'Active') {
            return 'This code is no longer active.';
        }
        if ($this->valid_from && now()->lt($this->valid_from)) {
            return 'This code is not valid yet.';
        }
        if ($this->valid_until && now()->gt($this->valid_until)) {
            return 'This code has expired.';
        }
        if ($this->max_uses !== null && $this->timesUsed() >= $this->max_uses) {
            return 'This code has been fully used.';
        }

        return null;
    }

    public function appliesToType(int $typeId): bool
    {
        $ids = array_map('intval', (array) $this->applies_to);

        return empty($ids) || in_array($typeId, $ids, true);
    }

    public function unlocksType(int $typeId): bool
    {
        return in_array($typeId, array_map('intval', (array) $this->unlocks), true);
    }
}
