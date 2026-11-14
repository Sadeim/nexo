<?php

namespace Tests\Feature\Scheduling;

use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use App\Models\ShopClosure;
use App\Services\BookingSlotService;
use App\Services\EmployeeAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * The precedence, level by level.
 *
 * Six rules decide whether a barber can take a customer at 3pm, and five of
 * them can only ever take time away. The whole design rests on that: a barber
 * editing their own screen can narrow their day and can never widen the
 * shop's. These tests exist to make that claim checkable rather than
 * believable.
 *
 * The most important one is the last: with nothing set, every barber follows
 * the shop. Six barbers who never open the screen must behave exactly as they
 * did before any of this existed.
 */
class EmployeeAvailabilityTest extends TestCase
{
    use RefreshDatabase;
    use SeedsShopHours;

    /** A Wednesday, and the shop is open 9:00–7:00 on it. */
    private const WEDNESDAY = '2026-11-18';
    private const THURSDAY = '2026-11-19';

    private EmployeeAvailability $availability;

    protected function setUp(): void
    {
        parent::setUp();

        // Shop: 9:00–19:00 every weekday, 10:00–16:00 Sunday.
        $this->seedShopHours([
            0 => ['10:00', '16:00'],
            1 => ['09:00', '19:00'],
            2 => ['09:00', '19:00'],
            3 => ['09:00', '19:00'],
            4 => ['09:00', '19:00'],
            5 => ['09:00', '19:00'],
            6 => ['09:00', '19:30'],
        ]);

        $this->availability = app(EmployeeAvailability::class);

        $this->travelTo('2026-11-16 07:00:00');
    }

    private function barber(array $attributes = []): Employee
    {
        $barber = Employee::factory()->published()->create($attributes);

        $this->availability->flush();

        return $barber;
    }

    private function assertWindow(?array $expected, ?array $actual, string $message = ''): void
    {
        $this->assertSame($expected, $actual, $message);
    }

    private function minutes(string $time): int
    {
        [$h, $m] = explode(':', $time);

        return ((int) $h) * 60 + (int) $m;
    }

    // ---------- level 6: nothing set ----------

    /**
     * The default, and the only one that was true of anybody on the day this
     * shipped.
     */
    public function test_a_barber_with_nothing_set_follows_the_shop(): void
    {
        $barber = $this->barber();

        $this->assertWindow(
            [$this->minutes('09:00'), $this->minutes('19:00')],
            $this->availability->windowFor($barber, self::WEDNESDAY),
            'A barber with no hours of their own did not inherit the shop.'
        );

        $this->assertTrue($this->availability->isAvailable($barber, self::WEDNESDAY, '09:00'));
        $this->assertTrue($this->availability->isAvailable($barber, self::WEDNESDAY, '18:40'));
    }

    /** Their last start is the shop's: close, less the last-slot offset. */
    public function test_the_last_start_is_the_shop_close_less_the_offset(): void
    {
        $barber = $this->barber();

        $this->assertTrue($this->availability->isAvailable($barber, self::WEDNESDAY, '18:40'));
        $this->assertFalse(
            $this->availability->isAvailable($barber, self::WEDNESDAY, '19:00'),
            'A barber was offered a slot starting at the moment the shop closes.'
        );
    }

    // ---------- level 5: the weekly row ----------

