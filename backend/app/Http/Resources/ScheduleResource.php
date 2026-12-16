<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trip_code' => $this->trip_code,
            'service_date' => $this->service_date->toDateString(),
            'status' => $this->status,
            'stops_count' => $this->whenCounted('stops'),
            'train' => TrainResource::make($this->whenLoaded('train')),
            'stops' => ScheduleStopResource::collection($this->whenLoaded('stops')),
        ];
    }
}
