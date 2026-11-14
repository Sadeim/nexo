<?php

namespace App\Http\Requests\Schedule;

use App\Support\ScheduleForm;
use Illuminate\Foundation\Http\FormRequest;

/** A holiday or one-off closed day. Same rules on both surfaces. */
class AddClosureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ScheduleForm::closureRules();
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Pick the date the shop is closed.',
            'date.date_format' => 'That is not a date we can read.',
        ];
    }
}
