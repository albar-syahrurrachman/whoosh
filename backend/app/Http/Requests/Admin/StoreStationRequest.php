<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class StoreStationRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('stations', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'line_order' => ['required', 'integer', 'min:1', 'max:32767', Rule::unique('stations', 'line_order')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