    public function test_a_weekly_row_narrows_the_day(): void
    {
        $barber = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $barber->id,
            'weekday' => 3, // Wednesday
            'start_time' => '11:00',
            'end_time' => '17:00',
        ]);

        $this->availability->flush();

        $this->assertWindow(
            [$this->minutes('11:00'), $this->minutes('17:00')],
            $this->availability->windowFor($barber, self::WEDNESDAY)
        );

        $this->assertFalse($this->availability->isAvailable($barber, self::WEDNESDAY, '10:00'));
        $this->assertTrue($this->availability->isAvailable($barber, self::WEDNESDAY, '11:00'));
        $this->assertTrue($this->availability->isAvailable($barber, self::WEDNESDAY, '16:40'));
        $this->assertFalse($this->availability->isAvailable($barber, self::WEDNESDAY, '17:00'));
    }

    public function test_a_weekly_row_can_take_the_whole_day_off(): void
    {
        $barber = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $barber->id,
            'weekday' => 3,
            'is_off' => true,
        ]);

        $this->availability->flush();

        $this->assertNull($this->availability->windowFor($barber, self::WEDNESDAY));
        $this->assertFalse($this->availability->isAvailable($barber, self::WEDNESDAY, '12:00'));

        // And only that weekday.
        $this->assertNotNull($this->availability->windowFor($barber, self::THURSDAY));
    }

    // ---------- level 4: the day override ----------

    public function test_a_day_override_beats_the_weekly_row(): void
    {
        $barber = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $barber->id,
            'weekday' => 3,
            'start_time' => '09:00',
            'end_time' => '19:00',
        ]);

        EmployeeDayOverride::create([
            'employee_id' => $barber->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_CUSTOM,
            'start_time' => '14:00',
            'end_time' => '18:00',
            'note' => 'Dentist',
        ]);

        $this->availability->flush();

        $this->assertWindow(
            [$this->minutes('14:00'), $this->minutes('18:00')],
            $this->availability->windowFor($barber, self::WEDNESDAY),
            'The weekly row overruled the override for that single date.'
        );

        // The following Wednesday is untouched: an override is one date.
        $this->assertWindow(
            [$this->minutes('09:00'), $this->minutes('19:00')],
            $this->availability->windowFor($barber, '2026-11-25')
        );
    }

    public function test_an_off_override_beats_a_working_weekly_row(): void
    {
        $barber = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $barber->id,
            'weekday' => 3,
            'start_time' => '09:00',
            'end_time' => '19:00',
        ]);

        EmployeeDayOverride::create([
            'employee_id' => $barber->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $this->availability->flush();

        $this->assertNull($this->availability->windowFor($barber, self::WEDNESDAY));
    }

    /** And the other way: a working override on a weekly day off. */
    public function test_a_custom_override_brings_a_barber_in_on_their_day_off(): void
    {
        $barber = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $barber->id,
            'weekday' => 3,
            'is_off' => true,
        ]);

        EmployeeDayOverride::create([
            'employee_id' => $barber->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_CUSTOM,
            'start_time' => '12:00',
            'end_time' => '16:00',
        ]);

        $this->availability->flush();

        $this->assertWindow(
            [$this->minutes('12:00'), $this->minutes('16:00')],
            $this->availability->windowFor($barber, self::WEDNESDAY)
        );
    }

    // ---------- the clamp ----------

    /**
     * The load-bearing one.
     *
     * A barber owns their own screen. If what they typed there could widen
     * the shop's hours, the shop's hours would not be the shop's hours — and
     * a customer could be sold 8:00 AM on a morning the door is locked.
     */
    public function test_a_barber_cannot_open_the_shop_early_or_close_it_late(): void
    {
        $barber = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $barber->id,
            'weekday' => 3,
            'start_time' => '06:00',
            'end_time' => '23:00',
        ]);

        $this->availability->flush();

        $this->assertWindow(
            [$this->minutes('09:00'), $this->minutes('19:00')],
            $this->availability->windowFor($barber, self::WEDNESDAY),
            'A barber widened the shop by editing their own hours.'
        );

        $this->assertFalse($this->availability->isAvailable($barber, self::WEDNESDAY, '07:00'));
        $this->assertFalse($this->availability->isAvailable($barber, self::WEDNESDAY, '20:00'));
    }

    /** Clamped to nothing is simply not in. */
    public function test_a_window_entirely_outside_the_shop_is_not_a_window(): void
    {
        $barber = $this->barber();

        EmployeeDayOverride::create([
            'employee_id' => $barber->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_CUSTOM,
            'start_time' => '20:00',
            'end_time' => '22:00',
        ]);

        $this->availability->flush();

        $this->assertNull($this->availability->windowFor($barber, self::WEDNESDAY));
    }

    // ---------- levels 1–3: the shop, and being published ----------

    public function test_a_closure_takes_everyone_off_however_free_they_are(): void
    {
        $barber = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $barber->id,
            'weekday' => 3,
            'start_time' => '09:00',
            'end_time' => '19:00',
        ]);

        ShopClosure::create(['date' => self::WEDNESDAY, 'note' => 'Thanksgiving']);

        $this->forgetShopCaches();

        $this->assertNull($this->availability->windowFor($barber, self::WEDNESDAY));
        $this->assertTrue($this->availability->availableBarbersAt(self::WEDNESDAY, '12:00')->isEmpty());

        // The next day is normal again.
        $this->assertNotNull($this->availability->windowFor($barber, self::THURSDAY));
    }

    public function test_a_weekday_the_shop_does_not_open_takes_everyone_off(): void
    {
        $barber = $this->barber();

        $this->seedShopHours([3 => null]); // Wednesday closed

        $this->assertNull($this->availability->windowFor($barber, self::WEDNESDAY));
        $this->assertNotNull($this->availability->windowFor($barber, self::THURSDAY));
    }

    public function test_an_unpublished_or_inactive_barber_is_never_available(): void
    {
        $unpublished = Employee::factory()->create(['public_profile' => false, 'is_active' => true]);
        $inactive = Employee::factory()->create(['public_profile' => true, 'is_active' => false]);

        $this->availability->flush();

        foreach ([$unpublished, $inactive] as $barber) {
            $this->assertNull($this->availability->windowFor($barber, self::WEDNESDAY));
            $this->assertFalse($this->availability->isAvailable($barber, self::WEDNESDAY, '12:00'));
        }
    }

    // ---------- capacity ----------

    public function test_capacity_is_the_number_of_barbers_actually_in(): void
    {
        $slots = app(BookingSlotService::class);

        $in = $this->barber();
        $alsoIn = $this->barber();
        $off = $this->barber();

        EmployeeDayOverride::create([
            'employee_id' => $off->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $this->availability->flush();

        $this->assertSame(2, $slots->capacity(self::WEDNESDAY, '12:00'),
            'The barber who is off was still counted as a chair.');

        $this->assertEqualsCanonicalizing(
            [$in->id, $alsoIn->id],
            $this->availability->availableBarbersAt(self::WEDNESDAY, '12:00')->pluck('id')->all()
        );
    }

    /** Capacity moves through the day as people finish. */
    public function test_capacity_falls_when_a_barber_finishes_early(): void
    {
        $slots = app(BookingSlotService::class);

        $allDay = $this->barber();
        $mornings = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $mornings->id,
            'weekday' => 3,
            'start_time' => '09:00',
            'end_time' => '13:00',
        ]);

        $this->availability->flush();

        $this->assertSame(2, $slots->capacity(self::WEDNESDAY, '10:00'));
        $this->assertSame(1, $slots->capacity(self::WEDNESDAY, '14:00'));

        $this->assertSame(
            [$allDay->id],
            $this->availability->availableBarbersAt(self::WEDNESDAY, '14:00')->pluck('id')->all()
        );
    }

    /** Everyone off is a capacity of nothing, not a fallback to one. */
    public function test_a_day_everyone_is_off_has_no_capacity(): void
    {
        $slots = app(BookingSlotService::class);

        foreach ([$this->barber(), $this->barber()] as $barber) {
            EmployeeDayOverride::create([
                'employee_id' => $barber->id,
                'date' => self::WEDNESDAY,
                'status' => EmployeeDayOverride::STATUS_OFF,
            ]);
        }

        $this->availability->flush();

        $this->assertSame(0, $slots->capacity(self::WEDNESDAY, '12:00'));

        foreach ($slots->getAvailableSlots(self::WEDNESDAY) as $slot) {
            $this->assertTrue($slot['disabled'], "{$slot['value']} was offered on a day nobody is in.");
        }
    }

    /**
     * The one fallback, and it is about an empty table rather than an empty
     * roster: a shop with no barber profiles yet stays bookable.
     */
    public function test_a_shop_with_no_published_barbers_still_takes_bookings(): void
    {
        $slots = app(BookingSlotService::class);

        $this->assertSame(1, $slots->capacity(self::WEDNESDAY, '12:00'));
        $this->assertTrue($slots->isSlotValidAndAvailable(self::WEDNESDAY, '12:00'));
    }

    // ---------- what the public form sees ----------

    public function test_a_named_barber_who_is_off_cannot_be_booked(): void
    {
        $slots = app(BookingSlotService::class);

        $off = $this->barber();
        $this->barber(); // somebody else is in, so the shop is not full

        EmployeeDayOverride::create([
            'employee_id' => $off->id,
            'date' => self::WEDNESDAY,
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $this->availability->flush();

        $this->assertFalse(
            $slots->isSlotValidAndAvailable(self::WEDNESDAY, '12:00', $off->id),
            'A barber who is off was still bookable by name.'
        );

        $forOff = collect($slots->getAvailableSlots(self::WEDNESDAY, $off->id));

        $this->assertTrue($forOff->every(fn ($slot) => $slot['disabled']),
            'The slot list offered times for a barber who is not in.');
    }

    public function test_slots_stop_when_the_named_barber_goes_home(): void
    {
        $slots = app(BookingSlotService::class);

        $mornings = $this->barber();

        EmployeeWeeklyHour::create([
            'employee_id' => $mornings->id,
            'weekday' => 3,
            'start_time' => '09:00',
            'end_time' => '13:00',
        ]);

        $this->availability->flush();

        $list = collect($slots->getAvailableSlots(self::WEDNESDAY, $mornings->id))->keyBy('value');

        $this->assertFalse($list['12:40']['disabled']);
        $this->assertTrue($list['13:00']['disabled'], 'A slot was offered after the barber had gone.');
    }
}
