<?php

namespace App\Http\Requests\Schedule;

use App\Services\ShopSettings;
use App\Support\ScheduleForm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * One barber's ordinary week — posted by the barber from their own profile,
 * or by a manager from either portal, or by the owner from the dashboard.
 *
 * Four entry points, this one class. Whose week it is, and whether this
 * person may change it, is App\Services\ScheduleWriter's question and
 * SchedulePolicy's answer; employee_id is accepted here and checked there.
 */
class SaveWeeklyHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ScheduleForm::weeklyHoursRules();
    }

    /** Custom hours need two readable times in the right order. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('week', []) as $index => $row) {
                    if (($row['mode'] ?? null) !== ScheduleForm::MODE_CUSTOM) {
                        continue;
                    }

                    $from = $row['from'] ?? null;
                    $to = $row['to'] ?? null;
                    $day = ShopSettings::WEEKDAY_NAMES[(int) $index] ?? 'That day';

                    if (! $from || ! $to) {
                        $validator->errors()->add("week.$index.from", $day.' needs a start and a finish.');

                        continue;
                    }

                    if ($this->minutes($to) <= $this->minutes($from)) {
                        $validator->errors()->add("week.$index.to", $day.' finishes before it starts.');
                    }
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
