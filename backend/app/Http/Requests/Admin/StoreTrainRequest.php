<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class StoreTrainRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('trains', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
