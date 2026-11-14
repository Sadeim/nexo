<?php

namespace Tests\Feature\Portal;

use App\Models\Booking;
use App\Models\Employee;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsOnBothPortals;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * Handing an unassigned booking to a barber, from All Bookings.
 *
 * Two things make this more than a dropdown. It has to honour the roster —
 * offering a barber who is off is how a customer ends up in front of an empty
 * chair — and it has to record that the SHOP chose, not the customer, because
 * that is news to the barber who finds it on their day.
 */
class PortalAssignTest extends TestCase
{
    use RefreshDatabase;
    use RunsOnBothPortals;
    use SeedsShopHours;

    private Employee $boss;
    private Employee $omar;
    private Employee $ziad;
    private Service $service;

    private const WEDNESDAY = '2026-11-18';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 08:00:00');
        $this->seedLegacyShopHours();

        $this->boss = Employee::factory()->published()->withPortal('2270000100')->manager()
            ->create(['name' => 'Ahmed Owner', 'sort_order' => 0]);

        $this->omar = Employee::factory()->published()->withPortal('2270000101')
            ->create(['name' => 'Omar Khalid', 'sort_order' => 1]);

        $this->ziad = Employee::factory()->published()->withPortal('2270000102')
            ->create(['name' => 'Ziad Nasser', 'sort_order' => 2]);

