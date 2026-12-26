<?php

namespace Tests\Feature\Pos;

use App\Models\Admin;
use App\Models\Employee;
use App\Models\PosApiToken;
use App\Models\PosOrder;
use App\Models\PosOrderAudit;
use App\Models\Role;
use App\Services\NexoPos\Payment\PlutoPayClient;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

/**
 * The tablet's duplicate-order lock, through the real API.
 *
 * No second sale for the same barber within the shop's minutes (20 here)
 * unless the request carries the manager PIN. Per barber; direct tips exempt
 * both ways; sales an admin moved do not count; 0 minutes turns it off.
 */
class DuplicateOrderLockTest extends TestCase
{
    use RefreshDatabase;
    use SeedsAccessControl;

    private const PIN = '4321';

    private Admin $cashier;

    private string $token;

    private Employee $ali;

    private Employee $naaz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo('2026-12-22 12:00:00');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->cashier = Admin::create([
            'name' => 'Front desk', 'email' => 'front_'.uniqid().'@nexo.local',
            'password' => Hash::make('Password123'), 'status' => 1,
        ]);
        $this->cashier->assignRole(Role::where('name', 'cashier')->where('guard_name', 'admin')->firstOrFail());
        $this->token = PosApiToken::issue($this->cashier)->token;

        $this->ali = Employee::factory()->published()->create(['name' => 'ALI']);
        $this->naaz = Employee::factory()->published()->create(['name' => 'NAAZ']);

