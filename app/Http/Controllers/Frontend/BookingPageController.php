<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Observers\BookingObserver;
use App\Services\BookingSlotService;
use App\Services\PublicSite;
use App\Services\ShopSettings;
use App\Support\Site;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * /book — the booking page that replaced the modal.
 *
 * WHAT IT DOES NOT DO is book anything. The page posts to the same three
 * endpoints the modal did — identify, available-slots and store — and none
 * of them changed: their routes, validation, capacity rules, locks and
 * responses are exactly what they were. This controller only draws the page
 * and, afterwards, the confirmation.
 *
 * The confirmation lives at a signed URL, because it shows somebody's name,
 * time and barber and must not be reachable by counting ids. See
 * BookingObserver::created() for how the page learns which booking to show
 * without the store endpoint having to say.
 */
class BookingPageController extends Controller
{
    /** How long a confirmation link keeps working after the appointment. */
    private const RECEIPT_DAYS_AFTER = 30;

    public function __construct(
        private readonly PublicSite $site,
        private readonly ShopSettings $shop,
    ) {}

    public function show(Request $request)
    {
        /*
         * Online booking switched off: the page says so, in the shop's own
         * words, and gives the phone. Every other page is unaffected, and so
         * are the endpoints — the shop tablet books through the API.
         */
        if (! $this->shop->onlineBookingEnabled()) {
            return view('frontend.book-closed', [
                'message' => $this->shop->closedMessage(),
            ]);
        }

        $barbers = PublicSite::safely(fn () => $this->site->barbers(), collect());
        $services = PublicSite::safely(fn () => $this->site->services(), collect());
        $packages = PublicSite::safely(fn () => $this->site->packages(), collect());

        /*
         * Deep links. ?barber=slug and ?service=id are resolved against what
         * is actually on offer, so an unknown slug, an unpublished barber or a
         * made-up id is simply ignored — nothing from the query string reaches
         * the form except an id this page itself listed.
         */
        $barber = $request->filled('barber')
            ? $barbers->firstWhere('slug', (string) $request->query('barber'))
            : null;

        $serviceId = (string) $request->query('service', '');
        $service = ctype_digit($serviceId)
            ? $services->concat($packages)->firstWhere('id', (int) $serviceId)
            : null;

        return view('frontend.book', [
            'services' => $services,
            'packages' => $packages,
            'barbers' => $barbers,
            'days' => PublicSite::safely(fn () => $this->site->bookingDays($barbers), []),
            'preselectedBarber' => $barber,
            'preselectedService' => $service,
        ]);
    }

    /**
     * Where the page goes after a successful booking.
     *
     * Reads — once — the id BookingObserver left in this browser's session,
     * and redirects to that booking's signed confirmation. A browser that did
     * not just book anything has nothing there and is sent back to /book.
     */
    public function confirmed(Request $request)
    {
        $id = $request->session()->pull(BookingObserver::CONFIRMED_KEY);
        $booking = $id ? Booking::find($id) : null;

        if (! $booking) {
            return redirect()->route('book');
        }

        $request->session()->flash('book.just_booked', true);

        return redirect()->to($this->receiptUrl($booking));
    }

    /**
     * The confirmation itself.
     *
     * 404, not 403, for a bad or expired signature: the response to "is there
     * a booking number 412?" should be the same whether there is or not.
     */
    public function receipt(Request $request, Booking $booking)
    {
        abort_unless($request->hasValidSignature(), 404);

        $booking->loadMissing(['service', 'barber']);

        return view('frontend.book-confirmed', [
            'booking' => $booking,
            'calendarUrl' => $this->calendarUrl($booking),
            'justBooked' => (bool) $request->session()->get('book.just_booked'),
        ]);
    }

    /** The appointment as an .ics file, for "Add to calendar". */
    public function calendar(Request $request, Booking $booking)
    {
        abort_unless($request->hasValidSignature(), 404);

        $booking->loadMissing(['service', 'barber']);

        return response($this->ics($booking), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="nexo-appointment.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ---------- signed URLs ----------

    public function receiptUrl(Booking $booking): string
    {
        return URL::temporarySignedRoute('book.receipt', $this->expiry($booking), ['booking' => $booking->getKey()]);
    }

    public function calendarUrl(Booking $booking): string
    {
        return URL::temporarySignedRoute('book.calendar', $this->expiry($booking), ['booking' => $booking->getKey()]);
    }

    private function expiry(Booking $booking): Carbon
    {
        $day = $booking->date ? Carbon::parse($booking->date) : Carbon::today();

        return $day->copy()->addDays(self::RECEIPT_DAYS_AFTER)->endOfDay();
    }

    // ---------- the .ics ----------

    /**
     * One VEVENT, in UTC.
     *
     * The booking's date and time are the shop's local time (app.timezone,
     * America/Chicago); converting to UTC with a trailing Z avoids shipping a
     * VTIMEZONE block that every calendar app parses slightly differently.
     *
     * The event lasts as long as the service says it does, or one slot when
     * it says nothing — it is a reminder in somebody's diary, not a booking.
     */
    private function ics(Booking $booking): string
    {
        $tz = config('app.timezone');
        $site = Site::current();

        $start = Carbon::parse(
            Carbon::parse($booking->date)->toDateString().' '.$booking->time,
            $tz
        );

        $minutes = (int) ($booking->service?->duration_minutes ?: app(BookingSlotService::class)->slotMinutes());
        $end = $start->copy()->addMinutes(max(5, $minutes));

        $utc = fn (Carbon $at) => $at->copy()->utc()->format('Ymd\THis\Z');

        $title = ($booking->service?->name ?: 'Appointment').' at '.$site->name();
        $with = $booking->barber ? 'With '.$booking->barber->name.'.' : 'With the first available barber.';
        $call = $site->phone() ? ' To change or cancel, call '.$site->phone().'.' : '';

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Nexo Barbershop//Booking//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:booking-'.$booking->getKey().'@'.(parse_url(config('app.url'), PHP_URL_HOST) ?: 'nexobarbers.com'),
            'DTSTAMP:'.$utc(Carbon::now()),
            'DTSTART:'.$utc($start),
            'DTEND:'.$utc($end),
            'SUMMARY:'.$this->icsText($title),
            'DESCRIPTION:'.$this->icsText($with.$call),
        ];

        if ($site->address()) {
            $lines[] = 'LOCATION:'.$this->icsText($site->address());
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(fn ($line) => $this->fold($line), $lines))."\r\n";
    }

    /** RFC 5545 text: backslash, semicolon, comma and newline escaped. */
    private function icsText(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\;', '\\,', '\\n', '\\n', '\\n'],
            $value
        );
    }

    /** Lines longer than 75 octets are folded onto continuation lines. */
    private function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = [];

        while (strlen($line) > 75) {
            // Never split a multi-byte character.
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }

            $out[] = substr($line, 0, $cut);
            $line = ' '.substr($line, $cut);
        }

        $out[] = $line;

        return implode("\r\n", $out);
    }
}
