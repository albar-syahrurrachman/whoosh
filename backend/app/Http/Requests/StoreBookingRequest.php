<?php

namespace App\Http\Requests;

use App\Models\Coach;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'origin' => ['required', 'string', 'exists:stations,code'],
            'destination' => ['required', 'string', 'different:origin', 'exists:stations,code'],
            'class' => ['required', 'string', Rule::in(Coach::CLASSES)],
            'client_request_id' => ['required', 'string', 'max:100'],
            'passengers' => ['required', 'array', 'min:1', 'max:4'],
            'passengers.*.seat_id' => ['required', 'integer', 'distinct', 'exists:seats,id'],
            'passengers.*.name' => ['required', 'string', 'max:255'],
            'passengers.*.identity_type' => ['required', 'string', Rule::in(['ktp', 'passport'])],
            'passengers.*.identity_number' => ['required', 'string', 'distinct', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'schedule_id.required' => 'Jadwal wajib dipilih.',
            'schedule_id.integer' => 'Jadwal tidak valid.',
            'schedule_id.exists' => 'Jadwal tidak ditemukan.',
            'origin.required' => 'Stasiun asal wajib diisi.',
            'origin.string' => 'Stasiun asal tidak valid.',
            'origin.exists' => 'Stasiun asal tidak ditemukan.',
            'destination.required' => 'Stasiun tujuan wajib diisi.',
            'destination.string' => 'Stasiun tujuan tidak valid.',
            'destination.different' => 'Stasiun asal dan tujuan harus berbeda.',
            'destination.exists' => 'Stasiun tujuan tidak ditemukan.',
            'class.required' => 'Kelas wajib dipilih.',
            'class.string' => 'Kelas tidak valid.',
            'class.in' => 'Kelas yang dipilih tidak tersedia.',
            'client_request_id.required' => 'ID permintaan wajib diisi.',
            'client_request_id.string' => 'ID permintaan tidak valid.',
            'client_request_id.max' => 'ID permintaan terlalu panjang.',
            'passengers.required' => 'Data penumpang wajib diisi.',
            'passengers.array' => 'Data penumpang tidak valid.',
            'passengers.min' => 'Booking harus memiliki minimal satu penumpang.',
            'passengers.max' => 'Maksimal empat penumpang per booking.',
            'passengers.*.seat_id.required' => 'Kursi setiap penumpang wajib dipilih.',
            'passengers.*.seat_id.integer' => 'Kursi yang dipilih tidak valid.',
            'passengers.*.seat_id.distinct' => 'Setiap penumpang harus memilih kursi yang berbeda.',
            'passengers.*.seat_id.exists' => 'Kursi yang dipilih tidak ditemukan.',
            'passengers.*.name.required' => 'Nama penumpang wajib diisi.',
            'passengers.*.name.string' => 'Nama penumpang tidak valid.',
            'passengers.*.name.max' => 'Nama penumpang terlalu panjang.',
            'passengers.*.identity_type.required' => 'Jenis identitas wajib diisi.',
            'passengers.*.identity_type.string' => 'Jenis identitas tidak valid.',
            'passengers.*.identity_type.in' => 'Jenis identitas harus ktp atau passport.',
            'passengers.*.identity_number.required' => 'Nomor identitas wajib diisi.',
            'passengers.*.identity_number.string' => 'Nomor identitas tidak valid.',
            'passengers.*.identity_number.distinct' => 'Nomor identitas tidak boleh sama dalam satu booking.',
            'passengers.*.identity_number.max' => 'Nomor identitas terlalu panjang.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $passengers = $this->input('passengers', []);

            if (! is_array($passengers)) {
                return;
            }

            foreach ($passengers as $index => $passenger) {
                if (! is_array($passenger)) {
                    continue;
                }

                $type = $passenger['identity_type'] ?? null;
                $number = $passenger['identity_number'] ?? null;

                if (! is_string($number)) {
                    continue;
                }

                $valid = match ($type) {
                    'ktp' => preg_match('/^\d{16}$/', $number) === 1,
                    'passport' => preg_match('/^[A-Za-z0-9]{6,9}$/', $number) === 1,
                    default => true,
                };

                if (! $valid) {
                    $validator->errors()->add(
                        "passengers.{$index}.identity_number",
                        $type === 'ktp'
                            ? 'Nomor KTP harus terdiri dari 16 digit.'
                            : 'Nomor passport harus terdiri dari 6-9 huruf atau angka.',
                    );
                }
            }
        });
    }
}
