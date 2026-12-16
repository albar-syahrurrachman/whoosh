<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['schedule_id', 'station_id', 'stop_order', 'arrival_at', 'departure_at'])]
class ScheduleStop extends Model
{
    protected function casts(): array
    {
        return [
            'stop_order' => 'integer',
            'arrival_at' => 'immutable_datetime',
            'departure_at' => 'immutable_datetime',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }
}
