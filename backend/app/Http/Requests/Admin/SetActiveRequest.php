<?php

namespace App\Http\Requests\Admin;

class SetActiveRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
        ];
    }
}
