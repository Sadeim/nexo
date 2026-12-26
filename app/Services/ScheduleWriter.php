<?php

namespace App\Services;

use App\Exceptions\BarberUnavailableException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use App\Models\ShopClosure;
use App\Policies\SchedulePolicy;
use App\Support\ScheduleForm;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * EVERY WRITE TO THE SCHEDULE GOES THROUGH HERE.
 *
 * Four screens can change these rows — the dashboard, /me, /work, and a
 * barber's own profile — across two guards. Written the ordinary way that
 * would be four controllers each doing its own permission check, its own
 * upsert and its own set_by stamp, and the question "can a barber mark a
 * colleague off?" would have four answers that happen to agree today.
 *
 * So the controllers validate (shared form requests, built from
 * App\Support\ScheduleForm) and then call a method here. This class asks
 * SchedulePolicy, does the write, and records who did it. A new screen gets
 * the rules by using it, and cannot get them wrong by not knowing them.
 *
 * It throws rather than aborting: AuthorizationException is what Laravel
 * turns into a 403 for a web request, and an exception is something a console
 * command or a test can catch without pretending to be one.
 */
class ScheduleWriter
{
    public function __construct(
        private readonly SchedulePolicy $policy,
        private readonly ShopSettings $shop,
        private readonly EmployeeAvailability $availability,
        private readonly BookingSlotService $slots,
    ) {}

    // ---------- the shop ----------

    /**
     * The six dials and the weekly hours, in one save.
     *
     * One method because they are one form: a manager who shortens Friday
     * and lengthens the appointment at the same time should not be able to
     * get half of it saved.
     *
     * @param  array<string, mixed>  $data  already validated
     */
    public function saveShopSettings(array $data, Admin|Employee|null $actor): void
    {
        $this->assertShop($actor);

        $dials = [];

        foreach (ScheduleForm::settingFields() as $key => $field) {
            if ($field['type'] === 'toggle') {
                // A checkbox is absent when it is off, so its absence is the
                // value — not a reason to leave the old one in place.
                $dials[$key] = (bool) ($data[$key] ?? false);

                continue;
            }

            if ($field['type'] === 'pin') {
                // Write-only. "Remove" empties it; new digits replace it,
                // hashed — the digits themselves are never stored; an empty
                // box leaves the current one alone.
                if (! empty($data[$key.'_clear'])) {
                    $dials[$key] = '';
                } elseif (filled($data[$key] ?? null)) {
                    $dials[$key] = Hash::make((string) $data[$key]);
                }

                continue;
            }

            if (array_key_exists($key, $data)) {
                $dials[$key] = $data[$key];
            }
        }

        DB::transaction(function () use ($dials, $data) {
            $this->shop->save($dials);

            if (isset($data['week']) && is_array($data['week'])) {
                $this->shop->saveWeek($this->weekFromForm($data['week']));
            }
        });

        $this->availability->flush();
    }

    /**
     * A day the shop is shut. Matched on the date so saving the same holiday
     * twice edits the note rather than growing a second row the reader would
     * have to choose between.
     */
    public function addClosure(array $data, Admin|Employee|null $actor): ShopClosure
    {
        $this->assertShop($actor);

        $day = Carbon::parse($data['date'])->toDateString();

        $closure = $this->onDate(ShopClosure::query(), $day)->first()
            ?? new ShopClosure(['date' => $day]);

        $closure->fill(['note' => $data['note'] ?? null])->save();

        $this->availability->flush();

        return $closure;
    }

    public function removeClosure(ShopClosure $closure, Admin|Employee|null $actor): void
    {
        $this->assertShop($actor);

        $closure->delete();

        $this->availability->flush();
    }

    // ---------- one barber's hours ----------

