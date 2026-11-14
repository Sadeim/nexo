<?php

namespace App\Observers;

use App\Models\Booking;
use Illuminate\Support\Facades\DB;

/**
 * Keeps `bookings.slot_key` in step with the row it describes.
 *
 * The key backs a unique index, so it is only as trustworthy as its weakest
 * writer — one controller setting it by hand in a slightly different format
 * and the constraint silently stops catching anything. So exactly one place
 * computes it, on every save, and no caller is expected to remember.
 */
class BookingObserver
{
    /**
     * Runs for both inserts and updates, which is the point: a booking that
     * is cancelled, reassigned to another barber, or moved to another time
     * has to release or claim a slot, and all three arrive as updates.
     */
    public function saving(Booking $booking): void
    {
        $booking->slot_key = $booking->resolveSlotKey();
    }

    /**
     * A booking that arrives already naming a barber was the customer's
     * choice — that is the only way the public form produces one.
     *
     * Here rather than in the booking controller because the controller,
     * its validation and its routes are not to be touched, and because this
     * is a fact about the row rather than about the form: whoever creates a
     * booking with a barber on it is recording a request for that barber.
     * The shop handing one out later is an UPDATE, and
     * App\Services\ScheduleWriter stamps that as 'manager'.
     */
    public function creating(Booking $booking): void
    {
        if ($booking->barber_id !== null && $booking->assigned_by === null) {
            $booking->assigned_by = Booking::ASSIGNED_BY_CUSTOMER;
        }
    }

    /**
     * Tell the browser that made this booking which one it was.
     *
     * The booking page shows a confirmation at a signed URL, and to build one
     * it needs the booking's id. The endpoint that creates the booking returns
     * only {success, message} — and that endpoint, its validation and its
     * response are not to be touched. So the id travels through the booker's
     * own session instead: written here, read once by /book/confirmed, which
     * redirects to the signed page.
     *
     * Only for the public form's route, so nothing the dashboard or a console
     * command creates ever lands in anybody's session. After commit, so an id
     * is never handed out for a row that was rolled back.
     */
    public function created(Booking $booking): void
    {
        $request = request();

        if (! $request || ! $request->routeIs('bookings.store') || ! $request->hasSession()) {
            return;
        }

        $session = $request->session();
        $id = $booking->getKey();

        DB::afterCommit(fn () => $session->put(self::CONFIRMED_KEY, $id));
    }

    /** The session key /book/confirmed reads. */
    public const CONFIRMED_KEY = 'book.confirmed';
}
