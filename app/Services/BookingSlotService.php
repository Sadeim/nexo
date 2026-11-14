<?php

namespace App\Services;

use App\Exceptions\SlotUnavailableException;
use App\Models\Booking;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The single authority on when the shop can take a booking.
 *
 * Everything that decides whether a slot is bookable goes through here: the
 * public slot list, the server-side guard in storeBooking, and the admin's
 * barber-assignment dropdown.
 *
 * WHERE THE HOURS COME FROM
 * Not from here any more. The opening hours, the slot length, how far ahead
 * the diary runs and whether online booking is on at all are rows Ahmed
 * edits (App\Services\ShopSettings), and who is actually in on a given day
 * is the barbers' own schedules (App\Services\EmployeeAvailability). This
 * class is the rule, not the data. It used to carry four hard-coded minute
 * constants while an opening_hours table sat beside it saying something
 * different; whichever of those two a reader found, the other one existed.
 *
 * CAPACITY
 * The shop can serve as many customers at once as it has barbers ON THAT
 * DAY, at THAT TIME — so capacity is a question about a specific minute, not
 * a headcount. A slot where four barbers are published but three are off
 * holds one booking. With no published barbers at all the capacity is 1,
 * which is how the shop behaved before barbers existed and keeps the site
 * bookable while profiles are being set up.
 *
 * A booking either names a barber or means "any available barber" (NULL).
 * That gives two questions, and a slot must pass both:
 *   - is the shop full at this time?            total occupants < capacity
 *   - is THIS barber already busy at this time? only when one was named
 *
 * HOW EACH HALF IS ENFORCED
 * The two halves of the rule are protected by different mechanisms, because
 * only one of them can be expressed as a constraint:
 *
 *   - per-barber: CONSTRAINT-protected. `bookings.slot_key` carries a unique
 *     index, so a second booking for the same barber at the same time is
 *     rejected by the database no matter how the two requests interleave or
 *     what isolation level the server runs. Wrap such a write in
 *     guardSlotUniqueness() to turn the collision into a plain refusal.
 *
 *   - capacity ("any available barber"): SERIALISED by a named lock. A count
 *     against a limit cannot be a unique index, so this half is a read
 *     followed by a write. withSlotLock() gives one slot's worth of work a
 *     named advisory lock, so two requests for the same date and time take
 *     their turn instead of both passing the count.
 *
 *     It is a named lock rather than lockForUpdate alone because production
 *     runs READ-COMMITTED (MariaDB 11.8, global), where InnoDB takes no gap
 *     locks on a ranged SELECT ... FOR UPDATE — so nothing stops a competing
 *     INSERT into a slot whose existing rows are locked. A named lock does
 *     not depend on the isolation level at all. lockForUpdate stays: it still
 *     protects the rows that do exist.
 *
 * OCCUPANCY
 * "Occupied" means any booking whose status is not `cancelled` — matching
 * SendBookingReminders. The two methods in this class previously disagreed
 * about this (one excluded only `cancelled`, the other counted only `pending`
 * and `confirmed`), so a booking in any other state blocked the server guard
 * while staying invisible in the slot list.
 */
class BookingSlotService
{
    /** A booking in this state frees its slot again. */
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * How long to wait for another request to finish with the same slot.
     *
     * Long enough to outlast a slow write on a loaded box, short enough that
     * a customer is told "taken" rather than left watching a spinner.
     */
    public const SLOT_LOCK_TIMEOUT_SECONDS = 5;

    public function __construct(
        private readonly ShopSettings $shop,
        private readonly EmployeeAvailability $availability,
    ) {}

    // ---------- Opening hours ----------

    /**
     * How long one appointment occupies a barber, and the step of the grid.
     *
     * Was a constant. It is a setting now because twenty minutes is a fact
     * about how this shop cuts hair, not about this software, and the person
     * who would change it cannot deploy.
     */
    public function slotMinutes(): int
    {
        return $this->shop->slotMinutes();
    }

    /**
     * Opening minute and last bookable slot start for a date.
     *
     * NULL when the shop is shut that day — a weekday marked closed, or a
     * one-off closure. Callers have to say what they do about that rather
     * than being handed a window that quietly produces no slots.
     *
     * @return array{0:int,1:int}|null
     */
    public function workingWindow(string $date): ?array
    {
        $window = $this->shop->windowFor($date);
        $lastSlot = $this->shop->lastSlotMinuteFor($date);

        if ($window === null || $lastSlot === null) {
            return null;
        }

        return [$window[0], $lastSlot];
    }