        $this->service = Service::create(['name' => 'Fade', 'price' => 30]);
    }

    private function waiting(string $time = '14:00:00'): Booking
    {
        return Booking::factory()->create([
            'barber_id' => null,
            'service_id' => $this->service->id,
            'date' => self::WEDNESDAY,
            'time' => $time,
            'name' => 'Walkup Wendy',
            'status' => 'pending',
        ]);
    }

    // ---------- who may ----------

    #[DataProvider('portals')]
    public function test_a_manager_can_assign_an_unassigned_booking(string $p): void
    {
        $booking = $this->waiting();

        $this->actingAs($this->boss, 'employee')
            ->post(route($p.'bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $this->omar->id,
            ])
            ->assertRedirect();

        $fresh = $booking->fresh();

        $this->assertSame($this->omar->id, $fresh->barber_id);
        $this->assertSame(Booking::ASSIGNED_BY_MANAGER, $fresh->assigned_by);
        // The slot key is what stops the barber being double-booked, and it
        // is the observer's job, not the caller's.
        $this->assertSame(self::WEDNESDAY.'|14:00:00|'.$this->omar->id, $fresh->slot_key);
    }

    #[DataProvider('portals')]
    public function test_a_barber_cannot_assign_anything(string $p): void
    {
        $booking = $this->waiting();

        $this->actingAs($this->omar, 'employee')
            ->post(route($p.'bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $this->omar->id,
            ])
            ->assertForbidden();

        $this->assertNull($booking->fresh()->barber_id,
            'A barber must not be able to take an unassigned booking for themselves.');
    }

    // ---------- the roster is honoured ----------

    public function test_a_barber_who_is_off_that_day_is_refused(): void
    {
        $booking = $this->waiting();

        // Omar takes the Wednesday off.
        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.day'), ['date' => self::WEDNESDAY, 'action' => 'off']);

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $this->omar->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('portal_error');

        $this->assertNull($booking->fresh()->barber_id, 'A refused assignment must change nothing.');
    }

    public function test_a_barber_who_has_finished_for_the_day_is_refused(): void
    {
        $booking = $this->waiting('18:00:00');

        $week = [];
        for ($day = 0; $day <= 6; $day++) {
            $week[$day] = ['mode' => 'follow'];
        }
        $week[3] = ['mode' => 'custom', 'from' => '09:00', 'to' => '13:00'];

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $week]);

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $this->omar->id,
            ])
            ->assertSessionHas('portal_error');

        $this->assertNull($booking->fresh()->barber_id);
    }

    public function test_an_unpublished_employee_cannot_be_assigned(): void
    {
        $booking = $this->waiting();
        $hidden = Employee::factory()->create(['name' => 'Back Office']);

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $hidden->id,
            ])
            ->assertSessionHas('portal_error');

        $this->assertNull($booking->fresh()->barber_id);
    }

    public function test_a_barber_already_booked_at_that_time_is_refused(): void
    {
        Booking::factory()->create([
            'barber_id' => $this->omar->id,
            'service_id' => $this->service->id,
            'date' => self::WEDNESDAY,
            'time' => '14:00:00',
            'status' => 'confirmed',
        ]);

        $booking = $this->waiting();

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $this->omar->id,
            ])
            ->assertSessionHas('portal_error');

        $this->assertNull($booking->fresh()->barber_id);
    }

    // ---------- the screen only offers who is free ----------

    public function test_the_screen_offers_only_the_barbers_working_at_that_time(): void
    {
        $this->waiting('18:00:00');

        $week = [];
        for ($day = 0; $day <= 6; $day++) {
            $week[$day] = ['mode' => 'follow'];
        }
        $week[3] = ['mode' => 'custom', 'from' => '09:00', 'to' => '13:00'];

        $this->actingAs($this->omar, 'employee')
            ->post(route('portal.hours.weekly'), ['week' => $week]);

        $body = $this->actingAs($this->boss, 'employee')
            ->get(route('portal.team', ['date' => self::WEDNESDAY]))
            ->assertOk()
            ->getContent();

        // Ziad is in until eight and is offered; Omar finished at one.
        $this->assertStringContainsString('<option value="'.$this->ziad->id.'">', $body);
        $this->assertStringNotContainsString('<option value="'.$this->omar->id.'">', $body);
    }

    public function test_a_time_nobody_works_offers_nobody(): void
    {
        $this->waiting('14:00:00');

        foreach ([$this->boss, $this->omar, $this->ziad] as $barber) {
            $this->actingAs($barber, 'employee')
                ->post(route('portal.hours.day'), ['date' => self::WEDNESDAY, 'action' => 'off']);
        }

        $this->actingAs($this->boss, 'employee')
            ->get(route('portal.team', ['date' => self::WEDNESDAY]))
            ->assertOk()
            ->assertSee('Nobody is working at that time')
            ->assertDontSee('Assign to');
    }

    // ---------- who chose ----------

    /**
     * A booking created already naming a barber is the customer's choice,
     * which is the only way the public form produces one. Nothing in the
     * booking controller was changed to record this; the observer does it,
     * because it is a fact about the row.
     */
    public function test_a_booking_that_names_a_barber_on_creation_is_the_customers_choice(): void
    {
        $booking = Booking::factory()->create([
            'barber_id' => $this->omar->id,
            'service_id' => $this->service->id,
            'date' => self::WEDNESDAY,
            'time' => '10:00:00',
        ]);

        $this->assertSame(Booking::ASSIGNED_BY_CUSTOMER, $booking->fresh()->assigned_by);
        $this->assertFalse($booking->fresh()->assignedByManager());
    }

    public function test_an_any_barber_booking_records_no_author(): void
    {
        $this->assertNull($this->waiting()->fresh()->assigned_by);
    }

    public function test_unassigning_clears_the_author_too(): void
    {
        $booking = $this->waiting();

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $this->omar->id,
            ]);

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => '',
            ])
            ->assertRedirect();

        $fresh = $booking->fresh();

        $this->assertNull($fresh->barber_id);
        $this->assertNull($fresh->assigned_by, 'A booking with no barber has no author.');
        $this->assertNull($fresh->slot_key);
    }

    /** The badge the barber sees on their own screens. */
    #[DataProvider('portals')]
    public function test_the_barber_is_told_the_shop_chose(string $p): void
    {
        $booking = $this->waiting();

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.bookings.assign', ['booking' => $booking->id]), [
                'barber_id' => $this->omar->id,
            ]);

        $this->travelTo(self::WEDNESDAY.' 08:00:00');

        $this->actingAs($this->omar, 'employee')
            ->get(route($p.'today'))
            ->assertOk()
            ->assertSee('Assigned by manager');
    }

    #[DataProvider('portals')]
    public function test_a_booking_the_customer_chose_carries_no_badge(string $p): void
    {
        Booking::factory()->create([
            'barber_id' => $this->omar->id,
            'service_id' => $this->service->id,
            'date' => self::WEDNESDAY,
            'time' => '10:00:00',
            'name' => 'Chose Omar',
        ]);

        $this->travelTo(self::WEDNESDAY.' 08:00:00');

        $this->actingAs($this->omar, 'employee')
            ->get(route($p.'today'))
            ->assertOk()
            ->assertSee('Chose')
            ->assertDontSee('Assigned by manager');
    }
}
