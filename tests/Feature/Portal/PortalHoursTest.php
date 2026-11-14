<?php

namespace Tests\Feature\Portal;

use App\Models\Booking;
use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsOnBothPortals;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * A barber's own hours, in the portal.
 *
 * The screen matters less than the boundary around it. A barber writes their
 * own weekly hours and their own days off from a phone, and every one of
 * those requests carries an employee id — which is exactly the shape of the
 * bug where somebody marks a colleague off by editing a number in a form.
 * So most of this file is that id, posted to every route, in both mounts.
 */
class PortalHoursTest extends TestCase
{
    use RefreshDatabase;
    use RunsOnBothPortals;
    use SeedsShopHours;

    private Employee $boss;
    private Employee $omar;
    private Employee $ziad;

    /** A Wednesday, with the clock the day before. */
    private const WEDNESDAY = '2026-11-18';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 08:00:00');
        $this->seedLegacyShopHours(); // Mon–Sat 09:00–20:00

        $this->boss = Employee::factory()->published()->withPortal('2250000100')->manager()
            ->create(['name' => 'Ahmed Owner', 'sort_order' => 0]);

        $this->omar = Employee::factory()->published()->withPortal('2250000101')
            ->create(['name' => 'Omar Khalid', 'sort_order' => 1]);

