<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventTicketOrderItem extends Model
{
    protected $fillable = ['order_id', 'ticket_type_id', 'ticket_name', 'unit_price', 'quantity', 'seats_per_ticket', 'line_total'];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
        'quantity' => 'integer',
        'seats_per_ticket' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(EventTicketOrder::class, 'order_id');
    }

    public function type()
    {
        return $this->belongsTo(EventTicketType::class, 'ticket_type_id');
    }
}
