<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One ticket. Admits `seats` people; each seat is an EventTicketAttendee with its own QR. */
class EventTicketPass extends Model
{
    protected $fillable = ['event_id', 'session_id', 'order_id', 'order_item_id', 'ticket_type_id', 'book_id', 'pass_number', 'token', 'status', 'seats'];

    protected $casts = ['seats' => 'integer'];

    public function order()
    {
        return $this->belongsTo(EventTicketOrder::class, 'order_id');
    }

    public function type()
    {
        return $this->belongsTo(EventTicketType::class, 'ticket_type_id');
    }

    public function session()
    {
        return $this->belongsTo(EventTicketSession::class, 'session_id');
    }

    public function book()
    {
        return $this->belongsTo(EventTicketBook::class, 'book_id');
    }

    public function attendees()
    {
        return $this->hasMany(EventTicketAttendee::class, 'pass_id')->orderBy('seat_no');
    }
}