    /**
     * A barber's ordinary week.
     *
     * "Follows the shop" is stored as the ABSENCE of a row, not as a row
     * saying so. That keeps one meaning for an empty table — every barber
     * follows the shop, which is where they all started — and means clearing
     * a custom week leaves nothing behind to go stale when the shop's own
     * hours change.
     *
     * @param  array<int, array{mode:string, from?:?string, to?:?string}>  $week
     */
    public function saveWeeklyHours(Employee $subject, array $week, Admin|Employee|null $actor): void
    {
        $this->assertManages($actor, $subject);

        DB::transaction(function () use ($subject, $week) {
            foreach ($week as $index => $row) {
                $weekday = (int) $index;

                if ($weekday < 0 || $weekday > 6) {
                    continue;
                }

                $mode = $row['mode'] ?? ScheduleForm::MODE_FOLLOW;

                if ($mode === ScheduleForm::MODE_FOLLOW) {
                    EmployeeWeeklyHour::where('employee_id', $subject->getKey())
                        ->where('weekday', $weekday)
                        ->delete();

                    continue;
                }

                $custom = $mode === ScheduleForm::MODE_CUSTOM;

                // Custom with an unusable pair is not stored as a broken row:
                // it would read as "follows the shop" anyway (see
                // EmployeeAvailability), so it is recorded as exactly that.
                if ($custom && ! $this->isUsablePair($row['from'] ?? null, $row['to'] ?? null)) {
                    EmployeeWeeklyHour::where('employee_id', $subject->getKey())
                        ->where('weekday', $weekday)
                        ->delete();

                    continue;
                }

                EmployeeWeeklyHour::updateOrCreate(
                    ['employee_id' => $subject->getKey(), 'weekday' => $weekday],
                    [
                        'is_off' => ! $custom,
                        'start_time' => $custom ? $row['from'] : null,
                        'end_time' => $custom ? $row['to'] : null,
                    ]
                );
            }
        });

        $this->availability->flush();
    }

    /**
     * One date: off, different hours, or back to their usual week.
     *
     * 'clear' deletes the row rather than storing a third status, for the
     * same reason "follows the shop" is an absent weekly row: one way to say
     * "nothing special about this day".
     *
     * @param  array{start_time?:?string, end_time?:?string, note?:?string}  $data
     */
    public function setDayOverride(
        Employee $subject,
        string $date,
        string $action,
        array $data,
        Admin|Employee|null $actor
    ): ?EmployeeDayOverride {
        $this->assertManages($actor, $subject);

        $day = Carbon::parse($date)->toDateString();

        if ($action === ScheduleForm::DAY_CLEAR) {
            $this->onDate(
                EmployeeDayOverride::where('employee_id', $subject->getKey()),
                $day
            )->delete();

            $this->availability->flush();

            return null;
        }

        $custom = $action === ScheduleForm::DAY_CUSTOM;
        $from = $data['start_time'] ?? null;
        $to = $data['end_time'] ?? null;

        // A custom day whose times cannot be read would fall through to the
        // weekly row — which is not what the person tapping "Custom" asked
        // for, so it is refused rather than silently doing something else.
        if ($custom && ! $this->isUsablePair($from, $to)) {
            throw new \InvalidArgumentException('Custom hours need a start and a finish, and the finish has to be later.');
        }

        $override = $this->onDate(
            EmployeeDayOverride::where('employee_id', $subject->getKey()),
            $day
        )->first() ?? new EmployeeDayOverride([
            'employee_id' => $subject->getKey(),
            'date' => $day,
        ]);

        $override->fill([
            'status' => $custom ? EmployeeDayOverride::STATUS_CUSTOM : EmployeeDayOverride::STATUS_OFF,
            'start_time' => $custom ? $from : null,
            'end_time' => $custom ? $to : null,
            'note' => $data['note'] ?? null,
            // Who changed it, so a barber who finds a Tuesday marked off can
            // be told it was Ahmed and not a bug.
            'set_by_type' => $this->policy->authorType($actor),
            'set_by_id' => $actor?->getKey(),
        ])->save();

        $this->availability->flush();

        return $override;
    }

    // ---------- handing a booking to a barber ----------

