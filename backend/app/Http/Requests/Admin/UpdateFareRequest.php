<?php

namespace App\Http\Requests\Admin;

use App\Models\Coach;
use App\Models\Fare;
use Illuminate\Validation\Validator;

class UpdateFareRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'origin_station_id' => ['sometimes', 'required', 'integer', 'exists:stations,id'],
            'destination_station_id' => ['sometimes', 'required', 'integer', 'exists:stations,id'],
            'class' => ['sometimes', 'required', 'string', 'in:'.implode(',', Coach::CLASSES)],
            'price' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Fare $fare */
                $fare = $this->route('fare');
                $data = array_merge($fare->only([
                    'origin_station_id',
                    'destination_station_id',
                    'class',
                ]), $this->validated());

                if ((int) $data['origin_station_id'] === (int) $data['destination_station_id']) {
                    $validator->errors()->add('destination_station_id', 'Stasiun asal dan tujuan harus berbeda.');

                    return;
                }

                $duplicate = Fare::query()
                    ->where('origin_station_id', $data['origin_station_id'])
                    ->where('destination_station_id', $data['destination_station_id'])
                    ->where('class', $data['class'])
                    ->where('id', '<>', $fare->id)
                    ->exists();

                if ($duplicate) {
                    $validator->errors()->add('class', 'Tarif untuk kombinasi ini sudah ada.');
                }
            },
        ];
    }
}