    /**
     * Display-ready opening hours for the footer, the contact page and the
     * barber page.
     *
     * The closing time shown is when the DOOR closes, not when the last
     * appointment starts, because that is what a customer means by "closes
     * at". Consecutive identical days are collapsed into one line.
     *
     * @return array<int,array{days:string,open:?string,close:?string,closed:bool}>
     */
    public function shopHours(): array
    {
        return $this->shop->displayHours();
    }

    public function isTimeInWorkingHours(string $date, string $time): bool
    {
        $window = $this->workingWindow($date);

        if ($window === null) {
            return false;
        }

        $minutes = $this->toMinutes($time);

        return $minutes >= $window[0] && $minutes <= $window[1];
    }

    /**
     * Is this date one the public form may offer at all?
     *
     * Four separate reasons it might not be, and the customer-facing answer
     * is the same for all of them: no times today.
     */
    public function isBookableDate(string $date): bool
    {
        return $this->shop->onlineBookingEnabled()
            && $this->shop->isWithinBookingWindow($date)
            && $this->workingWindow($date) !== null;
    }

    // ---------- Capacity ----------

    /**
     * How many customers the shop can serve at this exact time.
     *
     * The count of barbers actually on the roster for that minute — off days,
     * late starts and early finishes included. A date and time are required
     * because the answer genuinely differs between them; a headcount that
     * ignored the day was the old lie that let the form sell a slot on an
     * afternoon when everybody was out.
     *
     * Falls back to 1 when NOBODY is published, so the site stays bookable
     * while profiles are being filled in rather than silently refusing every
     * slot. That fallback is about an empty barbers table, not an empty
     * roster: four barbers who are all off is a capacity of zero, correctly.
     */
    public function capacity(string $date, string $time): int
    {
        if (! $this->availability->hasPublishedBarbers($date)) {
            return 1;
        }

        return $this->availability->availableBarbersAt($date, $time)->count();
    }

    // ---------- Availability ----------

    /**
     * Can this exact date/time still be booked, optionally for one barber?
     *
     * Pass $forUpdate inside a DB transaction to hold the slot's rows while
     * the booking is written — see storeBooking. On its own it is a read and
     * the answer can go stale a moment later.
     */
    public function isSlotValidAndAvailable(
        string $date,
        string $time,
        ?int $barberId = null,
        bool $forUpdate = false
    ): bool {
        // Everything the slot list refuses, the guard refuses too: booking
        // switched off, a date past the diary's horizon, a closure, a day the
        // shop does not open. A stale page must not be able to post past any
        // of them.
        if (! $this->isBookableDate($date)) {
            return false;
        }

        if (!$this->isTimeInWorkingHours($date, $time)) {
            return false;
        }

        $slotStart = $this->toMinutes($time);

        // A slot that has already started — or is closer than the shop's lead
        // time — is gone. The slot list has always hidden these; the server
        // guard used to accept them, so a stale page could book a time that
        // had passed.
        if ($this->isTooSoon($date, $slotStart)) {
            return false;
        }

        /*
         * A named barber has to be in. Capacity alone cannot answer this: the
         * shop can have room at 4pm and this particular barber still be at
         * the dentist, and before the roster existed the form would happily
         * sell them.
         */
        if ($barberId !== null && ! $this->barberIsOnDuty($barberId, $date, $time)) {
            return false;
        }

        return $this->slotIsOpen(
            $this->occupantsOfDay($date, $forUpdate),
            $slotStart,
            $barberId,
            $this->capacity($date, $time)
        );
    }

    /**
     * Is this barber on the roster at this minute?
     *
     * Reads the roster rather than the employee, so an id that is not
     * published, not active, or not in that day all answer false the same
     * way — and an id that does not exist cannot get a true.
     */
    private function barberIsOnDuty(int $barberId, string $date, string $time): bool
    {
        return $this->availability
            ->availableBarbersAt($date, $time)
            ->contains(fn ($barber) => (int) $barber->id === $barberId);
    }

