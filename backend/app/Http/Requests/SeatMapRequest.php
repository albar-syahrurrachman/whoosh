<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SeatMapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'origin' => ['required', 'string', 'exists:stations,code'],
            'destination' => ['required', 'string', 'different:origin', 'exists:stations,code'],
        ];
    }

    public function messages(): array
    {
        return [
            'origin.required' => 'Stasiun asal wajib diisi.',
            'origin.string' => 'Stasiun asal tidak valid.',
            'origin.exists' => 'Stasiun asal tidak ditemukan.',
            'destination.required' => 'Stasiun tujuan wajib diisi.',
            'destination.string' => 'Stasiun tujuan tidak valid.',
            'destination.different' => 'Stasiun asal dan tujuan harus berbeda.',
            'destination.exists' => 'Stasiun tujuan tidak ditemukan.',
        ];
    }
}
