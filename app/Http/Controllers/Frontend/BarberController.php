<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\BookingSlotService;
use App\Services\PublicSite;

/**
 * Public barber profiles.
 */
class BarberController extends Controller
{
    /**
     * Every published barber, as cards.
     *
     * "Off today" is read from their own hours, the same answer the booking
     * page and the barber's portal give, so the three can never disagree.
     */
    public function index()
    {
        $site = app(PublicSite::class);
        $barbers = PublicSite::safely(fn () => $site->barbers(), collect());

        return view('frontend.barbers', [
            'barbers' => $barbers,
            'offToday' => PublicSite::safely(fn () => $site->offBarberIds($barbers), []),
        ]);
    }

    /**
     * One barber's page.
     *
     * Resolved through publicBarbers(), so an unpublished or deactivated
     * barber is a 404 rather than a page that merely looks empty — the URL
     * stays guessable after someone is un-published, and a stale link should
     * not confirm who used to work here.
     */
    public function show(string $slug)
    {
        $barber = Employee::publicBarbers()->where('slug', $slug)->firstOrFail();

        $site = app(PublicSite::class);

        return view('frontend.barber', [
            'barber'      => $barber,
            'specialties' => $barber->specialtyServices(),
            // Read from the service rather than restated here, so the page
            // cannot drift out of step with what the booking form accepts.
            'shopHours'   => app(BookingSlotService::class)->shopHours(),
            // In, off, or the shop shut — and the next free time, from the
            // same slot service the booking page asks.
            'today'       => PublicSite::safely(fn () => $site->barberToday($barber), null),
        ]);
    }
}
