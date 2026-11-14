<?php

namespace Tests\Feature\Scheduling;

use App\Models\OpeningHour;
use App\Models\ShopClosure;
use App\Services\BookingSlotService;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * The dials, and the proof that each one actually moves something.
 *
 * A setting nobody reads is worse than a constant: it is a promise to the
 * person editing it that something will change. So every one of these has a
 * test that turns it and watches the slot list respond.
 */
class ShopSettingsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsShopHours;

    private const WEDNESDAY = '2026-11-18';
    private const SUNDAY = '2026-11-22';

    private ShopSettings $shop;
    private BookingSlotService $slots;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShopHours([
            0 => ['10:00', '16:00'],
            1 => ['09:00', '19:00'],
            2 => ['09:00', '19:00'],
            3 => ['09:00', '19:00'],
            4 => ['09:00', '19:00'],
            5 => ['09:00', '19:00'],
            6 => ['09:00', '19:30'],
        ]);

        $this->shop = app(ShopSettings::class);
        $this->slots = app(BookingSlotService::class);

        $this->travelTo('2026-11-16 07:00:00');
    }

    private function values(string $date, ?int $barberId = null): array
    {
        return collect($this->slots->getAvailableSlots($date, $barberId))->pluck('value')->all();
    }

    // ---------- defaults and fallback ----------

    /**
     * The tables may be empty, and when they are the shop behaves exactly as
     * it did when all of this was constants in a PHP file. That is what makes
     * this change safe to deploy before anybody has opened the screen.
     */
    public function test_an_empty_table_is_the_shop_as_it_was_in_code(): void
    {
        OpeningHour::query()->delete();
        $this->forgetShopCaches();

        $this->assertSame(20, $this->shop->slotMinutes());
        $this->assertSame(20, $this->shop->lastSlotOffsetMinutes());
        $this->assertTrue($this->shop->onlineBookingEnabled());

        // Mon–Sat 9:00 to a 7:40 last slot; Sunday 10:00 to 4:40.
        $this->assertSame([9 * 60, 19 * 60 + 40], $this->slots->workingWindow(self::WEDNESDAY));
        $this->assertSame([10 * 60, 16 * 60 + 40], $this->slots->workingWindow(self::SUNDAY));
    }

    /**
     * The rows the theme shipped said the shop closed at "07:30" — half past
     * seven in the morning, three hours before it opens. A row that cannot be
     * read falls back rather than closing the shop: refusing every booking is
     * the more expensive way to be wrong.
     */
    public function test_an_unreadable_row_falls_back_instead_of_shutting_the_shop(): void
    {
        OpeningHour::updateOrCreate(
            ['day' => 'Wednesday'],
            ['from' => '09:30', 'to' => '07:30', 'is_closed' => false]
        );

        $this->forgetShopCaches();

        $this->assertNotNull(
            $this->slots->workingWindow(self::WEDNESDAY),
            'A nonsensical opening-hours row closed the shop for the day.'
        );
    }

    // ---------- the weekly hours ----------

    public function test_the_hours_a_row_carries_are_the_hours_offered(): void
    {
        $this->seedShopHours([3 => ['11:00', '15:00']]);

        $this->assertSame(['11:00', '11:20', '11:40', '12:00', '12:20', '12:40',
            '13:00', '13:20', '13:40', '14:00', '14:20', '14:40'],
            $this->values(self::WEDNESDAY));
    }

    public function test_a_closed_weekday_offers_nothing(): void
    {
        $this->seedShopHours([3 => null]);

        $this->assertSame([], $this->values(self::WEDNESDAY));
        $this->assertFalse($this->slots->isSlotValidAndAvailable(self::WEDNESDAY, '12:00'));
        $this->assertNull($this->slots->workingWindow(self::WEDNESDAY));
    }

    // ---------- slot_minutes ----------

    public function test_the_slot_length_changes_the_grid(): void
    {
        $this->seedShopHours([3 => ['09:00', '10:00']]);

        $this->assertSame(['09:00', '09:20', '09:40'], $this->values(self::WEDNESDAY));

        $this->setShopSetting('slot_minutes', 15);

        /*
         * Fifteen-minute steps, and the day still ends where the offset says
         * — 10:00 less 20 minutes is 9:40, so 9:45 is past the last start.
         * The two settings are deliberately independent: the grid is how the
         * shop cuts, the offset is how long before the door it stops taking
         * people.
         */
        $this->assertSame(['09:00', '09:15', '09:30'], $this->values(self::WEDNESDAY));
    }

    /** And the appointment length with it: a 45-minute booking blocks more. */
    public function test_the_slot_length_changes_what_one_booking_blocks(): void
    {
        $this->seedShopHours([3 => ['09:00', '11:00']]);
        $this->setShopSetting('slot_minutes', 30);

        \App\Models\Booking::factory()->create([
            'date' => self::WEDNESDAY,
            'time' => '09:30',
            'status' => 'confirmed',
            'barber_id' => null,
        ]);

        $taken = collect($this->slots->getAvailableSlots(self::WEDNESDAY))
            ->where('disabled', true)
            ->pluck('value')
            ->all();

        $this->assertSame(['09:30'], $taken);
    }

    // ---------- last_slot_offset_minutes ----------

    public function test_the_last_slot_offset_moves_the_end_of_the_day(): void
    {
        $this->seedShopHours([3 => ['09:00', '10:00']]);

        // Default offset 20: the last start is 9:40.
        $before = $this->values(self::WEDNESDAY);
        $this->assertSame('09:40', end($before));

        $this->setShopSetting('last_slot_offset_minutes', 40);

        $values = $this->values(self::WEDNESDAY);

        $this->assertSame('09:20', end($values),
            'Raising the last-slot offset did not bring the day to a close earlier.');
    }

    // ---------- max_advance_days ----------

    public function test_the_horizon_closes_the_diary(): void
    {
        // Today is Monday 16 Nov. Two days out is inside any horizon.
        $this->assertNotSame([], $this->values('2026-11-18'));

        $this->setShopSetting('max_advance_days', 1);

        $this->assertSame([], $this->values('2026-11-18'),
            'A date past the horizon was still offered times.');
        $this->assertFalse($this->slots->isSlotValidAndAvailable('2026-11-18', '12:00'));

        // Tomorrow is still inside it.
        $this->assertNotSame([], $this->values('2026-11-17'));
    }

    // ---------- min_lead_minutes ----------

    public function test_the_lead_time_closes_the_next_hour(): void
    {
        // Mid-morning on a day the shop is open.
        $this->travelTo('2026-11-18 10:05:00');

        $this->assertContains('10:20', $this->values(self::WEDNESDAY));

        $this->setShopSetting('min_lead_minutes', 60);

        $values = $this->values(self::WEDNESDAY);

        $this->assertNotContains('10:20', $values, 'A slot inside the lead time was still offered.');
        $this->assertNotContains('11:00', $values);
        $this->assertContains('11:20', $values);
    }

    /** Zero lead is the old rule exactly: gone once it has started. */
    public function test_no_lead_time_is_the_old_behaviour(): void
    {
        $this->travelTo('2026-11-18 10:05:00');

        $values = $this->values(self::WEDNESDAY);

        $this->assertNotContains('10:00', $values);
        $this->assertContains('10:20', $values);
    }

    // ---------- online_booking_enabled ----------

    public function test_switching_booking_off_empties_every_day(): void
    {
        $this->setShopSetting('online_booking_enabled', false);

        $this->assertSame([], $this->values(self::WEDNESDAY));
        $this->assertSame([], $this->values('2026-11-17'));

        // And the server refuses it too, not just the list.
        $this->assertFalse($this->slots->isSlotValidAndAvailable(self::WEDNESDAY, '12:00'));
    }

    public function test_the_closed_message_is_never_empty(): void
    {
        $this->assertNotSame('', $this->shop->closedMessage());

        $this->setShopSetting('closed_message', '   ');

        $this->assertSame(ShopSettings::DEFAULTS['closed_message'], $this->shop->closedMessage());

        $this->setShopSetting('closed_message', 'Back Monday. Call (224) 669-8063.');

        $this->assertSame('Back Monday. Call (224) 669-8063.', $this->shop->closedMessage());
    }

    // ---------- closures ----------

    public function test_a_closure_empties_one_day_and_leaves_the_rest(): void
    {
        ShopClosure::create(['date' => self::WEDNESDAY, 'note' => 'Family wedding']);
        $this->forgetShopCaches();

        $this->assertSame([], $this->values(self::WEDNESDAY));
        $this->assertNotSame([], $this->values('2026-11-19'));

        $this->assertFalse($this->slots->isSlotValidAndAvailable(self::WEDNESDAY, '12:00'));
    }

    public function test_a_closure_carries_the_note_the_banner_shows(): void
    {
        ShopClosure::create(['date' => self::WEDNESDAY, 'note' => 'Family wedding']);
        $this->forgetShopCaches();

        $this->assertSame('Family wedding', $this->shop->closureFor(self::WEDNESDAY)?->note);
        $this->assertNull($this->shop->closureFor('2026-11-19'));
        $this->assertFalse($this->shop->isOpenOn(self::WEDNESDAY));
    }

    // ---------- out-of-range values ----------

    /**
     * The forms validate, but a row can also arrive from tinker or a botched
     * import. A stored value outside its bounds is ignored rather than obeyed
     * — a slot length of zero is an infinite loop, and a negative one is
     * worse.
     */
    public function test_a_value_outside_its_bounds_is_ignored(): void
    {
        foreach ([['slot_minutes', 0], ['slot_minutes', 10000], ['max_advance_days', -5]] as [$key, $value]) {
            $this->setShopSetting($key, $value);
        }

        $this->assertSame(ShopSettings::DEFAULTS['slot_minutes'], $this->shop->slotMinutes());
        $this->assertSame(ShopSettings::DEFAULTS['max_advance_days'], $this->shop->maxAdvanceDays());
    }

    // ---------- display ----------

    public function test_display_hours_collapse_identical_days(): void
    {
        $hours = $this->shop->displayHours();

        $this->assertSame('Monday – Friday', $hours[0]['days']);
        $this->assertSame('9:00 AM', $hours[0]['open']);
        $this->assertSame('7:00 PM', $hours[0]['close']);

        $this->assertSame('Saturday', $hours[1]['days']);
        $this->assertSame('7:30 PM', $hours[1]['close']);

        $this->assertSame('Sunday', $hours[2]['days']);
        $this->assertSame('4:00 PM', $hours[2]['close']);
    }

    public function test_display_hours_say_closed_rather_than_a_blank_range(): void
    {
        $this->seedShopHours([0 => null]);

        $sunday = collect($this->shop->displayHours())->firstWhere('days', 'Sunday');

        $this->assertTrue($sunday['closed']);
        $this->assertNull($sunday['open']);
    }

    /** The shop's own hours and the page's hours cannot drift: one source. */
    public function test_the_page_and_the_booking_form_read_the_same_hours(): void
    {
        $this->seedShopHours([3 => ['11:00', '15:00']]);

        $wednesday = collect($this->shop->displayHours())
            ->first(fn ($row) => str_contains($row['days'], 'Wednesday'));

        $this->assertSame('11:00 AM', $wednesday['open']);
        $this->assertSame('3:00 PM', $wednesday['close']);
        $this->assertSame('11:00', $this->values(self::WEDNESDAY)[0]);
    }
}
