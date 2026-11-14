<?php

namespace App\Http\Requests\Schedule;

use App\Services\ShopSettings;
use App\Support\ScheduleForm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The shop's booking settings, posted from either the dashboard or the
 * portal.
 *
 * ONE REQUEST CLASS FOR BOTH. The rules come from App\Support\ScheduleForm,
 * which is also what renders the fields, so a bound cannot be enforced on one
 * screen and not the other — and the error a manager sees is worded the same
 * whichever screen they were on.
 *
 * Permission is NOT decided here. Both surfaces hand the validated data to
 * App\Services\ScheduleWriter, which asks SchedulePolicy — one gate rather
 * than one per entry point.
 */
class SaveShopSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ScheduleForm::settingRules() + ScheduleForm::shopWeekRules();
    }

    /**
     * Closing has to be after opening.
     *
     * Not expressible as a rule string: `after:` compares dates, and the two
     * fields are siblings inside an array row. Done here so the message lands
     * on the row the manager typed in, rather than at the top of a
     * seven-row grid saying something is wrong somewhere.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('week', []) as $index => $row) {
                    if (filter_var($row['closed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        continue;
                    }

                    $from = $row['from'] ?? null;
                    $to = $row['to'] ?? null;

                    if (! $from || ! $to) {
                        $validator->errors()->add(
                            "week.$index.from",
                            $this->dayName($index).' needs an opening and a closing time, or tick Closed.'
                        );

                        continue;
                    }

                    if ($this->minutes($to) <= $this->minutes($from)) {
                        $validator->errors()->add(
                            "week.$index.to",
                            $this->dayName($index).' closes before it opens.'
                        );
                    }
                }
            },
        ];
    }

    public function attributes(): array
    {
        $names = [];

        foreach (ScheduleForm::settingFields() as $key => $field) {
            $names[$key] = strtolower($field['label']);
        }

        return $names;
    }

    private function dayName(int|string $index): string
    {
        return ShopSettings::WEEKDAY_NAMES[(int) $index] ?? 'That day';
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_pad(explode(':', $time, 2), 2, '0');

        return ((int) $h) * 60 + (int) $m;
    }
}
