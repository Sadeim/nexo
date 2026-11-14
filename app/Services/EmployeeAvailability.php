<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Which barbers are actually in, on a given day, at a given minute.
 *
 * THE PRECEDENCE, highest first. Each level can only ever REMOVE time:
 *
 *   1. Published and active.   An unpublished or deactivated barber is not
 *                              available at any time, for any reason. This is
 *                              checked first because it is not a scheduling
 *                              question.
 *   2. Shop closure.           A closed date closes it for everybody. No
 *                              barber can open the shop by being free.
 *   3. Shop weekly hours.      The outer bound for the weekday.
 *   4. Day override.           This date, for this barber: off, or a window.
 *   5. Weekly hours.           Their ordinary week: off, or a window.
 *   6. Nothing set.            Follow the shop. THIS IS THE DEFAULT, and the
 *                              one every barber is on today — which is what
 *                              makes this whole file a no-op until somebody
 *                              uses the screen.
 *
 * AND THEN IT IS CLAMPED. Whatever levels 4–6 produce is intersected with
 * level 3, always. A barber cannot open the shop at seven by saying they
 * start at seven, and cannot hold it open past closing by typing a later
 * finish. The shop's hours are a ceiling, not a suggestion; if the
 * intersection is empty the barber is simply not available that day.
 *
 * A malformed row — "custom" with no times, a weekly row missing its end —
 * falls through to the next level rather than being guessed at. The forms
 * will not write one; a hand-edited database should not take a barber off
 * the roster by accident.
 */
class EmployeeAvailability
{
    public function __construct(private readonly ShopSettings $shop) {}

    /**
     * Memoised per date for the life of the request. One page builds a whole
     * day of slots and asks the same question for every one of them.
     *
     * @var array<string, array<int, array{employee: Employee, window: ?array{0:int,1:int}}>>
     */
    private array $rosters = [];

    /**
     * The barbers who could take work on a date, each with the window they
     * actually work — null when they are not in at all.
     *
     * Three queries for the whole day, whatever the number of slots.
     *
     * @return array<int, array{employee: Employee, window: ?array{0:int,1:int}}>
     */
    public function rosterFor(string $date): array
    {
        $key = Carbon::parse($date)->toDateString();

        if (isset($this->rosters[$key])) {
            return $this->rosters[$key];
        }

        $barbers = Employee::publicBarbers()->orderBy('sort_order')->orderBy('name')->get();

        if ($barbers->isEmpty()) {
            return $this->rosters[$key] = [];
        }

        $shopWindow = $this->shop->windowFor($key);
        $ids = $barbers->pluck('id')->all();
        $weekday = (int) Carbon::parse($key)->dayOfWeek;

        $weekly = EmployeeWeeklyHour::query()
            ->whereIn('employee_id', $ids)
            ->where('weekday', $weekday)
            ->get()
            ->keyBy('employee_id');

        $overrides = EmployeeDayOverride::query()
            ->whereIn('employee_id', $ids)
            // Half-open, for the same reason every other date query here is:
            // the `date` cast writes a full datetime.
            ->where('date', '>=', $key)
            ->where('date', '<', Carbon::parse($key)->addDay()->toDateString())
            ->get()
            ->keyBy('employee_id');

        $roster = [];

        foreach ($barbers as $barber) {
            $roster[$barber->id] = [
                'employee' => $barber,
                'window' => $this->resolveWindow(
                    $shopWindow,
                    $overrides->get($barber->id),
                    $weekly->get($barber->id)
                ),
            ];
        }

        return $this->rosters[$key] = $roster;
    }