    /**
     * Every bookable slot for a date, each flagged with whether it is taken.
     *
     * Taken slots are returned `disabled` rather than omitted so the UI can
     * grey them out — a customer seeing "4:20 PM, unavailable" understands the
     * shop is busy, where a missing row just looks like the shop is shut.
     * Slots whose time has already passed are still omitted: they are gone,
     * not busy.
     *
     * @return array<int,array{value:string,label:string,disabled:bool}>
     */
    public function getAvailableSlots(string $date, ?int $barberId = null): array
    {
        // A day the shop is shut, a date beyond the horizon, or booking
        // switched off entirely: no times, and the page says why.
        if (! $this->isBookableDate($date)) {
            return [];
        }

        [$openMin, $lastSlotMin] = $this->workingWindow($date);

        $occupants = $this->occupantsOfDay($date);
        $step = $this->slotMinutes();

        $slots = [];

        for ($m = $openMin; $m <= $lastSlotMin; $m += $step) {
            if ($this->isTooSoon($date, $m)) {
                continue;
            }

            $time = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);

            /*
             * Capacity is read per slot, because the roster changes through
             * the day: three barbers at noon and one at six is three
             * bookable chairs and then one. The roster itself is loaded once
             * for the whole date (EmployeeAvailability memoises it), so this
             * is arithmetic rather than a query per row.
             */
            $open = $barberId !== null
                ? $this->barberIsOnDuty($barberId, $date, $time)
                : true;

            $slots[] = [
                'value'    => $time,
                'label'    => Carbon::createFromTime(intdiv($m, 60), $m % 60)->format('g:i A'),
                'disabled' => ! $open
                    || ! $this->slotIsOpen($occupants, $m, $barberId, $this->capacity($date, $time)),
            ];
        }

