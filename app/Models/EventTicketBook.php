<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A pre-printed book of numbered tickets handed to a volunteer to sell. */
class EventTicketBook extends Model
{
    protected $fillable = [
        'event_id', 'session_id', 'ticket_type_id', 'label', 'ticket_count', 'status', 'issued_to', 'issued_to_mobile',
        'issued_at', 'issued_by', 'returned_at', 'returned_by', 'cash_received', 'notes',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'returned_at' => 'datetime',
        'cash_received' => 'decimal:2',
        'ticket_count' => 'integer',
    ];

    public function type()
    {
        return $this->belongsTo(EventTicketType::class, 'ticket_type_id');
    }

    public function session()
    {
        return $this->belongsTo(EventTicketSession::class, 'session_id');
    }

    public function passes()
    {
        return $this->hasMany(EventTicketPass::class, 'book_id')->orderBy('id');
    }

    public function orders()
    {
        return $this->hasMany(EventTicketOrder::class, 'book_id');
    }
}
