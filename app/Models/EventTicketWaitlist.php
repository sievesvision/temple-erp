<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventTicketWaitlist extends Model
{
    protected $table = 'event_ticket_waitlist';

    protected $fillable = ['event_id', 'session_id', 'ticket_type_id', 'name', 'email', 'mobile', 'quantity', 'status', 'offered_at', 'notes'];

    protected $casts = ['offered_at' => 'datetime', 'quantity' => 'integer'];

    public function type()
    {
        return $this->belongsTo(EventTicketType::class, 'ticket_type_id');
    }
}