        return $slots;
    }

    /**
     * Serialise everything touching one slot behind a named lock.
     *
     * The lock covers the SLOT, not the table: two customers booking
     * different times never wait on each other, and the shop can still take
     * concurrent bookings all day. Only the same date and time queue up.
     *
     * Acquired before the transaction and released in a finally, because a
     * lock held past a failure would wedge that slot for every later request
     * until the connection closed.
     *
     * Failing to get the lock is treated as the slot being unavailable: the
     * only thing that holds it is another booking for the same slot getting
     * there first, which is exactly what the customer needs to be told.
     *
     * @template T
     * @param  callable():T  $work
     * @return T
     *
     * @throws SlotUnavailableException
     */
    public function withSlotLock(string $date, string $time, callable $work): mixed
    {
        $connection = DB::connection();

        // Named locks are a MySQL/MariaDB feature. SQLite has no equivalent
        // and no concurrency to protect against in the test suite, so there
        // the lock is simply not taken.
        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $work();
        }

        $name = $this->slotLockName($date, $time);

        if (!$this->acquireSlotLock($name)) {
            throw SlotUnavailableException::forShop();
        }

        try {
            return $work();
        } finally {
            $this->releaseSlotLock($name);
        }
    }

    /**
     * The lock name for one slot, normalised the same way slot_key is.
     *
     * '10:00' and '10:00:00' are one appointment; if they produced two lock
     * names the two requests would not queue and the lock would be decorative.
     */
    public function slotLockName(string $date, string $time): string
    {
        return sprintf(
            'booking:%s|%s',
            Carbon::parse($date)->toDateString(),
            Carbon::parse($time)->format('H:i:s')
        );
    }

    /** GET_LOCK: 1 acquired, 0 timed out, NULL on error. Only 1 will do. */
    protected function acquireSlotLock(string $name): bool
    {
        $row = DB::connection()->selectOne(
            'SELECT GET_LOCK(?, ?) AS acquired',
            [$name, self::SLOT_LOCK_TIMEOUT_SECONDS]
        );

        return (int) ($row->acquired ?? 0) === 1;
    }

    /**
     * Released on the same connection that took it, which is why this uses
     * DB::connection() rather than a new one.
     *
     * A failure here must not replace whatever the caller was already
     * throwing, so it is logged rather than raised; the lock would be freed
     * when the connection closes in any case.
     */
    protected function releaseSlotLock(string $name): void
    {
        try {
            DB::connection()->statement('SELECT RELEASE_LOCK(?)', [$name]);
        } catch (\Throwable $e) {
            Log::warning('Could not release booking slot lock', [
                'lock' => $name,
                'err'  => $e->getMessage(),
            ]);
        }
    }

    /**
     * Run a write that may hit the per-barber uniqueness constraint, and
     * answer a collision the same way the rule itself would.
     *
     * Without this the customer sees a 500 from a race they cannot do
     * anything about, instead of being told the barber is busy.
     *
     * @template T
     * @param  callable():T  $write
     * @return T
     *
     * @throws SlotUnavailableException
     */
    public function guardSlotUniqueness(callable $write): mixed
    {
        try {
            return $write();
        } catch (QueryException $e) {
            if ($this->isSlotKeyCollision($e)) {
                throw SlotUnavailableException::forBarber();
            }

            throw $e;
        }
    }

    /**
     * Was this integrity error our slot constraint, rather than some other
     * one?
     *
     * Matched on each driver's constraint signature:
     *   MySQL  — Duplicate entry '...' for key 'bookings_slot_key_unique'
     *   SQLite — UNIQUE constraint failed: bookings.slot_key
     *
     * Deliberately NOT matched on the bare column name. QueryException's
     * message embeds the whole failing statement, and an insert into bookings
     * names slot_key in its column list — so any failed write to this table,
     * a missing-date NOT NULL violation included, looked like a busy barber
     * and got reported to the customer as one.
     *
     * Any other integrity violation is someone else's bug and is rethrown
     * rather than dressed up as an unavailable slot.
     */
    private function isSlotKeyCollision(QueryException $e): bool
    {
        if ((string) $e->getCode() !== '23000') {
            return false;
        }

        // errorInfo[2] is the driver's own message, without the SQL. Preferred
        // when present; the message is the fallback, matched on the same two
        // signatures so the SQL text cannot trigger it.
        $haystack = $e->errorInfo[2] ?? $e->getMessage();

        return str_contains($haystack, 'bookings_slot_key_unique')
            || str_contains($haystack, 'bookings.slot_key');
    }

    // ---------- Internals ----------

    /**
     * The one rule, shared by the slot list and the server guard so they can
     * never drift apart.
     *
     * @param  array<int,array{start:int,barber_id:?int}>  $occupants
     */
    private function slotIsOpen(array $occupants, int $slotStart, ?int $barberId, int $capacity): bool
    {
        $taken      = 0;
        $barberBusy = false;

        foreach ($occupants as $occupant) {
            if (!$this->overlapsSlot($occupant['start'], $slotStart)) {
                continue;
            }

            $taken++;

            if ($barberId !== null
                && $occupant['barber_id'] !== null
                && (int) $occupant['barber_id'] === $barberId) {
                $barberBusy = true;
            }
        }

        if ($taken >= $capacity) {
            return false;
        }

        return !$barberBusy;
    }

    /**
     * Non-cancelled bookings for a date, reduced to what the rule needs.
     *
     * @return array<int,array{start:int,barber_id:?int}>
     */
    private function occupantsOfDay(string $date, bool $forUpdate = false): array
    {
        // Matched as a half-open day range rather than by equality.
        //
        // Booking::$casts declares `date` as a date, and Laravel writes it
        // through the connection's datetime format — so the stored value is
        // "2026-11-11 00:00:00". MySQL's DATE column silently truncates that,
        // which is the only reason `where('date', $date)` ever matched; on any
        // driver that keeps what it was given it matches nothing at all and
        // every slot reads as free.
        //
        // A range works on both, and unlike whereDate() it leaves the
        // (date, time) index usable.
        $dayStart = Carbon::parse($date)->startOfDay();

        $query = Booking::query()
            ->where('date', '>=', $dayStart->toDateString())
            ->where('date', '<', $dayStart->copy()->addDay()->toDateString())
            ->where('status', '!=', self::STATUS_CANCELLED);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->get(['id', 'time', 'barber_id'])
            ->map(fn (Booking $booking) => [
                'start'     => $this->toMinutes((string) $booking->time),
                'barber_id' => $booking->barber_id,
            ])
            ->all();
    }

    /**
     * Do two appointments of equal length collide?
     *
     * Compared as ranges rather than equal start times because a booking
     * created by hand in the dashboard need not sit on the 20-minute grid,
     * and such a booking still ties up a barber across the slots it spans.
     */
    private function overlapsSlot(int $bookingStart, int $slotStart): bool
    {
        $length = $this->slotMinutes();

        return $bookingStart < $slotStart + $length
            && $bookingStart + $length > $slotStart;
    }

    /**
     * Is this slot in the past, or too close to now to take?
     *
     * The shop's lead time is how much notice it wants; at the default of
     * zero this is exactly the old rule — a slot that has started is gone —
     * and only ever true for today. Set it to thirty and the next half hour
     * stops being bookable online, which is how a shop stops a customer
     * turning up at a chair that is already occupied by them.
     */
    private function isTooSoon(string $date, int $slotStart): bool
    {
        $now = Carbon::now();

        if (!Carbon::parse($date)->startOfDay()->isSameDay($now)) {
            return false;
        }

        return $slotStart <= $now->hour * 60 + $now->minute + $this->shop->minLeadMinutes();
    }

    private function toMinutes(string $time): int
    {
        $parsed = Carbon::parse($time);

        return $parsed->hour * 60 + $parsed->minute;
    }
}
