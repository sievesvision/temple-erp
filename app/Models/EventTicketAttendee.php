<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person (seat) on a ticket — what the door scans and checks in. */
class EventTicketAttendee extends Model
{
    protected $fillable = ['pass_id', 'event_id', 'seat_no', 'seat_label', 'attendee_name', 'answers', 'token', 'seat_ref', 'checked_in_at', 'checked_in_by'];

    protected $casts = [
        'answers' => 'array',
        'checked_in_at' => 'datetime',
        'seat_no' => 'integer',
    ];

    public function pass()
    {
        return $this->belongsTo(EventTicketPass::class, 'pass_id');
    }

    public function checker()
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }
}
