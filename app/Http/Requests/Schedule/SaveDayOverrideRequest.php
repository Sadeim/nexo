<?php

namespace App\Http\Requests\Schedule;

use App\Support\ScheduleForm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * One barber, one date: off, custom hours, or back to normal.
 *
 * Shared by the 14-day strip in the portal and the 14-day grid in the
 * dashboard, so tapping a day means the same thing on a phone as clicking one
 * at a desk.
 */
class SaveDayOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ScheduleForm::dayOverrideRules();
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->input('action') !== ScheduleForm::DAY_CUSTOM) {
                    return;
                }

                $from = $this->input('start_time');
                $to = $this->input('end_time');

                if (! $from || ! $to) {
                    $validator->errors()->add('start_time', 'Custom hours need a start and a finish.');

                    return;
                }

                if ($this->minutes($to) <= $this->minutes($from)) {
                    $validator->errors()->add('end_time', 'The finish has to be after the start.');
                }
            },
        ];
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_pad(explode(':', $time, 2), 2, '0');

        return ((int) $h) * 60 + (int) $m;
    }
}
