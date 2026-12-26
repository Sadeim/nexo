<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingSetting;
use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use App\Models\Role;
use App\Models\Service;
use App\Models\ShopClosure;
use App\Services\BookingSlotService;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\SeedsAccessControl;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * Booking & Hours and Employees → Schedule, in the dashboard.
 *
 * THE TEST THAT MATTERS MOST IS THE LAST ONE. The dashboard and the portal
 * are two screens over one row, and the whole design of this feature rests on
 * them not drifting: same field definition, same validation, same writer,
 * same row. So the last test saves from one surface and reads it back on the
 * other, which is the only assertion that actually holds them together.
 */
class DashboardScheduleTest extends TestCase
{
    use RefreshDatabase;
    use SeedsAccessControl;
    use SeedsShopHours;

    private Employee $omar;
    private Employee $ziad;

    private const WEDNESDAY = '2026-11-18';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo('2026-11-17 08:00:00');
        $this->seedLegacyShopHours();

        $this->omar = Employee::factory()->published()->withPortal('2280000101')
            ->create(['name' => 'Omar Khalid', 'sort_order' => 1]);

        $this->ziad = Employee::factory()->published()->withPortal('2280000102')
            ->create(['name' => 'Ziad Nasser', 'sort_order' => 2]);
    }

    private function owner(): Admin
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Admin::create([
            'name' => 'Owner',
            'email' => 'owner_'.uniqid().'@nexo.local',
            'password' => Hash::make('Password123'),
            'status' => 1,
        ]);

        $admin->assignRole(Role::where('name', 'admin')->where('guard_name', 'admin')->firstOrFail());

        return $admin;
    }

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

    private function follows(): array
    {
        $week = [];

        for ($day = 0; $day <= 6; $day++) {
            $week[$day] = ['mode' => 'follow'];
        }

        return $week;
    }

    // ---------- Booking & Hours ----------

    public function test_the_booking_settings_screen_renders_every_field(): void
    {
        $response = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.booking_settings.index'))
            ->assertOk();

        // Every field in the shared definition has to appear, because that
        // array is the only place the two screens agree about what exists.
        foreach (\App\Support\ScheduleForm::settingFields() as $key => $field) {
            $response->assertSee('name="'.$key.'"', false);
            $response->assertSee($field['label']);
        }

        $response->assertSee('Opening hours')->assertSee('Holidays');
    }

    public function test_the_owner_can_save_the_booking_settings(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.booking_settings.update'), $this->payload(['slot_minutes' => 30]))
            ->assertRedirect();

        $this->assertSame(30, app(ShopSettings::class)->slotMinutes());

        $times = array_column(app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY), 'value');
        $this->assertContains('09:30', $times);
    }

    public function test_the_dashboard_enforces_the_same_bounds(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.booking_settings.update'), $this->payload(['slot_minutes' => 240]))
            ->assertSessionHasErrors('slot_minutes');

        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.booking_settings.update'), $this->payload([
                'week' => [3 => ['from' => '18:00', 'to' => '09:00']] + $this->payload()['week'],
            ]))
            ->assertSessionHasErrors('week.3.to');

        $this->assertSame(0, BookingSetting::count());
    }

    public function test_the_owner_can_add_and_remove_a_closed_day(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.booking_settings.closures.store'), [
                'date' => self::WEDNESDAY,
                'note' => 'Eid',
            ])
            ->assertRedirect();

        $this->assertSame([], app(BookingSlotService::class)->getAvailableSlots(self::WEDNESDAY));

        $closure = ShopClosure::firstOrFail();

        $this->actingAs($this->owner(), 'admin')
            ->delete(route('admin.booking_settings.closures.destroy', $closure->id))
            ->assertRedirect();

        $this->assertSame(0, ShopClosure::count());
    }

    // ---------- Employees → Schedule ----------

    public function test_the_grid_shows_every_published_barber_and_a_fortnight(): void
    {
        $response = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.schedule.index'))
            ->assertOk()
            ->assertSee('Omar Khalid')
            ->assertSee('Ziad Nasser')
            ->assertSee('Follows the shop every day')
            ->assertSee(route('admin.schedule.show', $this->omar->id), false);

        // Fourteen date columns, today first.
        $response->assertSee(now()->format('D'));
        $response->assertSee(now()->addDays(13)->format('j'));
    }

    public function test_an_unpublished_employee_is_not_on_the_grid(): void
    {
        $hidden = Employee::factory()->create(['name' => 'Back Office']);

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.schedule.index'))
            ->assertOk()
            ->assertDontSee('Back Office');

        // And has no schedule screen worth opening either way.
        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.schedule.show', $hidden->id))
            ->assertOk();
    }

    public function test_the_owner_can_set_a_barbers_weekly_hours(): void
    {
        $week = $this->follows();
        $week[3] = ['mode' => 'custom', 'from' => '11:00', 'to' => '16:00'];

        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.schedule.weekly'), [
                'employee_id' => $this->omar->id,
                'week' => $week,
            ])
            ->assertRedirect();

        $row = EmployeeWeeklyHour::where('employee_id', $this->omar->id)->firstOrFail();

        $this->assertSame(3, $row->weekday);
        $this->assertSame('11:00', \Carbon\Carbon::parse($row->start_time)->format('H:i'));
    }

    public function test_the_owner_can_mark_a_barber_off_and_it_is_stamped_admin(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.schedule.day'), [
                'employee_id' => $this->omar->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
                'note' => 'Hospital',
            ])
            ->assertRedirect();

        $override = EmployeeDayOverride::where('employee_id', $this->omar->id)->firstOrFail();

        $this->assertSame(EmployeeDayOverride::STATUS_OFF, $override->status);
        // The author is recorded on the right guard: an Admin is not an
        // Employee, and the two id spaces must never be confused.
        $this->assertSame(EmployeeDayOverride::BY_ADMIN, $override->set_by_type);
        $this->assertStringContainsString('Owner', $override->set_by_label);
    }

    public function test_a_day_the_owner_marked_off_is_named_on_the_barbers_own_screen(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.schedule.day'), [
                'employee_id' => $this->omar->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ]);

        $this->actingAs($this->omar, 'employee')
            ->get(route('portal.hours'))
            ->assertOk()
            ->assertSee('Set by Owner', false);
    }

    public function test_an_unknown_employee_id_is_a_404_not_a_write(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.schedule.day'), [
                'employee_id' => 999999,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ])
            ->assertNotFound();

        $this->assertSame(0, EmployeeDayOverride::count());
    }

    public function test_the_schedule_is_closed_to_anyone_without_the_dashboard(): void
    {
        // A cashier authenticates on the same guard and still cannot enter
        // the dashboard — EnsureAdminRole, which fronts every admin route.
        $cashier = Admin::create([
            'name' => 'Cashier',
            'email' => 'till_'.uniqid().'@nexo.local',
            'password' => Hash::make('Password123'),
            'status' => 1,
        ]);
        $cashier->assignRole(Role::where('name', 'cashier')->where('guard_name', 'admin')->firstOrFail());

        $this->actingAs($cashier, 'admin')
            ->get(route('admin.schedule.index'))
            ->assertForbidden();

        $this->actingAs($cashier, 'admin')
            ->post(route('admin.schedule.day'), [
                'employee_id' => $this->omar->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ])
            ->assertForbidden();

        $this->assertSame(0, EmployeeDayOverride::count());
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get(route('admin.booking_settings.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.schedule.index'))->assertRedirect(route('admin.login'));
    }

    // ---------- the bookings table ----------

    public function test_the_bookings_table_says_who_chose_the_barber(): void
    {
        $service = Service::create(['name' => 'Fade', 'price' => 30]);

        // The customer asked for Omar.
        Booking::factory()->create([
            'barber_id' => $this->omar->id,
            'service_id' => $service->id,
            'date' => self::WEDNESDAY,
            'time' => '10:00:00',
            'name' => 'Asked For Omar',
        ]);

        // Nobody asked for anybody.
        $walkup = Booking::factory()->create([
            'barber_id' => null,
            'service_id' => $service->id,
            'date' => self::WEDNESDAY,
            'time' => '11:00:00',
            'name' => 'Walkup Wendy',
        ]);

        // ...and then the shop gave it to Ziad.
        $this->actingAs($this->owner(), 'admin')
            ->postJson(route('admin.bookings.assign_barber', $walkup->id), ['barber_id' => $this->ziad->id])
            ->assertOk();

        $rows = $this->actingAs($this->owner(), 'admin')
            ->getJson(route('admin.bookings.datatable').'?draw=1&start=0&length=10')
            ->assertOk()
            ->json('data');

        $byName = collect($rows)->keyBy('name');

        $this->assertSame('Customer', $byName['Asked For Omar']['assigned_by']);
        $this->assertSame('Shop', $byName['Walkup Wendy']['assigned_by']);
    }

    /**
     * The dashboard assign path honours the roster too.
     *
     * It could previously seat a customer on somebody's day off: it checked
     * only that the barber was published and not already booked. Both screens
     * now go through ScheduleWriter, so both ask the same question.
     */
    public function test_the_dashboard_cannot_assign_a_barber_who_is_off(): void
    {
        $service = Service::create(['name' => 'Fade', 'price' => 30]);

        $booking = Booking::factory()->create([
            'barber_id' => null,
            'service_id' => $service->id,
            'date' => self::WEDNESDAY,
            'time' => '10:00:00',
        ]);

        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.schedule.day'), [
                'employee_id' => $this->omar->id,
                'date' => self::WEDNESDAY,
                'action' => 'off',
            ]);

        $this->actingAs($this->owner(), 'admin')
            ->postJson(route('admin.bookings.assign_barber', $booking->id), ['barber_id' => $this->omar->id])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Omar is not working at that time.']);

        $this->assertNull($booking->fresh()->barber_id);
    }

    // ---------- one row, two screens ----------

    /**
     * Saved in the dashboard, read in the portal, and back again.
     *
     * This is the assertion the whole "one form definition" design exists to
     * make true. If the two surfaces ever grow their own tables, their own
     * casts or their own defaults, this is the test that fails.
     */
    public function test_the_dashboard_and_the_portal_write_the_same_row(): void
    {
        $boss = Employee::factory()->published()->withPortal('2280000100')->manager()
            ->create(['name' => 'Ahmed Owner']);

        // The owner, at a desk.
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.booking_settings.update'), $this->payload([
                'slot_minutes' => 25,
                'max_advance_days' => 7,
            ]))
            ->assertRedirect();

        // The same owner, later, on his phone — reading what he saved.
        $this->actingAs($boss, 'employee')
            ->get(route('portal.settings'))
            ->assertOk()
            ->assertSee('value="25"', false)
            ->assertSee('value="7"', false);

        // And writing from there lands in the same place.
        $this->actingAs($boss, 'employee')
            ->post(route('portal.settings.save'), $this->payload(['slot_minutes' => 15]))
            ->assertRedirect();

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.booking_settings.index'))
            ->assertOk()
            ->assertSee('value="15"', false);

        $this->assertSame(1, BookingSetting::where('key', 'slot_minutes')->count(),
            'Two screens must write one row, not one each.');
    }

    public function test_a_barbers_hours_set_in_the_dashboard_show_in_the_portal(): void
    {
        $week = $this->follows();
        $week[3] = ['mode' => 'custom', 'from' => '12:00', 'to' => '17:00'];

        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.schedule.weekly'), [
                'employee_id' => $this->omar->id,
                'week' => $week,
            ]);

        $this->travelTo(self::WEDNESDAY.' 08:00:00');

        $this->actingAs($this->omar, 'employee')
            ->get(route('portal.today'))
            ->assertOk()
            ->assertSee('12:00 PM – 5:00 PM', false);
    }
}
