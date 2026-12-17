<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'provider' => $this->provider,
            'method' => $this->method,
            'payment_code' => $this->payment_code,
            'amount' => $this->amount,
            'status' => $this->status,
            'paid_at' => $this->paid_at
                ? $this->paid_at->setTimezone('Asia/Jakarta')->toIso8601String()
                : null,
        ];
    }
}
