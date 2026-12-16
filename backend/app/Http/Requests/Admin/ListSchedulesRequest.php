<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class ListSchedulesRequest extends PaginationRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'train_id' => ['sometimes', 'integer', 'exists:trains,id'],
            'status' => ['sometimes', 'string', Rule::in(['scheduled', 'cancelled'])],
        ];
    }
}