    /**
     * Levels 3–6 of the precedence, then the clamp.
     *
     * @param  array{0:int,1:int}|null  $shopWindow
     * @return array{0:int,1:int}|null
     */
    private function resolveWindow(
        ?array $shopWindow,
        ?EmployeeDayOverride $override,
        ?EmployeeWeeklyHour $weekly
    ): ?array {
        // Level 2 and 3: the shop is shut, so nobody is in.
        if ($shopWindow === null) {
            return null;
        }

        $theirs = $shopWindow;

        if ($override) {
            if ($override->status === EmployeeDayOverride::STATUS_OFF) {
                return null;
            }

            $custom = $this->windowOf($override->start_time, $override->end_time);

            if ($custom !== null) {
                return $this->clamp($custom, $shopWindow);
            }
            // A 'custom' row with no usable times falls through to the week.
        }

        if ($weekly) {
            if ($weekly->is_off) {
                return null;
            }

            $custom = $this->windowOf($weekly->start_time, $weekly->end_time);

            if ($custom !== null) {
                return $this->clamp($custom, $shopWindow);
            }
        }

        return $theirs;
    }

    /**
     * The intersection. Returns null when there is nothing left of it, which
     * is how "starts at 8, shop opens at 9, closes at 9" becomes "not in".
     *
     * @param  array{0:int,1:int}  $window
     * @param  array{0:int,1:int}  $bounds
     * @return array{0:int,1:int}|null
     */
    private function clamp(array $window, array $bounds): ?array
    {
        $start = max($window[0], $bounds[0]);
        $end = min($window[1], $bounds[1]);

        return $start < $end ? [$start, $end] : null;
    }

    /** The window a barber works on a date, already clamped. Null = not in. */
    public function windowFor(Employee $employee, string $date): ?array
    {
        $roster = $this->rosterFor($date);

        // Not on the roster at all means not published or not active — level
        // 1, which no amount of scheduling can undo.
        return $roster[$employee->id]['window'] ?? null;
    }

    /**
     * Can this barber start an appointment at this minute?
     *
     * Their last start is their own finish less the shop's last-slot offset,
     * by the same rule the shop's own last slot follows — so a barber who
     * finishes at five does not get handed a customer at five.
     */
    public function isAvailable(Employee $employee, string $date, string $time): bool
    {
        $window = $this->windowFor($employee, $date);

        if ($window === null) {
            return false;
        }

        $minutes = $this->toMinutes($time);
        $lastStart = $window[1] - $this->shop->lastSlotOffsetMinutes();

        return $minutes >= $window[0] && $minutes <= $lastStart;
    }

    /**
     * Everyone who could take a customer at this exact time.
     *
     * @return Collection<int, Employee>
     */
    public function availableBarbersAt(string $date, string $time): Collection
    {
        $minutes = $this->toMinutes($time);
        $lastSlotOffset = $this->shop->lastSlotOffsetMinutes();

        return collect($this->rosterFor($date))
            ->filter(function (array $entry) use ($minutes, $lastSlotOffset) {
                $window = $entry['window'];

                return $window !== null
                    && $minutes >= $window[0]
                    && $minutes <= $window[1] - $lastSlotOffset;
            })
            ->map(fn (array $entry) => $entry['employee'])
            ->values();
    }

    /** Is anybody published at all? Separate question, and the slot service cares. */
    public function hasPublishedBarbers(string $date): bool
    {
        return $this->rosterFor($date) !== [];
    }

    /**
     * Forget the memoised rosters.
     *
     * Only a long-lived process that writes hours and then reads them back —
     * a test, an artisan command — needs this. A web request reads the roster
     * after the write it came in to do.
     */
    public function flush(): void
    {
        $this->rosters = [];
    }

    /** @return array{0:int,1:int}|null */
    private function windowOf(?string $start, ?string $end): ?array
    {
        $from = $this->toMinutesOrNull($start);
        $to = $this->toMinutesOrNull($end);

        if ($from === null || $to === null || $to <= $from) {
            return null;
        }

        return [$from, $to];
    }

    private function toMinutesOrNull(?string $time): ?int
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        return $this->toMinutes($time);
    }

    private function toMinutes(string $time): int
    {
        $parsed = Carbon::parse($time);

        return $parsed->hour * 60 + $parsed->minute;
    }
}
