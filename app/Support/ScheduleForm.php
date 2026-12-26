<?php

namespace App\Support;

use App\Services\ShopSettings;

/**
 * ONE DEFINITION OF THE SCHEDULING FORMS, rendered by four screens.
 *
 * The shop's booking settings are editable from the dashboard and from the
 * portal; a barber's hours are editable by the barber and by the manager, in
 * both portal mounts. That is four views over two forms, and four views is
 * four chances for one of them to offer a field the others do not, or to
 * accept a value the others reject.
 *
 * So the fields are declared here and the views loop over them. A view
 * decides how a row LOOKS — Bootstrap in the dashboard, the portal's own
 * stylesheet on a phone — and nothing else. Adding a setting means adding a
 * line to this file and it appears on both surfaces at once, already
 * validated, because the shared form requests build their rules from the
 * same array.
 *
 * The bounds are not repeated here either: they come from
 * ShopSettings::LIMITS, which is what the service itself enforces when it
 * reads a stored value back. One set of numbers, used by the form that
 * writes them and the service that reads them.
 */
class ScheduleForm
{
    /**
     * The shop's dials, in the order they are shown.
     *
     * @return array<string, array{
     *     label: string,
     *     help: string,
     *     type: string,
     *     suffix?: string,
     *     min?: int,
     *     max?: int,
     * }>
     */
    public static function settingFields(): array
    {
        $limits = ShopSettings::LIMITS;

        return [
            'slot_minutes' => [
                'label' => 'Appointment length',
                'help' => 'How long one haircut takes. Also the step between the times a customer is offered.',
                'type' => 'number',
                'suffix' => 'minutes',
                'min' => $limits['slot_minutes'][0],
                'max' => $limits['slot_minutes'][1],
            ],
            'last_slot_offset_minutes' => [
                'label' => 'Stop booking before closing',
                'help' => 'The last appointment starts this long before the door closes. At 20 minutes, a shop closing at 7:00 PM takes its last customer at 6:40 PM.',
                'type' => 'number',
                'suffix' => 'minutes',
                'min' => $limits['last_slot_offset_minutes'][0],
                'max' => $limits['last_slot_offset_minutes'][1],
            ],
            'max_advance_days' => [
                'label' => 'How far ahead customers can book',
                'help' => 'Today counts as day one, so 14 opens the next fortnight.',
                'type' => 'number',
                'suffix' => 'days',
                'min' => $limits['max_advance_days'][0],
                'max' => $limits['max_advance_days'][1],
            ],
            'min_lead_minutes' => [
                'label' => 'Notice needed',
                'help' => 'Hides times less than this far away, so nobody books a chair they cannot reach. Zero lets a customer book the next slot.',
                'type' => 'number',
                'suffix' => 'minutes',
                'min' => $limits['min_lead_minutes'][0],
                'max' => $limits['min_lead_minutes'][1],
            ],
            'online_booking_enabled' => [
                'label' => 'Online booking is on',
                'help' => 'Turn this off and the booking page shows your message and the phone number instead. The rest of the website and the shop tablet carry on as normal.',
                'type' => 'toggle',
            ],
            'closed_message' => [
                'label' => 'What to say when it is off',
                'help' => 'Shown on the booking page while online booking is switched off.',
                'type' => 'textarea',
            ],
            'pos_min_minutes_between_orders' => [
                'label' => 'Minutes between two sales for one barber',
                'help' => 'The tablet will not ring up a second sale for the same barber this soon after the last one — it is almost always the same haircut entered twice. A manager can let one through with the PIN below. Tips with no service are never held up. 0 switches this off.',
                'type' => 'number',
                'suffix' => 'minutes',
                'min' => $limits['pos_min_minutes_between_orders'][0],
                'max' => $limits['pos_min_minutes_between_orders'][1],
            ],
            'pos_override_pin' => [
                'label' => 'Manager PIN',
                'help' => 'Lets a sale through on the tablet inside the minutes above. 4 to 8 digits. It is stored scrambled and never shown again — leave the box empty to keep the current one.',
                'type' => 'pin',
            ],
            'direct_tips_in_drawer' => [
                'label' => 'Direct tips go in the drawer',
                'help' => 'A tip with no service, or a cash tip on a card-paid service. On: it goes in the drawer like any cash — it counts in Cash In, and the shop owes it to the barber with their other tips. Off: the barber keeps it on the spot, and it is taken off what the shop owes them.',
                'type' => 'toggle',
            ],
        ];
    }

    /** Validation for those dials. Both surfaces post the same names. */
    public static function settingRules(): array
    {
        $rules = [];

        foreach (self::settingFields() as $key => $field) {
            $rules[$key] = match ($field['type']) {
                'number' => ['required', 'integer', 'between:'.$field['min'].','.$field['max']],
                'toggle' => ['nullable', 'boolean'],
                // Write-only: empty keeps the current PIN.
                'pin' => ['nullable', 'digits_between:4,8'],
                default => ['required', 'string', 'max:500'],
            };

            if ($field['type'] === 'pin') {
                // The pin field's companion: "remove the PIN".
                $rules[$key.'_clear'] = ['nullable', 'boolean'];
            }
        }

        return $rules;
    }

    /**
     * The shop's weekly hours grid: seven rows of open/closed and two times.
     *
     * The times are only `nullable` here because a closed day has none, and
     * "open but no times" is not a rule a string can express — the shared
     * form request's after() hook does it, and words the error for the day
     * the manager actually typed in.
     */
    public static function shopWeekRules(): array
    {
        return [
            'week' => ['required', 'array', 'size:7'],
            'week.*.closed' => ['nullable', 'boolean'],
            'week.*.from' => ['nullable', 'date_format:H:i'],
            'week.*.to' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * A barber's own week. Three states per weekday, which is the whole point
     * of the screen: most barbers follow the shop and should not have to type
     * the shop's hours in to say so.
     */
    public const MODE_FOLLOW = 'follow';
    public const MODE_OFF = 'off';
    public const MODE_CUSTOM = 'custom';

    public const MODES = [
        self::MODE_FOLLOW => 'Follows the shop',
        self::MODE_OFF => 'Off',
        self::MODE_CUSTOM => 'Custom hours',
    ];

    public static function weeklyHoursRules(): array
    {
        return [
            'employee_id' => ['nullable', 'integer'],
            'week' => ['required', 'array', 'size:7'],
            'week.*.mode' => ['required', 'in:'.implode(',', array_keys(self::MODES))],
            'week.*.from' => ['nullable', 'date_format:H:i'],
            'week.*.to' => ['nullable', 'date_format:H:i'],
        ];
    }

    /** One date, for one barber: off, different hours, or back to normal. */
    public const DAY_OFF = 'off';
    public const DAY_CUSTOM = 'custom';
    public const DAY_CLEAR = 'clear';

    public static function dayOverrideRules(): array
    {
        return [
            'employee_id' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'action' => ['required', 'in:'.self::DAY_OFF.','.self::DAY_CUSTOM.','.self::DAY_CLEAR],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }

    public static function closureRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** Monday first, the way an opening-hours sign is written. */
    public const WEEK_ORDER = [1, 2, 3, 4, 5, 6, 0];

    /** How many days the "days off & changes" strip covers, on every surface. */
    public const STRIP_DAYS = 14;
}
