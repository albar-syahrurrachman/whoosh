<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'code',
    'user_id',
    'schedule_id',
    'origin_stop_id',
    'destination_stop_id',
    'class',
    'status',
    'total_price',
    'client_request_id',
    'expires_at',
])]
class Booking extends Model
{
    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    protected function casts(): array
    {
        return [
            'total_price' => 'integer',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function effectiveStatus(): string
    {
        if (
            $this->status === self::STATUS_PENDING_PAYMENT
            && $this->expires_at->lessThanOrEqualTo(CarbonImmutable::now('UTC'))
        ) {
            return self::STATUS_EXPIRED;
        }

        return $this->status;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function originStop(): BelongsTo
    {
        return $this->belongsTo(ScheduleStop::class, 'origin_stop_id');
    }

    public function destinationStop(): BelongsTo
    {
        return $this->belongsTo(ScheduleStop::class, 'destination_stop_id');
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(BookingPassenger::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function tickets(): HasManyThrough
    {
        return $this->hasManyThrough(Ticket::class, BookingPassenger::class);
    }
}
