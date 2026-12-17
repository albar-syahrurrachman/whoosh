<?php

namespace App\Http\Requests\Admin;

class VerifyTicketRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'payload' => ['required', 'string', 'max:4096'],
        ];
    }

    public function messages(): array
    {
        return [
            'payload.required' => 'Payload tiket wajib diisi.',
            'payload.string' => 'Payload tiket tidak valid.',
            'payload.max' => 'Payload tiket terlalu panjang.',
        ];
    }
}