    /**
     * Assign (or unassign) a booking's barber, as the shop rather than the
     * customer.
     *
     * Goes through the same lock and the same unique constraint a customer
     * booking goes through, so a manager assigning Omar at 3:00 queues behind
     * a customer booking Omar at 3:00 instead of racing it.
     *
     * Capacity is deliberately not re-checked: this booking already occupies
     * a chair, and counting it against the limit would read as "full" and
     * refuse every reassignment. Only the per-barber half can be broken here,
     * and the database is what enforces that half.
     */
    public function assignBooking(Booking $booking, ?int $barberId, Admin|Employee|null $actor): void
    {
        if (! $this->policy->assignBookings($actor)) {
            throw new AuthorizationException('You cannot assign bookings.');
        }

        $date = Carbon::parse($booking->date)->toDateString();
        $time = (string) $booking->time;

        if ($barberId !== null) {
            $barber = Employee::publicBarbers()->whereKey($barberId)->first();

            if (! $barber) {
                throw new BarberUnavailableException('That barber is not taking bookings.');
            }

            // The hours the barber actually works that day. Without this the
            // one path that bypasses the public form could put a customer in
            // a chair on somebody's day off — the screens would show the
            // booking, and the barber would not be there.
            if (! $this->availability->isAvailable($barber, $date, $time)) {
                throw new BarberUnavailableException($barber->first_name.' is not working at that time.');
            }
        }

        $this->slots->withSlotLock($date, $time, fn () => DB::transaction(
            fn () => $this->slots->guardSlotUniqueness(fn () => $booking->forceFill([
                'barber_id' => $barberId,
                // The shop chose this, not the customer. Cleared with the
                // barber, so an unassigned booking carries no author.
                'assigned_by' => $barberId === null ? null : Booking::ASSIGNED_BY_MANAGER,
            ])->save())
        ));
    }

    // ---------- gates ----------

    private function assertShop(Admin|Employee|null $actor): void
    {
        if (! $this->policy->manageShop($actor)) {
            throw new AuthorizationException('You cannot change the shop settings.');
        }
    }

    private function assertManages(Admin|Employee|null $actor, Employee $subject): void
    {
        if (! $this->policy->manage($actor, $subject)) {
            throw new AuthorizationException('You cannot change that schedule.');
        }
    }

    // ---------- shapes ----------

    /**
     * The posted grid, as ShopSettings::saveWeek() wants it.
     *
     * @param  array<int, array{closed?:mixed, from?:?string, to?:?string}>  $week
     * @return array<int, array{0:string,1:string}|null>
     */
    private function weekFromForm(array $week): array
    {
        $rows = [];

        foreach ($week as $index => $row) {
            $weekday = (int) $index;

            if ($weekday < 0 || $weekday > 6) {
                continue;
            }

            $closed = filter_var($row['closed'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $rows[$weekday] = $closed || ! $this->isUsablePair($row['from'] ?? null, $row['to'] ?? null)
                ? null
                : [$row['from'], $row['to']];
        }

        return $rows;
    }

    /**
     * One date, as a half-open range.
     *
     * updateOrCreate() CANNOT be used to find these rows, and this is why.
     * The `date` cast writes a full datetime, so `where('date', '2026-11-18')`
     * matches on MySQL — where the column truncates — and matches NOTHING on
     * SQLite, where the stored string is '2026-11-18 00:00:00'. An upsert
     * keyed that way therefore finds no row and inserts a second one for a
     * day that already has one, straight into the unique index: a 500 on one
     * engine and a silent duplicate on the other, from the same code.
     *
     * Every date query in this codebase is written this way for exactly that
     * reason. See BookingSlotService and PortalController::onDay.
     */
    private function onDate($query, string $date)
    {
        return $query
            ->where('date', '>=', $date)
            ->where('date', '<', Carbon::parse($date)->addDay()->toDateString());
    }

    private function isUsablePair(?string $from, ?string $to): bool
    {
        if ($from === null || $to === null || trim($from) === '' || trim($to) === '') {
            return false;
        }

        return $this->minutes($to) > $this->minutes($from);
    }

    private function minutes(string $time): int
    {
        $at = Carbon::parse($time);

        return $at->hour * 60 + $at->minute;
    }
}
