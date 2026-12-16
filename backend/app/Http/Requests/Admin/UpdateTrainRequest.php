<?php

namespace App\Http\Requests\Admin;

use App\Models\Train;
use Illuminate\Validation\Rule;

class UpdateTrainRequest extends ApiFormRequest
{
    public function rules(): array
    {
        /** @var Train $train */
        $train = $this->route('train');

        return [
            'code' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('trains', 'code')->ignore($train)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }
}
