<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScheduleStopResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'stop_order' => $this->stop_order,
            'station' => StationResource::make($this->whenLoaded('station')),
            'arrival_at' => $this->arrival_at
                ? CarbonImmutable::parse($this->arrival_at)->setTimezone('Asia/Jakarta')->toIso8601String()
                : null,
            'departure_at' => $this->departure_at
                ? CarbonImmutable::parse($this->departure_at)->setTimezone('Asia/Jakarta')->toIso8601String()
                : null,
        ];
    }
}
