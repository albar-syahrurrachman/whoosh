<?php

namespace App\Http\Resources;

use App\Models\BookingPassenger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class BookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'schedule_id' => $this->schedule_id,
            'trip_code' => $this->schedule->trip_code,
            'origin' => [
                'code' => $this->originStop->station->code,
                'name' => $this->originStop->station->name,
                'departure_at' => $this->originStop->departure_at
                    ->setTimezone('Asia/Jakarta')
                    ->toIso8601String(),
            ],
            'destination' => [
                'code' => $this->destinationStop->station->code,
                'name' => $this->destinationStop->station->name,
                'arrival_at' => $this->destinationStop->arrival_at
                    ->setTimezone('Asia/Jakarta')
                    ->toIso8601String(),
            ],
            'class' => $this->class,
            'status' => $this->effectiveStatus(),
            'total_price' => $this->total_price,
            'expires_at' => $this->expires_at->setTimezone('Asia/Jakarta')->toIso8601String(),
            'passengers' => $this->passengers->map(
                fn (BookingPassenger $passenger): array => [
                    'name' => $passenger->name,
                    'identity_type' => $passenger->identity_type,
                    'identity_number' => $this->maskIdentityNumber($passenger->identity_number),
                    'seat' => [
                        'coach_number' => $passenger->seat->coach->coach_number,
                        'row_number' => $passenger->seat->row_number,
                        'seat_letter' => $passenger->seat->seat_letter,
                    ],
                ],
            )->values(),
        ];
    }

    private function maskIdentityNumber(string $number): string
    {
        $length = Str::length($number);

        return $length <= 4
            ? str_repeat('*', $length)
            : str_repeat('*', $length - 4).Str::substr($number, -4);
    }
}
