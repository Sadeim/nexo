<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Bookings that no longer fit the hours.
 *
 * CHANGING THE HOURS NEVER TOUCHES A BOOKING. Not the shop's hours, not a
 * barber's. A customer who was given 6:50 PM in writing keeps 6:50 PM when
 * the shop decides to start closing at 6:30, because the alternative is
 * software quietly cancelling appointments nobody is standing in front of.
 *
 * What the screens do instead is tell whoever just changed it: "four of these
 * are now outside your hours, here they are". Moving them is a phone call and
 * a human decision, so the list is the whole feature.
 *
 * Both questions live here because they are the same question asked of two
 * different windows — the shop's, and one barber's — and a second
 * implementation of "outside" would eventually disagree with this one.
 */
class ScheduleConflicts
{
    /**
     * Never scan the whole table. The diary only opens a few weeks out, and
     * anything further than this is somebody's typo rather than a booking the
     * shop is about to honour.
     */
    private const HORIZON_DAYS = 180;

    private const LIST_LIMIT = 25;

    public function __construct(
        private readonly ShopSettings $shop,
        private readonly EmployeeAvailability $availability,
    ) {}

    /**
     * Future bookings the SHOP can no longer host: on a day it is now closed,
     * or at a time now outside its hours.
     *
     * @return array{count:int, bookings:Collection<int, Booking>}
     */
    public function forShop(): array
    {
        return $this->summarise(
            $this->upcoming()->get(),
            fn (Booking $booking) => ! $this->shopCanHost($booking)
        );
    }

    /**
     * Future bookings this barber is holding that fall outside the hours they
     * now work. Includes the shop's own window, since theirs is clamped
     * inside it — a booking outside the shop is outside everybody.
     *
     * @return array{count:int, bookings:Collection<int, Booking>}
     */
    public function forEmployee(Employee $employee): array
    {
        return $this->summarise(
            $this->upcoming()->where('barber_id', $employee->getKey())->get(),
            fn (Booking $booking) => ! $this->availability->isAvailable(
                $employee,
                Carbon::parse($booking->date)->toDateString(),
                (string) $booking->time
            )
        );
    }

    /** Does the shop's own window still cover this booking? */
    private function shopCanHost(Booking $booking): bool
    {
        $date = Carbon::parse($booking->date)->toDateString();

        $window = $this->shop->windowFor($date);
        $lastStart = $this->shop->lastSlotMinuteFor($date);

        if ($window === null || $lastStart === null) {
            return false;
        }

        $at = Carbon::parse($booking->time);
        $minutes = $at->hour * 60 + $at->minute;

        return $minutes >= $window[0] && $minutes <= $lastStart;
    }

    /**
     * Today onwards, still live.
     *
     * Today included: the shop closing early this afternoon is exactly the
     * edit somebody makes at lunchtime, and the 5 PM booking it strands is
     * the one they most need to see.
     */
    private function upcoming()
    {
        return Booking::query()
            ->with('service')
            ->whereNotNull('date')
            ->whereNotNull('time')
            ->where('date', '>=', Carbon::today()->toDateString())
            ->where('date', '<', Carbon::today()->addDays(self::HORIZON_DAYS)->toDateString())
            ->where('status', '!=', Booking::STATUS_CANCELLED)
            ->orderBy('date')
            ->orderBy('time');
    }

    /**
     * The count is exact; the list is capped. A manager who has just closed
     * the shop for a fortnight needs to know it is ninety bookings without
     * being handed a page ninety rows long.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array{count:int, bookings:Collection<int, Booking>}
     */
    private function summarise(Collection $bookings, callable $isOutside): array
    {
        $outside = $bookings->filter($isOutside)->values();

        return [
            'count' => $outside->count(),
            'bookings' => $outside->take(self::LIST_LIMIT),
        ];
    }
}
