<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'method' => [
                'required',
                'string',
                Rule::in(['virtual_account', 'qris', 'ewallet']),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'method.required' => 'Metode pembayaran wajib dipilih.',
            'method.string' => 'Metode pembayaran tidak valid.',
            'method.in' => 'Metode pembayaran harus virtual_account, qris, atau ewallet.',
        ];
    }
}
