<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Employee;
use App\Models\PosOrder;
use App\Models\PosOrderAudit;
use App\Models\Role;
use App\Services\EmployeeEarningsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

/**
 * Moving a sale to another employee from Transactions.
 *
 * The one edit the dashboard allows on a rung-up sale. Nothing else about it
 * changes, the money follows the employee on its own (EmployeeEarningsService
 * reads employee_id live), and every move is written to pos_order_audits.
 */
class ReassignTransactionTest extends TestCase
{
    use RefreshDatabase;
    use SeedsAccessControl;

    private const DAY = '2026-12-22';

    private Admin $owner;

    private Employee $ali;

    private Employee $naaz;

    private PosOrder $sale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo(self::DAY.' 12:00:00');

        $this->owner = $this->account('admin', 'Super Admin');
        // Same rate, so the money that leaves one arrives with the other.
        $this->ali = Employee::factory()->published()->create(['name' => 'ALI', 'commission_rate' => 50]);
        $this->naaz = Employee::factory()->published()->create(['name' => 'NAAZ', 'commission_rate' => 50]);

        $this->sale = PosOrder::create([
            'order_number' => 'T-1001',
            'employee_id' => $this->ali->id,
            'admin_id' => $this->owner->id,
            'subtotal' => 40,
            'tip' => 10,
            'card_fee' => 0,
            'tip_remainder' => 0,
            'total' => 50,
            'payment_method' => 'cash',
            'is_tip_only' => false,
            'status' => 'completed',
        ]);
    }

    private function account(string $role, string $name): Admin
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Admin::create([
            'name' => $name,
            'email' => $role.'_'.uniqid().'@nexo.local',
            'password' => Hash::make('Password123'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::where('name', $role)->where('guard_name', 'admin')->firstOrFail());

        return $admin;
    }

    private function balance(Employee $employee): float
    {
        $day = Carbon::parse(self::DAY, config('app.timezone'));

        return app(EmployeeEarningsService::class)->payroll($day, $day)['rows']
            ->firstWhere(fn ($row) => $row['employee']->id === $employee->id)['balance'];
    }

    private function move(?Admin $as, int $toEmployeeId)
    {
        return $this->actingAs($as ?? $this->owner, 'admin')
            ->from(route('admin.transactions.index'))
            ->put(route('admin.transactions.employee', $this->sale->id), ['employee_id' => $toEmployeeId]);
    }

    public function test_moving_a_sale_moves_its_money_from_one_balance_to_the_other(): void
    {
        $aliBefore = $this->balance($this->ali);    // 50% of $40 + $10 tip = $30
        $naazBefore = $this->balance($this->naaz);   // $0

        $this->move(null, $this->naaz->id)->assertRedirect(route('admin.transactions.index'))->assertSessionHas('success');

        $aliAfter = $this->balance($this->ali);
        $naazAfter = $this->balance($this->naaz);

        $this->assertSame(30.0, $aliBefore);
        $this->assertSame(0.0, $naazBefore);
        $this->assertSame(30.0, round($aliBefore - $aliAfter, 2), 'ALI drops by the sale');
        $this->assertSame(30.0, round($naazAfter - $naazBefore, 2), 'NAAZ rises by the same');

        // And back again: both ways.
        $this->move(null, $this->ali->id);
        $this->assertSame($aliBefore, $this->balance($this->ali));
        $this->assertSame($naazBefore, $this->balance($this->naaz));
    }

    public function test_only_the_employee_changes_and_the_move_is_audited(): void
    {
        $before = $this->sale->only(['subtotal', 'tip', 'total', 'payment_method', 'created_at', 'admin_id', 'status']);

        $this->move(null, $this->naaz->id);

        $sale = $this->sale->fresh();
        $this->assertSame($this->naaz->id, (int) $sale->employee_id);
        $this->assertEquals($before, $sale->only(array_keys($before)));

        $audit = PosOrderAudit::sole();
        $this->assertSame($this->sale->id, (int) $audit->order_id);
        $this->assertSame('employee_id', $audit->field);
        $this->assertSame((string) $this->ali->id, $audit->old_value);
        $this->assertSame((string) $this->naaz->id, $audit->new_value);
        $this->assertSame($this->owner->id, (int) $audit->admin_id);
        $this->assertNull($audit->reason);
        $this->assertNotNull($audit->created_at);
    }

    public function test_the_row_and_the_order_page_say_it_was_moved(): void
    {
        $this->move(null, $this->naaz->id);

        $this->actingAs($this->owner, 'admin')
            ->get(route('admin.transactions.index', ['from' => self::DAY, 'to' => self::DAY]))
            ->assertOk()
            ->assertSee('data-edited', false)
            ->assertSee('Was ALI → NAAZ · by Super Admin · 12/22 12:00 PM')
            ->assertSee('data-bs-target="#reassignModal"', false)
            ->assertSee(route('admin.transactions.employee', $this->sale->id), false);

        $this->actingAs($this->owner, 'admin')
            ->get(route('admin.pos_orders.show', $this->sale->id))
            ->assertOk()
            ->assertSee('History')
            ->assertSeeInOrder(['Employee changed from', 'ALI', 'NAAZ', 'Super Admin']);
    }

    public function test_a_cashier_cannot_move_a_sale(): void
    {
        $cashier = $this->account('cashier', 'Front desk');

        $this->move($cashier, $this->naaz->id)->assertForbidden();

        $this->assertSame($this->ali->id, (int) $this->sale->fresh()->employee_id);
        $this->assertSame(0, PosOrderAudit::count());
    }

    public function test_a_sale_cannot_go_to_an_inactive_employee(): void
    {
        $gone = Employee::factory()->create(['name' => 'Gone', 'is_active' => false]);

        $this->move(null, $gone->id)->assertSessionHasErrors('employee_id');

        $this->assertSame($this->ali->id, (int) $this->sale->fresh()->employee_id);
        $this->assertSame(0, PosOrderAudit::count());
    }

    public function test_choosing_the_same_employee_changes_and_records_nothing(): void
    {
        $this->move(null, $this->ali->id)->assertSessionHas('success');

        $this->assertSame(0, PosOrderAudit::count());
    }
}
