<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One running of an event (e.g. Saturday show / Sunday show), with its own seat limit. */
class EventTicketSession extends Model
{
    protected $fillable = ['event_id', 'name', 'starts_at', 'ends_at', 'capacity', 'status', 'sort_order'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'capacity' => 'integer',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }

    public function displayName(): string
    {
        return $this->name . ($this->starts_at ? ' · ' . $this->starts_at->format('D j M, g:i A') : '');
    }
}