        $this->ziad = Employee::factory()->published()->withPortal('2250000102')
            ->create(['name' => 'Ziad Nasser', 'sort_order' => 2]);
    }

    /** The whole week as "follows the shop", which is every barber's default. */
    private function follows(): array
    {
        $week = [];

        for ($day = 0; $day <= 6; $day++) {
            $week[$day] = ['mode' => 'follow', 'from' => '', 'to' => ''];
        }

        return $week;
    }

    // ---------- the screens exist, and are a barber's own ----------

    #[DataProvider('portals')]
    public function test_a_barber_can_open_their_own_hours(string $p): void
    {
        $this->actingAs($this->omar, 'employee')
            ->get(route($p.'hours'))
            ->assertOk()
            ->assertSee('My hours')
            ->assertSee('Days off')
            ->assertSee('Follows the shop');
    }

    #[DataProvider('portals')]
    public function test_profile_carries_the_same_editor(string $p): void
    {
        $body = $this->actingAs($this->omar, 'employee')
            ->get(route($p.'profile'))
            ->assertOk()
            ->getContent();

        // The same partial, so the same forms post to the same two routes.
        $this->assertStringContainsString(route($p.'hours.weekly'), $body);
        $this->assertStringContainsString(route($p.'hours.day'), $body);
        $this->assertStringContainsString('My hours', $body);
    }

    // ---------- the boundary ----------

    #[DataProvider('portals')]
    public function test_a_barber_cannot_open_a_colleagues_hours(string $p): void
    {
        $this->actingAs($this->omar, 'employee')
            ->get(route($p.'hours', ['employee' => $this->ziad->id]))
            ->assertForbidden();
    }

    #[DataProvider('portals')]
    public function test_a_barber_cannot_write_a_colleagues_week(string $p): void
    {
        $this->actingAs($this->omar, 'employee')
            ->post(route($p.'hours.weekly'), [
                'employee_id' => $this->ziad->id,
                'week' => $this->follows(),
            ])
            ->assertForbidden();

        $this->assertSame(0, EmployeeWeeklyHour::where('employee_id', $this->ziad->id)->count());
    }

    #[DataProvider('portals')]
    public function test_a_barber_cannot_mark_a_colleague_off(string $p): void
    {
        $this->actingAs($this->omar, 'employee')
            ->post(route($p.'hours.day'), [
                'employee_id' => $this->ziad->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ])
            ->assertForbidden();

        $this->assertSame(0, EmployeeDayOverride::where('employee_id', $this->ziad->id)->count());
    }

    /**
     * An id that does not exist is refused exactly as a colleague's is.
     *
     * Otherwise 403-versus-404 tells anyone who asks which employee numbers
     * are real, which is a question a barber's phone has no business
     * answering.
     */
    #[DataProvider('portals')]
    public function test_an_unknown_id_is_refused_the_same_way(string $p): void
    {
        $this->actingAs($this->omar, 'employee')
            ->post(route($p.'hours.day'), [
                'employee_id' => 999999,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ])
            ->assertForbidden();
    }

    #[DataProvider('portals')]
    public function test_a_manager_may_edit_anyone(string $p): void
    {
        $this->actingAs($this->boss, 'employee')
            ->get(route($p.'hours', ['employee' => $this->ziad->id]))
            ->assertOk()
            ->assertSee('Ziad');

        $this->actingAs($this->boss, 'employee')
            ->post(route($p.'hours.day'), [
                'employee_id' => $this->ziad->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ])
            ->assertRedirect();

        $override = EmployeeDayOverride::where('employee_id', $this->ziad->id)->firstOrFail();

        $this->assertSame(EmployeeDayOverride::STATUS_OFF, $override->status);
    }

    /** Posting your own id is the same thing as posting none. */
    #[DataProvider('portals')]
    public function test_a_barber_may_write_their_own_by_id(string $p): void
    {
        $this->actingAs($this->omar, 'employee')
            ->post(route($p.'hours.day'), [
                'employee_id' => $this->omar->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ])
            ->assertRedirect();

        $this->assertSame(1, EmployeeDayOverride::where('employee_id', $this->omar->id)->count());
    }

    // ---------- what a write records ----------

    public function test_every_write_records_who_made_it(): void
    {
        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.hours.day'), [
                'employee_id' => $this->omar->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
                'note' => 'Family',
            ]);

        $override = EmployeeDayOverride::where('employee_id', $this->omar->id)->firstOrFail();

        $this->assertSame(EmployeeDayOverride::BY_EMPLOYEE, $override->set_by_type);
        $this->assertSame($this->boss->id, (int) $override->set_by_id);
        $this->assertSame('Family', $override->note);

        // And the label a manager's screen shows names them.
        $this->assertStringContainsString('Ahmed Owner', $override->set_by_label);
        $this->assertStringContainsString('Set by', $override->set_by_label);
    }

    public function test_the_set_by_line_is_shown_to_the_barber(): void
    {
        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.hours.day'), [
                'employee_id' => $this->omar->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ]);

        // A barber who finds a Wednesday marked off that they did not mark
        // has to be able to see who did.
        $this->actingAs($this->omar, 'employee')
            ->get(route('portal.hours'))
            ->assertOk()
            ->assertSee('Set by Ahmed Owner', false);
    }

    // ---------- the weekly grid ----------

    public function test_a_custom_weekday_is_stored_and_a_follow_clears_it(): void
    {
        $week = $this->follows();
        $week[3] = ['mode' => 'custom', 'from' => '11:00', 'to' => '16:00'];

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $week])
            ->assertRedirect();

        $row = EmployeeWeeklyHour::where('employee_id', $this->omar->id)->firstOrFail();
        $this->assertSame(3, $row->weekday);
        $this->assertFalse((bool) $row->is_off);
        $this->assertSame('11:00', Carbon::parse($row->start_time)->format('H:i'));

        // Back to following the shop: the row goes away rather than becoming
        // a row that says "nothing special".
        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $this->follows()]);

        $this->assertSame(0, EmployeeWeeklyHour::where('employee_id', $this->omar->id)->count());
    }

    public function test_an_off_weekday_is_stored_as_off(): void
    {
        $week = $this->follows();
        $week[3] = ['mode' => 'off', 'from' => '', 'to' => ''];

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $week]);

        $row = EmployeeWeeklyHour::where('employee_id', $this->omar->id)->firstOrFail();

        $this->assertTrue((bool) $row->is_off);
        $this->assertNull($row->start_time);
    }

    public function test_a_custom_weekday_with_a_backwards_pair_is_refused(): void
    {
        $week = $this->follows();
        $week[3] = ['mode' => 'custom', 'from' => '16:00', 'to' => '11:00'];

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $week])
            ->assertSessionHasErrors('week.3.to');

        $this->assertSame(0, EmployeeWeeklyHour::where('employee_id', $this->omar->id)->count());
    }

    /**
     * The clamp, from the outside.
     *
     * A barber typing hours wider than the shop's does not get them. This is
     * the rule the whole precedence exists to protect, so it is asserted
     * through the HTTP form rather than only against the service.
     */
    public function test_a_barber_cannot_widen_the_shop_from_the_form(): void
    {
        $week = $this->follows();
        $week[3] = ['mode' => 'custom', 'from' => '06:00', 'to' => '23:00'];

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $week]);

        $this->travelTo(self::WEDNESDAY.' 07:00:00');

        $this->actingAs($this->omar, 'employee')
            ->get(route('portal.today'))
            ->assertOk()
            // The shop's own window, not the one they asked for.
            ->assertSee('9:00 AM – 8:00 PM', false)
            ->assertDontSee('6:00 AM');
    }

    // ---------- one date ----------

    public function test_a_day_can_be_marked_off_then_cleared(): void
    {
        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), [
                'date' => self::WEDNESDAY,
                'action' => 'off',
                'note' => 'Dentist',
            ]);

        $this->assertSame(1, EmployeeDayOverride::where('employee_id', $this->omar->id)->count());

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), [
                'date' => self::WEDNESDAY,
                'action' => 'clear',
            ]);

        $this->assertSame(0, EmployeeDayOverride::where('employee_id', $this->omar->id)->count(),
            'Clearing a day should remove the row, not store a third status.');
    }

    /**
     * The same day, written twice.
     *
     * Regression: this was an updateOrCreate keyed on a cast `date`, which
     * finds the existing row on MySQL and finds nothing on SQLite — so the
     * second write inserted a duplicate straight into the unique index. One
     * engine 500'd, the other would have quietly grown a second row for the
     * same day, and the roster would then depend on insertion order.
     */
    public function test_changing_the_same_day_twice_stays_one_row(): void
    {
        foreach (['Dentist', 'Flight'] as $note) {
            $this->actingAs($this->omar, 'employee')
                ->post(route('portal.hours.day'), [
                    'date' => self::WEDNESDAY,
                    'action' => 'off',
                    'note' => $note,
                ])
                ->assertRedirect();
        }

        $overrides = EmployeeDayOverride::where('employee_id', $this->omar->id)->get();

        $this->assertCount(1, $overrides);
        $this->assertSame('Flight', $overrides->first()->note);
    }

    public function test_a_day_can_be_switched_from_off_to_custom(): void
    {
        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), ['date' => self::WEDNESDAY, 'action' => 'off']);

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), [
                'date' => self::WEDNESDAY,
                'action' => 'custom',
                'start_time' => '12:00',
                'end_time' => '17:00',
            ])
            ->assertRedirect();

        $override = EmployeeDayOverride::where('employee_id', $this->omar->id)->firstOrFail();

        $this->assertSame(EmployeeDayOverride::STATUS_CUSTOM, $override->status);
        $this->assertSame('12:00', Carbon::parse($override->start_time)->format('H:i'));

        // And the old note is not left behind on a day that now means
        // something else.
        $this->assertNull($override->note);
    }

    public function test_a_custom_day_needs_both_times(): void
    {
        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), [
                'date' => self::WEDNESDAY,
                'action' => 'custom',
                'start_time' => '11:00',
            ])
            ->assertSessionHasErrors('start_time');

        $this->assertSame(0, EmployeeDayOverride::where('employee_id', $this->omar->id)->count());
    }

    public function test_marking_a_day_off_takes_them_off_the_slot_list(): void
    {
        // Alone on the roster, so capacity is only his.
        $this->boss->update(['public_profile' => false]);
        $this->ziad->update(['public_profile' => false]);

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), [
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ]);

        $slots = app(\App\Services\BookingSlotService::class);
        $offered = $slots->getAvailableSlots(self::WEDNESDAY);

        // The times are still listed — the strip greys them rather than
        // showing a blank day — but not one of them can be taken.
        $this->assertNotSame([], $offered);
        $this->assertSame(0, $slots->capacity(self::WEDNESDAY, '14:00'));

        $bookable = array_values(array_filter($offered, fn ($slot) => ! $slot['disabled']));

        $this->assertSame([], $bookable,
            'A day off should leave nothing bookable on that date.');
    }

    // ---------- the bookings it does not touch ----------

    /**
     * The promise this feature rests on: changing hours never moves a
     * booking. It only says which ones no longer fit.
     */
    public function test_a_day_off_warns_about_bookings_and_cancels_nothing(): void
    {
        $service = Service::create(['name' => 'Fade', 'price' => 30]);

        $booking = Booking::factory()->create([
            'barber_id' => $this->omar->id,
            'service_id' => $service->id,
            'date' => self::WEDNESDAY,
            'time' => '14:00:00',
            'name' => 'Nadia Customer',
            'status' => 'confirmed',
        ]);

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), [
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ]);

        $fresh = $booking->fresh();
        $this->assertSame('confirmed', $fresh->status, 'Changing hours must not cancel a booking.');
        $this->assertSame($this->omar->id, $fresh->barber_id, 'Changing hours must not unassign a booking.');

        $this->actingAs($this->omar, 'employee')
            ->get(route('portal.hours'))
            ->assertOk()
            ->assertSee('outside these hours')
            ->assertSee('Nadia')
            ->assertSee('2:00 PM');
    }

    public function test_a_booking_inside_the_new_hours_is_not_warned_about(): void
    {
        $service = Service::create(['name' => 'Fade', 'price' => 30]);

        Booking::factory()->create([
            'barber_id' => $this->omar->id,
            'service_id' => $service->id,
            'date' => self::WEDNESDAY,
            'time' => '10:00:00',
            'name' => 'Fits Fine',
            'status' => 'confirmed',
        ]);

        $week = $this->follows();
        $week[3] = ['mode' => 'custom', 'from' => '09:00', 'to' => '13:00'];

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $week]);

        $this->actingAs($this->omar, 'employee')
            ->get(route('portal.hours'))
            ->assertOk()
            ->assertDontSee('outside these hours');
    }
}
