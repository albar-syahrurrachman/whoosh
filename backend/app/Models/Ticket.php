<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'booking_passenger_id',
    'code',
    'qr_payload',
    'status',
    'used_at',
])]
class Ticket extends Model
{
    public const STATUS_ISSUED = 'issued';

    public const STATUS_USED = 'used';

    protected function casts(): array
    {
        return [
            'used_at' => 'immutable_datetime',
        ];
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'booking_passenger_id');
    }
}
