<?php

namespace Tests\Feature\Portal;

use App\Models\Booking;
use App\Models\BookingSetting;
use App\Models\Employee;
use App\Models\Service;
use App\Models\ShopClosure;
use App\Services\BookingSlotService;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsOnBothPortals;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * The shop's own settings, edited from the portal.
 *
 * Two things are being tested at once, and the second is the point. The first
 * is that a manager can change the shop's hours and rules from a phone. The
 * second is that changing them is VISIBLE AT THE OTHER END — the booking form
 * offers different times a moment later — because a settings screen that
 * writes rows nothing reads is worse than no settings screen at all.
 */
class PortalSettingsTest extends TestCase
{
    use RefreshDatabase;
    use RunsOnBothPortals;
    use SeedsShopHours;

    private Employee $boss;
    private Employee $omar;

    private const WEDNESDAY = '2026-11-18';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 08:00:00');
        $this->seedLegacyShopHours();

        $this->boss = Employee::factory()->published()->withPortal('2260000100')->manager()
            ->create(['name' => 'Ahmed Owner']);

        $this->omar = Employee::factory()->published()->withPortal('2260000101')
            ->create(['name' => 'Omar Khalid']);
    }

    /**
     * A complete, valid settings post — the whole form, because that is what
     * a browser sends. Overrides are merged in on top.
     */
    private function payload(array $overrides = []): array
    {
        $week = [];

        for ($day = 0; $day <= 6; $day++) {
            $week[$day] = $day === 0
                ? ['from' => '10:00', 'to' => '17:00']
                : ['from' => '09:00', 'to' => '20:00'];
        }

        return array_merge([
            'slot_minutes' => 20,
            'last_slot_offset_minutes' => 20,
            'max_advance_days' => 14,
            'min_lead_minutes' => 0,
            'pos_min_minutes_between_orders' => 20,
            'online_booking_enabled' => '1',
            'closed_message' => 'Call the shop.',
            'week' => $week,
        ], $overrides);
    }

    // ---------- who may ----------

    #[DataProvider('portals')]
    public function test_a_manager_can_open_the_settings_screen(string $p): void
    {
        $this->actingAs($this->boss, 'employee')
            ->get(route($p.'settings'))
            ->assertOk()
            ->assertSee('Opening hours')
            ->assertSee('Booking rules')
            ->assertSee('Appointment length');
    }

    #[DataProvider('portals')]
    public function test_a_barber_cannot_open_or_save_the_shop_settings(string $p): void
    {
        $this->actingAs($this->omar, 'employee')
            ->get(route($p.'settings'))
            ->assertForbidden();

        $this->actingAs($this->omar, 'employee')
            ->post(route($p.'settings.save'), $this->payload(['slot_minutes' => 45]))
            ->assertForbidden();

        $this->assertSame(20, app(ShopSettings::class)->slotMinutes(),
            'A barber must not be able to change the shop by posting to it.');
    }

    #[DataProvider('portals')]
    public function test_a_barber_cannot_add_or_remove_a_closure(string $p): void
    {
        $closure = ShopClosure::create(['date' => self::WEDNESDAY, 'note' => 'Eid']);

        $this->actingAs($this->omar, 'employee')
            ->post(route($p.'closures.store'), ['date' => '2026-11-19'])
            ->assertForbidden();

        $this->actingAs($this->omar, 'employee')
            ->delete(route($p.'closures.destroy', ['closure' => $closure->id]))
            ->assertForbidden();

        $this->assertSame(1, ShopClosure::count());
    }

    // ---------- saving changes what the booking form offers ----------

    #[DataProvider('portals')]
    public function test_the_appointment_length_changes_the_grid(string $p): void
    {
        $this->actingAs($this->boss, 'employee')
            ->post(route($p.'settings.save'), $this->payload(['slot_minutes' => 30]))
            ->assertRedirect();

        $times = array_column(app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY), 'value');

        $this->assertContains('09:30', $times);
        $this->assertNotContains('09:20', $times, 'A 30-minute grid should not offer 9:20.');
    }

    public function test_the_last_slot_offset_moves_the_final_appointment(): void
    {
        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['last_slot_offset_minutes' => 60]));

        $times = array_column(app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY), 'value');
        $last = end($times);

        // Closes at 8, an hour's offset: nothing starts after seven.
        $this->assertSame('19:00', $last);
    }

    public function test_shortening_a_weekday_shortens_that_day_only(): void
    {
        $week = $this->payload()['week'];
        $week[3] = ['from' => '09:00', 'to' => '13:00']; // Wednesday

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['week' => $week]));

        $slots = app(BookingSlotService::class);

        $wednesday = array_column($slots->getAvailableSlots(self::WEDNESDAY), 'value');
        $thursday = array_column($slots->getAvailableSlots('2026-11-19'), 'value');

        $this->assertSame('12:40', end($wednesday));
        $this->assertSame('19:40', end($thursday));
    }

    public function test_closing_a_weekday_empties_it(): void
    {
        $week = $this->payload()['week'];
        $week[3] = ['closed' => '1'];

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['week' => $week]));

        $this->assertSame([], app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY));
    }

    public function test_the_horizon_refuses_a_date_beyond_it(): void
    {
        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['max_advance_days' => 2]));

        $slots = app(BookingSlotService::class);

        $this->assertNotSame([], $slots->getAvailableSlots('2026-11-19'));
        $this->assertSame([], $slots->getAvailableSlots('2026-11-30'));
    }

    public function test_turning_online_booking_off_is_a_box_left_unticked(): void
    {
        // A browser omits an unticked checkbox entirely, so the absence of
        // the field is the "off" — not a false it never sends.
        $payload = $this->payload();
        unset($payload['online_booking_enabled']);

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $payload);

        $this->assertFalse(app(ShopSettings::class)->onlineBookingEnabled());
        $this->assertSame([], app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY));
    }

    // ---------- holidays ----------

    #[DataProvider('portals')]
    public function test_a_manager_can_add_and_remove_a_closed_day(string $p): void
    {
        $this->actingAs($this->boss, 'employee')
            ->post(route($p.'closures.store'), ['date' => self::WEDNESDAY, 'note' => 'Eid'])
            ->assertRedirect();

        $this->assertSame([], app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY),
            'A closed day should take every slot off the form.');

        $closure = ShopClosure::firstOrFail();
        $this->assertSame('Eid', $closure->note);

        $this->actingAs($this->boss, 'employee')
            ->delete(route($p.'closures.destroy', ['closure' => $closure->id]))
            ->assertRedirect();

        $this->assertSame(0, ShopClosure::count());
        $this->assertNotSame([], app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY));
    }

    public function test_adding_the_same_closed_day_twice_edits_it(): void
    {
        foreach (['Eid', 'Eid al-Fitr'] as $note) {
            $this->actingAs($this->boss, 'employee')
                ->post(route('portal.settings.save'), $this->payload()); // unrelated save

            $this->actingAs($this->boss, 'employee')
                ->post(route('portal.closures.store'), ['date' => self::WEDNESDAY, 'note' => $note]);
        }

        $this->assertSame(1, ShopClosure::count(), 'The same date should be one row, not two.');
        $this->assertSame('Eid al-Fitr', ShopClosure::firstOrFail()->note);
    }

    // ---------- the form refuses nonsense ----------

    public function test_a_day_that_closes_before_it_opens_is_refused(): void
    {
        $week = $this->payload()['week'];
        $week[3] = ['from' => '18:00', 'to' => '09:00'];

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['week' => $week]))
            ->assertSessionHasErrors('week.3.to');

        $this->assertSame(0, BookingSetting::count(), 'A refused save must write nothing at all.');
    }

    public function test_an_out_of_range_dial_is_refused(): void
    {
        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['slot_minutes' => 240]))
            ->assertSessionHasErrors('slot_minutes');

        $this->assertSame(20, app(ShopSettings::class)->slotMinutes());
    }

    public function test_an_open_day_with_no_times_is_refused(): void
    {
        $week = $this->payload()['week'];
        $week[3] = ['from' => '', 'to' => ''];

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['week' => $week]))
            ->assertSessionHasErrors('week.3.from');
    }

    // ---------- the bookings it leaves alone ----------

    public function test_shortening_the_day_warns_about_bookings_and_moves_none(): void
    {
        $service = Service::create(['name' => 'Fade', 'price' => 30]);

        $booking = Booking::factory()->create([
            'barber_id' => $this->omar->id,
            'service_id' => $service->id,
            'date' => self::WEDNESDAY,
            'time' => '18:30:00',
            'name' => 'Late Larry',
            'status' => 'confirmed',
        ]);

        $week = $this->payload()['week'];
        $week[3] = ['from' => '09:00', 'to' => '13:00'];

        $this->actingAs($this->boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['week' => $week]));

        $fresh = $booking->fresh();
        $this->assertSame('confirmed', $fresh->status);
        $this->assertSame('18:30:00', (string) $fresh->time);

        $this->actingAs($this->boss, 'employee')
            ->get(route('portal.settings'))
            ->assertOk()
            ->assertSee('outside the hours below')
            ->assertSee('Late')
            ->assertSee('6:30 PM');
    }
}
