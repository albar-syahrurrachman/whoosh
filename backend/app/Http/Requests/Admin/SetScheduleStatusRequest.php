<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class SetScheduleStatusRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['scheduled', 'cancelled'])],
        ];
    }
}
