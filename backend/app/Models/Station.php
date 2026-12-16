<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'city', 'line_order', 'is_active'])]
class Station extends Model
{
    protected function casts(): array
    {
        return [
            'line_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scheduleStops(): HasMany
    {
        return $this->hasMany(ScheduleStop::class);
    }

    public function originFares(): HasMany
    {
        return $this->hasMany(Fare::class, 'origin_station_id');
    }

    public function destinationFares(): HasMany
    {
        return $this->hasMany(Fare::class, 'destination_station_id');
    }
}
