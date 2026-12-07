<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingDayOverride extends Model
{
    protected $fillable = [
        'date',
        'is_closed',
        'start_time',
        'end_time',
        'slot_duration',
        'capacity_per_slot',
        'closed_slots',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_closed' => 'boolean',
            'slot_duration' => 'integer',
            'capacity_per_slot' => 'integer',
            'closed_slots' => 'array',
        ];
    }
}
