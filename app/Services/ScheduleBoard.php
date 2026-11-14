<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use App\Support\ScheduleForm;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The read side of the schedule: what the four screens draw.
 *
 * ScheduleWriter is the only thing that writes these rows; this is the only
 * thing that shapes them for a view. Which matters for the same reason: the
 * barber's phone, the manager's desk and the dashboard all show "Tuesday:
 * follows the shop (9:00 AM – 7:00 PM)" and "Thu 20 · Off · set by Ahmed",
 * and three views each working that out from the raw rows is three chances to
 * round a time differently or to forget the clamp.
 *
 * Nothing here decides availability. It asks EmployeeAvailability, which is
 * the one place the precedence lives.
 */
class ScheduleBoard
{
    public function __construct(
        private readonly ShopSettings $shop,
        private readonly EmployeeAvailability $availability,
        private readonly ScheduleConflicts $conflicts,
    ) {}

    /**
     * Everything the hours editor draws, for one barber.
     *
     * Here rather than in a controller because three screens render that
     * editor — Profile, the hours screen, and the manager's way in from All
     * Bookings — and a screen that assembled its own data would eventually
     * forget a key and render a partial with a hole in it.
     *
     * @return array<string, mixed>
     */
    public function editorFor(Employee $subject, ?Employee $viewer): array
    {
        return [
            'subject' => $subject,
            'isSelf' => $viewer !== null
                && $subject->getKey() !== null
                && (int) $subject->getKey() === (int) $viewer->getKey(),
            'weekly' => $this->weeklyFor($subject),
            'strip' => $this->stripFor($subject),
            'conflicts' => $this->conflicts->forEmployee($subject),
            'modes' => ScheduleForm::MODES,
        ];
    }

    /**
     * One barber's week, in the shape the form posts back.
     *
     * The stored times are returned raw — what the barber typed, not the
     * clamped result — because this fills a form. The shop's own window comes
     * with each row so the view can say what "follows the shop" means that
     * day without asking a second service.
     *
     * @return array<int, array{
     *     weekday: int, name: string, mode: string,
     *     from: ?string, to: ?string,
     *     shop: array{closed: bool, from: ?string, to: ?string},
     * }>
     */
    public function weeklyFor(Employee $employee): array
    {
        $rows = EmployeeWeeklyHour::where('employee_id', $employee->getKey())
            ->get()
            ->keyBy('weekday');

        $shopWeek = $this->shop->weekForForm();
        $week = [];

        foreach (ScheduleForm::WEEK_ORDER as $weekday) {
            $row = $rows->get($weekday);

            $mode = match (true) {
                $row === null => ScheduleForm::MODE_FOLLOW,
                (bool) $row->is_off => ScheduleForm::MODE_OFF,
                default => ScheduleForm::MODE_CUSTOM,
            };

            $week[$weekday] = [
                'weekday' => $weekday,
                'name' => ShopSettings::WEEKDAY_NAMES[$weekday],
                'mode' => $mode,
                'from' => $mode === ScheduleForm::MODE_CUSTOM ? $this->hhmm($row->start_time) : null,
                'to' => $mode === ScheduleForm::MODE_CUSTOM ? $this->hhmm($row->end_time) : null,
                'shop' => $shopWeek[$weekday],
            ];
        }

        return $week;
    }

    /**
     * The next fortnight for one barber, a day at a time.
     *
     * @return array<int, array{
     *     date: string, day: string, number: string, weekday: int,
     *     shop_closed: bool, closure_note: ?string,
     *     override: ?EmployeeDayOverride, status: string,
     *     hours: ?string, note: ?string, set_by: ?string,
     *     is_today: bool,
     * }>
     */
    public function stripFor(Employee $employee, int $days = ScheduleForm::STRIP_DAYS): array
    {
        $start = Carbon::today();
        $end = $start->copy()->addDays($days);

        $overrides = EmployeeDayOverride::where('employee_id', $employee->getKey())
            ->where('date', '>=', $start->toDateString())
            ->where('date', '<', $end->toDateString())
            ->get()
            ->keyBy(fn (EmployeeDayOverride $row) => Carbon::parse($row->date)->toDateString());

        $strip = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i);
            $date = $day->toDateString();

            $closure = $this->shop->closureFor($date);
            $override = $overrides->get($date);
            $shopWindow = $this->shop->windowFor($date);
            $window = $this->availability->windowFor($employee, $date);

