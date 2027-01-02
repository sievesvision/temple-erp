<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One ticket booking — online, at the counter, from a paper book, or complimentary. */
class EventTicketOrder extends Model
{
    public const CHANNELS = ['online' => 'Online', 'counter' => 'Counter', 'book' => 'Paper book', 'comp' => 'Complimentary'];

    protected $fillable = [
        'event_id', 'session_id', 'reference', 'access_token', 'status', 'channel', 'customer_name', 'email',
        'mobile', 'payment_method', 'transaction_id', 'stripe_session_id', 'subtotal', 'discount_amount',
        'fee_amount', 'donation_amount', 'total_amount', 'refunded_amount', 'promo_code_id', 'promo_code',
        'answers', 'notes', 'hold_expires_at', 'paid_at', 'cancelled_at', 'emailed_at', 'sold_by', 'book_id',
        'donation_record_id', 'settlement_id', 'stripe_account', 'stripe_mode',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'donation_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'answers' => 'array',
        'hold_expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'emailed_at' => 'datetime',
    ];

    protected $hidden = ['access_token'];

    public function event()
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function session()
    {
        return $this->belongsTo(EventTicketSession::class, 'session_id');
    }

    public function items()
    {
        return $this->hasMany(EventTicketOrderItem::class, 'order_id');
    }

    public function passes()
    {
        return $this->hasMany(EventTicketPass::class, 'order_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function book()
    {
        return $this->belongsTo(EventTicketBook::class, 'book_id');
    }

    public function isLiveHold(): bool
    {
        return $this->status === 'Held' && $this->hold_expires_at && $this->hold_expires_at->isFuture();
    }

    /** Money actually kept: paid total less refunds. */
    public function netAmount(): float
    {
        return $this->status === 'Paid' || $this->status === 'Refunded'
            ? round((float) $this->total_amount - (float) $this->refunded_amount, 2)
            : 0.0;
    }

    public function seatCount(): int
    {
        return (int) $this->items->sum(fn ($i) => $i->quantity * max(0, (int) $i->seats_per_ticket));
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->channel] ?? ucfirst((string) $this->channel);
    }
}
