<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\Service;
use App\Models\Setting;
use App\Models\ShopClosure;
use App\Observers\BookingObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * /book — the page that replaced the booking modal.
 *
 * The page books nothing itself: it posts to the modal's three endpoints,
 * unchanged. What is tested here is what is new — the page, what it offers
 * on which day, the deep links, and the confirmation at a signed URL.
 */
class BookingPageTest extends TestCase
{
    use RefreshDatabase;
    use SeedsShopHours;

    /** Tuesday 17 Nov 2026, 08:00. */
    private const NOW = '2026-11-17 08:00:00';
    private const WEDNESDAY = '2026-11-18';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::NOW);
        $this->seedLegacyShopHours();
    }

    // ---------- the page ----------

    public function test_it_renders_with_nothing_set_up(): void
    {
        $this->get(route('book'))
            ->assertOk()
            ->assertSee('Choose your')
            ->assertSee('Any available barber');
    }

    public function test_it_offers_services_and_packages_with_their_prices(): void
    {
        Service::create(['name' => 'Skin Fade', 'price' => 40, 'duration_minutes' => 40]);
        Service::create(['name' => 'Haircut & Beard', 'price' => 55, 'is_featured' => 1]);

        $this->get(route('book'))
            ->assertOk()
            ->assertSee('Skin Fade')
            ->assertSee('40 min')
            ->assertSee('$40')
            ->assertSee('Packages')
            ->assertSee('$55');
    }

    /**
     * The date strip runs as far as the shop's own horizon — a setting,
     * not a number in the page.
     */
    public function test_the_date_strip_follows_the_booking_horizon(): void
    {
        $this->setShopSetting('max_advance_days', 3);

        $body = $this->get(route('book'))->assertOk()->getContent();

        $this->assertSame(4, substr_count($body, 'data-day-option='), 'Today plus three days.');
        $this->assertStringContainsString('data-day-option="2026-11-20"', $body);
        $this->assertStringNotContainsString('data-day-option="2026-11-21"', $body);
    }

    public function test_a_closed_day_is_offered_disabled(): void
    {
        ShopClosure::create(['date' => self::WEDNESDAY, 'note' => 'Thanksgiving']);

        $body = $this->get(route('book'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/value="'.self::WEDNESDAY.'"[^>]*data-shop-open="0"[^>]*disabled/s',
            $body
        );
    }

    /** Who is off on each date comes from their own hours. */
    public function test_each_date_carries_who_is_off(): void
    {
        $omar = Employee::factory()->published()->create(['name' => 'Omar Haddad']);
        Employee::factory()->published()->create(['name' => 'Sami Nasser']);

        EmployeeDayOverride::create([
            'employee_id' => $omar->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $body = $this->get(route('book'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/data-day-option="'.self::WEDNESDAY.'"\s+data-off="\['.$omar->id.'\]"/',
            $body
        );

        // ...and only on that date.
        $this->assertMatchesRegularExpression('/data-day-option="2026-11-19"\s+data-off="\[\]"/', $body);
    }

    /** Nobody in: nobody to give the customer to, so the day is not bookable. */
    public function test_a_day_everyone_is_off_is_not_bookable(): void
    {
        $omar = Employee::factory()->published()->create();

        EmployeeDayOverride::create([
            'employee_id' => $omar->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $this->assertMatchesRegularExpression(
            '/value="'.self::WEDNESDAY.'"[^>]*data-shop-open="0"/s',
            $this->get(route('book'))->assertOk()->getContent()
        );
    }

    // ---------- deep links ----------

    public function test_a_service_in_the_query_is_preselected(): void
    {
        $fade = Service::create(['name' => 'Skin Fade', 'price' => 40]);

        $body = $this->get(route('book', ['service' => $fade->id]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="service" value="'.$fade->id.'"[^>]*checked/s', $body);
        $this->assertStringContainsString('presetServiceId: '.$fade->id, $body);
    }

    public function test_a_made_up_service_id_is_ignored(): void
    {
        $this->get(route('book', ['service' => '99999']))
            ->assertOk()
            ->assertSee('presetServiceId: null', false);

        $this->get(route('book', ['service' => '1 OR 1=1']))
            ->assertOk()
            ->assertSee('presetServiceId: null', false);
    }

    // ---------- booking switched off ----------

    /**
     * The page says so in the shop's words and gives the phone. Every other
     * page, and every endpoint, carries on.
     */
    public function test_with_online_booking_off_the_page_shows_the_message_and_the_phone(): void
    {
        Setting::create(['key' => 'phone', 'value' => '(224) 669-8063']);
        $this->setShopSetting('online_booking_enabled', false);
        $this->setShopSetting('closed_message', 'Booking is paused for the holidays.');

        $this->get(route('book'))
            ->assertOk()
            ->assertSee('Booking is paused for the holidays.')
            ->assertSee('tel:+12246698063', false)
            ->assertDontSee('id="book-app"', false);

        // The rest of the site is unaffected...
        $this->get('/')->assertOk()->assertDontSee('Booking is paused');

        // ...and the endpoints behind the form still answer.
        $this->getJson(route('bookings.booked-slots', ['date' => self::WEDNESDAY]))->assertOk();
    }

    // ---------- after booking ----------

    private function store(array $overrides = [])
    {
        $service = Service::create(['name' => 'Skin Fade', 'price' => 40, 'duration_minutes' => 40]);

        return $this->postJson(route('bookings.store'), array_merge([
            'first_name' => 'Marcus',
            'last_name' => 'Reed',
            'phone' => '2246698063',
            'date' => self::WEDNESDAY,
            'time' => '10:00',
            'service_id' => $service->id,
        ], $overrides));
    }

    /**
     * The store endpoint is untouched and still answers only
     * {success, message}. The id reaches the confirmation through the
     * booker's own session.
     */
    public function test_a_booking_leaves_its_id_in_the_bookers_session(): void
    {
        $this->store()->assertOk()->assertExactJson([
            'success' => true,
            'message' => 'Booking saved. We have your number if anything changes.',
        ]);

        $booking = Booking::firstOrFail();

        $this->assertSame($booking->id, session(BookingObserver::CONFIRMED_KEY));
    }

    public function test_confirmed_redirects_to_the_signed_page_once(): void
    {
        $this->store()->assertOk();
        $booking = Booking::firstOrFail();

        $response = $this->get(route('book.confirmed'));

        $response->assertRedirect();
        $this->assertStringContainsString('/book/confirmed/'.$booking->id.'?', $response->headers->get('Location'));
        $this->assertStringContainsString('signature=', $response->headers->get('Location'));

        // Read once: a second visit has nothing to show and goes back to /book.
        $this->get(route('book.confirmed'))->assertRedirect(route('book'));
    }

    public function test_a_browser_that_booked_nothing_is_sent_to_book(): void
    {
        $this->get(route('book.confirmed'))->assertRedirect(route('book'));
    }

    /** Nothing created outside the public form lands in anybody's session. */
    public function test_a_booking_made_elsewhere_does_not_touch_the_session(): void
    {
        Booking::factory()->create();

        $this->assertNull(session(BookingObserver::CONFIRMED_KEY));
    }

    public function test_the_signed_confirmation_shows_the_booking(): void
    {
        Setting::create(['key' => 'address', 'value' => '15 E Miner St']);
        $omar = Employee::factory()->published()->create(['name' => 'Omar Haddad']);

        $this->store(['barber_id' => $omar->id, 'email' => 'marcus@example.com'])->assertOk();
        $booking = Booking::firstOrFail();

        $url = $this->get(route('book.confirmed'))->headers->get('Location');

        $this->get($url)
            ->assertOk()
            ->assertSee('booked, Marcus.', false)
            ->assertSee('Skin Fade · $40', false)
            ->assertSee('Omar Haddad')
            ->assertSee('Wednesday, November 18 · 10:00 AM', false)
            ->assertSee('15 E Miner St')
            // The honest line: there is an email, so an email is on its way.
            ->assertSee('A confirmation email is on its way.')
            ->assertDontSee('texted', false)
            ->assertSee('Appointment confirmed');
    }

    public function test_without_an_email_it_does_not_promise_one(): void
    {
        $this->store()->assertOk();

        $this->get($this->get(route('book.confirmed'))->headers->get('Location'))
            ->assertOk()
            ->assertSee('We have your number')
            ->assertSee('ending 8063')
            ->assertDontSee('2246698063')
            ->assertDontSee('confirmation email');
    }

    /** 404, not 403: whether booking 412 exists is not this page's to say. */
    public function test_an_unsigned_or_tampered_confirmation_is_a_404(): void
    {
        $this->store()->assertOk();
        $booking = Booking::firstOrFail();

        $this->get('/book/confirmed/'.$booking->id)->assertNotFound();

        $signed = URL::temporarySignedRoute('book.receipt', now()->addDay(), ['booking' => $booking->id]);
        $this->get(str_replace('/confirmed/'.$booking->id, '/confirmed/'.($booking->id + 1), $signed))->assertNotFound();
    }

    public function test_an_expired_confirmation_is_a_404(): void
    {
        $this->store()->assertOk();
        $booking = Booking::firstOrFail();

        $signed = URL::temporarySignedRoute('book.receipt', now()->addDay(), ['booking' => $booking->id]);

        $this->travel(2)->days();

        $this->get($signed)->assertNotFound();
    }

    public function test_a_cancelled_booking_says_so(): void
    {
        $this->store()->assertOk();
        $booking = Booking::firstOrFail();
        $booking->update(['status' => Booking::STATUS_CANCELLED]);

        $signed = URL::temporarySignedRoute('book.receipt', now()->addDay(), ['booking' => $booking->id]);

        $this->get($signed)
            ->assertOk()
            ->assertSee('This booking was')
            ->assertDontSee('Add to calendar');
    }

    // ---------- the .ics ----------

    public function test_the_calendar_file_is_a_valid_event_in_utc(): void
    {
        Setting::create(['key' => 'address', 'value' => '15 E Miner St, Arlington Heights, IL']);
        $this->store()->assertOk();
        $booking = Booking::firstOrFail();

        $signed = URL::temporarySignedRoute('book.calendar', now()->addDay(), ['booking' => $booking->id]);

        $response = $this->get($signed)->assertOk();

        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));

        $ics = $response->getContent();

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString("BEGIN:VEVENT\r\n", $ics);
        // 10:00 in Chicago on 18 Nov is 16:00 UTC (CST, -6); 40 minutes long.
        $this->assertStringContainsString("DTSTART:20261118T160000Z\r\n", $ics);
        $this->assertStringContainsString("DTEND:20261118T164000Z\r\n", $ics);
        $this->assertStringContainsString('SUMMARY:Skin Fade at ', $ics);
        // Commas escaped, as RFC 5545 requires.
        $this->assertStringContainsString('LOCATION:15 E Miner St\, Arlington Heights\, IL', $ics);
        $this->assertStringContainsString('UID:booking-'.$booking->id.'@', $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), 'An .ics line was not folded: '.$line);
        }
    }

    public function test_the_calendar_file_needs_a_signature_too(): void
    {
        $this->store()->assertOk();
        $booking = Booking::firstOrFail();

        $this->get('/book/confirmed/'.$booking->id.'/calendar.ics')->assertNotFound();
    }

    public function test_the_confirmation_links_its_own_calendar_file(): void
    {
        $this->store()->assertOk();

        $page = $this->get($this->get(route('book.confirmed'))->headers->get('Location'))->getContent();

        $this->assertMatchesRegularExpression('#href="[^"]*/calendar\.ics\?[^"]*signature=#', $page);
    }
}