            $strip[] = [
                'date' => $date,
                'day' => $day->format('D'),
                'number' => $day->format('j'),
                'weekday' => (int) $day->dayOfWeek,
                'shop_closed' => $shopWindow === null,
                'closure_note' => $closure?->note,
                'override' => $override,
                'status' => $this->statusOf($window, $shopWindow),
                'hours' => $this->windowLabel($window),
                'note' => $override?->note,
                'set_by' => $override?->set_by_label,
                'is_today' => $i === 0,
            ];
        }

        return $strip;
    }

    /**
     * The fortnight for several barbers at once — the dashboard's grid.
     *
     * Built out of stripFor(), so a cell in the grid and a chip in the
     * portal's strip are the same answer by construction. The roster behind
     * it is memoised per date, so fourteen days for six barbers is fourteen
     * roster loads rather than eighty-four.
     *
     * @param  iterable<Employee>  $employees
     * @return array{dates: array<int, array{date:string, day:string, number:string}>, rows: array<int, array{employee: Employee, days: array, weekly: array}>}
     */
    public function gridFor(iterable $employees, int $days = ScheduleForm::STRIP_DAYS): array
    {
        $rows = [];
        $dates = [];

        foreach ($employees as $employee) {
            $strip = $this->stripFor($employee, $days);

            if ($dates === []) {
                $dates = array_map(fn (array $day) => [
                    'date' => $day['date'],
                    'day' => $day['day'],
                    'number' => $day['number'],
                ], $strip);
            }

            $rows[] = [
                'employee' => $employee,
                'days' => $strip,
                // Their ordinary week, so the grid can say what the fortnight
                // is a variation on rather than only showing the variation.
                'weekly' => $this->weeklyFor($employee),
            ];
        }

        return ['dates' => $dates, 'rows' => $rows];
    }

    /**
     * "9:00 AM – 7:00 PM", or null when they are not in.
     *
     * This is the line at the top of a barber's Today and in the header of
     * their block on All Bookings, and it is the clamped answer — the hours
     * they actually work, not the hours they asked for.
     */
    public function hoursLabel(Employee $employee, string $date): ?string
    {
        return $this->windowLabel($this->availability->windowFor($employee, $date));
    }

    /**
     * Every published barber's hours on one date, keyed by employee id.
     *
     * One call for a whole day, because All Bookings and the dashboard grid
     * both want the line for several barbers at once and the roster behind it
     * is already memoised per date.
     *
     * @return array<int, ?string>
     */
    public function hoursForDate(string $date): array
    {
        $labels = [];

        foreach ($this->availability->rosterFor($date) as $id => $entry) {
            $labels[$id] = $this->windowLabel($entry['window']);
        }

        return $labels;
    }

    /**
     * The barbers a manager may assign a booking to at a given time — the
     * roster, narrowed to whoever is actually in at that minute.
     *
     * @return Collection<int, Employee>
     */
    public function assignableAt(string $date, string $time): Collection
    {
        return $this->availability->availableBarbersAt($date, $time);
    }

    /**
     * Which of four things a day is, for the chip in the strip.
     *
     * The shop being shut outranks everything, so it is tested first: a
     * barber marked "custom" on a holiday is still not working, and a chip
     * reading "11:00 AM – 5:00 PM" on a day the door is locked would be a
     * lie the schedule screen told about itself.
     *
     *   shut    the shop is closed that day — a holiday, or a weekday it
     *           does not open. Nothing the barber sets changes it.
     *   off     the shop is open and this barber is not in.
     *   custom  in, but not for the shop's whole day — whether that came
     *           from this date's override or from their ordinary week.
     *   normal  in, following the shop.
     */
    private function statusOf(?array $window, ?array $shopWindow): string
    {
        if ($shopWindow === null) {
            return 'shut';
        }

        if ($window === null) {
            return 'off';
        }

        // Narrower than the shop, however it got that way — a day override or
        // an ordinary weekly row. The chip describes the day as it will be
        // worked, not which table it came out of.
        return $window === $shopWindow ? 'normal' : 'custom';
    }

    /** @param array{0:int,1:int}|null $window */
    private function windowLabel(?array $window): ?string
    {
        if ($window === null) {
            return null;
        }

        return $this->clock($window[0]).' – '.$this->clock($window[1]);
    }

    private function clock(int $minutes): string
    {
        return Carbon::createFromTime(intdiv($minutes, 60), $minutes % 60)->format('g:i A');
    }

    /** A TIME column comes back as 'HH:MM:SS'; the input wants 'HH:MM'. */
    private function hhmm(?string $time): ?string
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        return Carbon::parse($time)->format('H:i');
    }
}
