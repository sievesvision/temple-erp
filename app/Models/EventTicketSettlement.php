<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A cash hand-over for event ticket sales (separate from the donation till). */
class EventTicketSettlement extends Model
{
    protected $fillable = ['event_id', 'expected_cash', 'counted_cash', 'variance', 'amount_banked', 'note', 'order_count', 'performed_by'];

    protected $casts = [
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'variance' => 'decimal:2',
        'amount_banked' => 'decimal:2',
    ];

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