        app(ShopSettings::class)->save(['pos_override_pin' => Hash::make(self::PIN)]);
    }

    // ---------- helpers ----------

    private function sale(Employee $employee, array $extra = [], ?string $token = null)
    {
        return $this->withToken($token ?? $this->token)->postJson('/api/pos/v1/orders', array_merge([
            'employee_id' => $employee->id,
            'payment_method' => 'cash',
            'tip' => 5,
            'items' => [['name' => 'Haircut', 'price' => 35]],
        ], $extra));
    }

    private function tip(Employee $employee)
    {
        return $this->withToken($this->token)->postJson('/api/pos/v1/tips', [
            'employee_id' => $employee->id,
            'amount' => 10,
        ]);
    }

    private function cardStart(Employee $employee, array $extra = [])
    {
        return $this->withToken($this->token)->postJson('/api/pos/v1/card/start', array_merge([
            'employee_id' => $employee->id,
            'idempotency_key' => 'idem-'.uniqid(),
            'items' => [['name' => 'Haircut', 'price' => 35]],
        ], $extra));
    }

    private function fakeReader(): void
    {
        $this->mock(PlutoPayClient::class, function ($mock) {
            $mock->shouldReceive('createPayment')->andReturn([
                'payment_intent_id' => 'pi_'.uniqid(), 'provider_id' => 'prov_1', 'reference' => 'ref_1',
            ]);
            $mock->shouldReceive('processPayment')->andReturn([]);
        });
    }

    // ---------- the lock ----------

    public function test_a_second_sale_for_the_same_barber_inside_the_window_is_locked(): void
    {
        $first = $this->sale($this->ali)->assertCreated()->json('order');

        $this->travel(10)->minutes();

        $this->sale($this->ali)
            ->assertStatus(423)
            ->assertJson([
                'success' => false,
                'reason' => 'too_soon',
                'message' => 'ALI already rang up a sale 10 min ago. Try again in 10 min, or ask a manager to override.',
                'employee' => ['id' => $this->ali->id, 'name' => 'ALI'],
                'last_order_number' => $first['order_number'],
                'minutes_ago' => 10,
                'minutes_remaining' => 10,
                'lock_minutes' => 20,
            ])
            ->assertJsonPath('last_order_at', '2026-12-22T12:00:00-06:00');

        $this->assertSame(1, PosOrder::count(), 'nothing was created');
    }

    public function test_the_lock_ends_one_second_after_the_window(): void
    {
        $this->sale($this->ali)->assertCreated();

        $this->travel(20)->minutes();
        $this->sale($this->ali)->assertStatus(423)->assertJsonPath('minutes_remaining', 1);

        $this->travel(1)->seconds();
        $this->sale($this->ali)->assertCreated();
    }

    public function test_another_barber_is_never_held_up(): void
    {
        $this->sale($this->ali)->assertCreated();
        $this->sale($this->naaz)->assertCreated();
    }

    public function test_direct_tips_neither_start_the_lock_nor_are_stopped_by_it(): void
    {
        // A tip first: the sale right after it goes through.
        $this->tip($this->ali)->assertCreated();
        $this->sale($this->ali)->assertCreated();

        // A sale first: the tip right after it goes through.
        $this->tip($this->ali)->assertCreated();
        $this->assertSame(3, PosOrder::count());
    }

    public function test_a_card_sale_waiting_on_the_reader_holds_the_barber_but_a_failed_one_does_not(): void
    {
        $pending = PosOrder::create([
            'order_number' => 'C-1', 'employee_id' => $this->ali->id, 'admin_id' => $this->cashier->id,
            'subtotal' => 35, 'tip' => 0, 'card_fee' => 1.20, 'total' => 36.20,
            'payment_method' => 'card', 'status' => 'processing', 'idempotency_key' => 'idem-pending-1',
        ]);
        $this->sale($this->ali)->assertStatus(423);

        $pending->update(['status' => 'failed']);
        $this->sale($this->ali)->assertCreated();
    }

    public function test_the_card_path_is_locked_too_and_a_retry_of_the_same_card_sale_is_not(): void
    {
        $this->fakeReader();

        $this->cardStart($this->ali, ['idempotency_key' => 'idem-first-sale'])->assertOk();

        // The tablet retrying its own sale (same key) gets it back, unlocked.
        $this->cardStart($this->ali, ['idempotency_key' => 'idem-first-sale'])->assertOk();

        // A new card sale for the same barber is locked.
        $this->cardStart($this->ali)->assertStatus(423)->assertJsonPath('reason', 'too_soon');

        $this->assertSame(1, PosOrder::count());
    }

    public function test_a_sale_an_admin_moved_does_not_count_for_anyone(): void
    {
        $order = PosOrder::find($this->sale($this->ali)->assertCreated()->json('order.id'));

        $owner = Admin::create(['name' => 'Owner', 'email' => 'owner_'.uniqid().'@nexo.local', 'password' => Hash::make('x'), 'status' => 1]);
        $owner->assignRole(Role::where('name', 'admin')->where('guard_name', 'admin')->firstOrFail());
        $this->actingAs($owner, 'admin')
            ->put(route('admin.transactions.employee', $order->id), ['employee_id' => $this->naaz->id]);

        $this->sale($this->ali)->assertCreated();
        $this->sale($this->naaz)->assertCreated();
    }

    public function test_zero_minutes_turns_the_lock_off(): void
    {
        app(ShopSettings::class)->save(['pos_min_minutes_between_orders' => 0]);

        $this->sale($this->ali)->assertCreated();
        $this->sale($this->ali)->assertCreated();
    }

    // ---------- the manager PIN ----------

    public function test_the_right_pin_lets_the_sale_through_and_says_so(): void
    {
        $first = $this->sale($this->ali)->assertCreated()->json('order');

        $second = $this->sale($this->ali, ['override_pin' => self::PIN])->assertCreated()->json('order');

        $audit = PosOrderAudit::sole();
        $this->assertSame($second['id'], (int) $audit->order_id);
        $this->assertSame('override', $audit->field);
        $this->assertSame('duplicate_lock', $audit->new_value);
        $this->assertSame($first['order_number'], $audit->old_value);
        $this->assertNull($audit->admin_id);
        $this->assertSame('pin', $audit->reason);

        // The dashboard shows it on the row and on the order's page.
        $owner = Admin::create(['name' => 'Owner', 'email' => 'owner_'.uniqid().'@nexo.local', 'password' => Hash::make('x'), 'status' => 1]);
        $owner->assignRole(Role::where('name', 'admin')->where('guard_name', 'admin')->firstOrFail());

        $this->actingAs($owner, 'admin')
            ->get(route('admin.transactions.index', ['from' => '2026-12-22', 'to' => '2026-12-22']))
            ->assertOk()
            ->assertSee('data-override', false)
            ->assertSee('last sale #'.$first['order_number']);

        $this->actingAs($owner, 'admin')
            ->get(route('admin.pos_orders.show', $second['id']))
            ->assertOk()
            ->assertSee('Rung up inside the duplicate-order lock with the manager PIN')
            ->assertSee('Tablet · PIN');
    }

    public function test_the_right_pin_works_on_the_card_path_too(): void
    {
        $this->fakeReader();
        $this->sale($this->ali)->assertCreated();

        $this->cardStart($this->ali, ['override_pin' => self::PIN])->assertOk();

        $this->assertSame('override', PosOrderAudit::sole()->field);
    }

    public function test_a_pin_on_a_sale_that_was_not_locked_is_not_an_override(): void
    {
        $this->sale($this->ali, ['override_pin' => self::PIN])->assertCreated();

        $this->assertSame(0, PosOrderAudit::count());
    }

    public function test_a_wrong_pin_is_locked_again(): void
    {
        $this->sale($this->ali)->assertCreated();

        $this->sale($this->ali, ['override_pin' => '0000'])
            ->assertStatus(423)
            ->assertJson(['reason' => 'bad_pin', 'message' => 'Wrong manager PIN.']);

        $this->assertSame(1, PosOrder::count());
        $this->assertSame(0, PosOrderAudit::count());
    }

    public function test_five_wrong_pins_a_minute_and_that_tablet_has_to_wait(): void
    {
        $this->sale($this->ali)->assertCreated();

        for ($i = 0; $i < 5; $i++) {
            $this->sale($this->ali, ['override_pin' => '000'.$i])->assertStatus(423)->assertJsonPath('reason', 'bad_pin');
        }

        // Even the right PIN, now.
        $this->sale($this->ali, ['override_pin' => self::PIN])
            ->assertStatus(429)
            ->assertJsonPath('reason', 'too_many_attempts')
            ->assertHeader('Retry-After');

        // Another tablet is not held up by this one's guessing.
        $other = PosApiToken::issue($this->cashier, 'Second tablet')->token;
        $this->sale($this->ali, ['override_pin' => self::PIN], $other)->assertCreated();

        // And after the minute, this one can try again.
        $this->travel(61)->seconds();
        $this->sale($this->ali, ['override_pin' => self::PIN])->assertCreated();
    }

    public function test_with_no_pin_set_nothing_overrides_and_the_message_says_where_to_set_one(): void
    {
        app(ShopSettings::class)->save(['pos_override_pin' => '']);
        $this->sale($this->ali)->assertCreated();

        $this->sale($this->ali, ['override_pin' => self::PIN])
            ->assertStatus(423)
            ->assertJsonPath('reason', 'bad_pin')
            ->assertJsonPath('message', 'No manager PIN is set up yet. It is set in the dashboard under Booking & Hours.');
    }

    // ---------- the settings ----------

    public function test_the_pin_is_stored_hashed_never_shown_kept_when_blank_and_removable(): void
    {
        $owner = Admin::create(['name' => 'Owner', 'email' => 'owner_'.uniqid().'@nexo.local', 'password' => Hash::make('x'), 'status' => 1]);
        $owner->assignRole(Role::where('name', 'admin')->where('guard_name', 'admin')->firstOrFail());
        $shop = app(ShopSettings::class);

        $post = fn (array $extra) => $this->actingAs($owner, 'admin')
            ->post(route('admin.booking_settings.update'), array_merge($this->settingsPayload(), $extra));

        $post(['pos_override_pin' => '987654', 'pos_min_minutes_between_orders' => 15])->assertSessionHasNoErrors();

        $stored = \App\Models\BookingSetting::where('key', 'pos_override_pin')->value('value');
        $this->assertNotSame('987654', $stored);
        $this->assertTrue(Hash::check('987654', $stored));
        $this->assertSame(15, $shop->posMinMinutesBetweenOrders());

        // Never on the page: not the digits, not the hash.
        $page = $this->actingAs($owner, 'admin')->get(route('admin.booking_settings.index'))->assertOk();
        $page->assertSee('name="pos_override_pin"', false)
            ->assertSee('A PIN is set')
            ->assertDontSee('987654')
            ->assertDontSee($stored, false);

        // Blank keeps it.
        $post([])->assertSessionHasNoErrors();
        $this->assertTrue($shop->posOverridePinMatches('987654'));

        // Not digits, or too short: refused.
        $post(['pos_override_pin' => '12'])->assertSessionHasErrors('pos_override_pin');
        $post(['pos_override_pin' => 'abcd'])->assertSessionHasErrors('pos_override_pin');

        // Removed.
        $post(['pos_override_pin_clear' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse($shop->hasPosOverridePin());
    }

    public function test_the_portal_managers_settings_carry_both_fields(): void
    {
        $boss = Employee::factory()->published()->withPortal('2290000200')->manager()->create(['name' => 'Ahmed Owner']);

        $this->actingAs($boss, 'employee')
            ->get(route('portal.settings'))
            ->assertOk()
            ->assertSee('name="pos_min_minutes_between_orders"', false)
            ->assertSee('name="pos_override_pin"', false)
            ->assertDontSee(\App\Models\BookingSetting::where('key', 'pos_override_pin')->value('value'), false);

        $this->actingAs($boss, 'employee')
            ->post(route('portal.settings.save'), array_merge($this->settingsPayload(), ['pos_override_pin' => '2468']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(app(ShopSettings::class)->posOverridePinMatches('2468'));
    }

    private function settingsPayload(): array
    {
        $week = [];
        for ($day = 0; $day <= 6; $day++) {
            $week[$day] = $day === 0 ? ['from' => '10:00', 'to' => '16:00'] : ['from' => '09:00', 'to' => '19:00'];
        }

        return [
            'slot_minutes' => 20, 'last_slot_offset_minutes' => 20, 'max_advance_days' => 14,
            'min_lead_minutes' => 0, 'pos_min_minutes_between_orders' => 20,
            'online_booking_enabled' => '1', 'direct_tips_in_drawer' => '1',
            'closed_message' => 'Call the shop.', 'week' => $week,
        ];
    }
}
