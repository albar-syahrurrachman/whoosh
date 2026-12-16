<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CoachResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'coach_number' => $this->coach_number,
            'class' => $this->class,
            'seats_count' => $this->whenCounted('seats'),
            'seats' => SeatResource::collection($this->whenLoaded('seats')),
        ];
    }
}
