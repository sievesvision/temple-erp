<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A custom question asked when booking (once per booking, or once per attendee). */
class EventTicketQuestion extends Model
{
    public const TYPES = ['text' => 'Short text', 'textarea' => 'Long text', 'select' => 'Choice list', 'yesno' => 'Yes / No'];

    protected $fillable = ['event_id', 'label', 'field_type', 'options', 'required', 'applies_to', 'status', 'sort_order'];

    protected $casts = [
        'required' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }

    public function optionList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->options)), fn ($o) => $o !== ''));
    }
}
