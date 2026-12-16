<?php

namespace App\Http\Requests\Admin;

use App\Models\Coach;
use App\Models\Train;
use Illuminate\Validation\Rule;

class StoreCoachRequest extends ApiFormRequest
{
    public function rules(): array
    {
        /** @var Train $train */
        $train = $this->route('train');

        return [
            'coach_number' => [
                'required',
                'string',
                'max:20',
                Rule::unique('coaches', 'coach_number')->where('train_id', $train->id),
            ],
            'class' => ['required', Rule::in(Coach::CLASSES)],
            'rows' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }
}
