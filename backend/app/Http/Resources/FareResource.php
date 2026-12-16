<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FareResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'class' => $this->class,
            'price' => $this->price,
            'origin_station' => StationResource::make($this->whenLoaded('originStation')),
            'destination_station' => StationResource::make($this->whenLoaded('destinationStation')),
        ];
    }
}
