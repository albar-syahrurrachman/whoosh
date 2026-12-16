<?php

namespace App\Http\Requests\Admin;

use App\Models\Station;
use Illuminate\Validation\Rule;

class UpdateStationRequest extends ApiFormRequest
{
    public function rules(): array
    {
        /** @var Station $station */
        $station = $this->route('station');

        return [
            'code' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('stations', 'code')->ignore($station)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'city' => ['sometimes', 'required', 'string', 'max:255'],
            'line_order' => ['sometimes', 'required', 'integer', 'min:1', 'max:32767', Rule::unique('stations', 'line_order')->ignore($station)],
        ];
    }
}
