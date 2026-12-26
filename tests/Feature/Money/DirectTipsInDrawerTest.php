<?php

namespace Tests\Feature\Money;

use App\Models\Admin;
use App\Models\Employee;
use App\Models\EmployeePayment;
use App\Models\PosOrder;
use App\Models\Role;
use App\Services\EmployeeEarningsService;
use App\Services\ShopSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\RunsOnBothPortals;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

/**
 * Direct tips — a tip with no service, or cash on a card-paid service — and
 * the drawer.
 *
 * At Nexo they go in the drawer like any cash (direct_tips_in_drawer, on by
 * default): Cash In counts them, and the shop owes them to the barber with
 * the rest of their tips. Off, the barber pockets them on the spot — the
 * rule every report used before December 2026, which must still produce
 * exactly the old numbers.
 *
 * One day of tickets, chosen so every rule shows:
 *
 *   Omar (50%)   cash sale  $40 + $10 tip                       = $50.00
 *                card sale  $30 + $1.20 fee + $5 tip + $0.45     = $36.65
 *                cash direct tip                                 = $20.00
 *                card direct tip                                 = $8.00
 *                card sale still processing (never settled)      — nowhere
 *                paid $15
 *   Ziad (60%)   zelle sale $25                                  = $25.00
 *                cash sale  $35 + $5 tip                          = $40.00
 *                cash direct tip                                  = $6.00
 */
class DirectTipsInDrawerTest extends TestCase
{
    use RefreshDatabase;
    use RunsOnBothPortals;
    use SeedsAccessControl;

    private const DAY = '2026-12-22';

    private Employee $omar;

    private Employee $ziad;

    private Admin $front;

    private Admin $back;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo(self::DAY.' 12:00:00');

        $this->omar = Employee::factory()->published()->create(['name' => 'Omar Khalid', 'commission_rate' => 50, 'sort_order' => 1]);
        $this->ziad = Employee::factory()->published()->create(['name' => 'Ziad Nasser', 'commission_rate' => 60, 'sort_order' => 2]);
        $this->front = $this->admin('Front desk');
        $this->back = $this->admin('Back desk');

        $this->sale($this->omar, $this->front, 'cash', subtotal: 40, tip: 10);
        $this->sale($this->omar, $this->front, 'card', subtotal: 30, tip: 5, fee: 1.20, remainder: 0.45);
        $this->directTip($this->omar, $this->front, 'cash', 20);
        $this->directTip($this->omar, $this->front, 'card', 8);
        $this->sale($this->omar, $this->front, 'card', subtotal: 100, tip: 20, status: 'processing');

        $this->sale($this->ziad, $this->back, 'zelle', subtotal: 25, tip: 0);
        $this->sale($this->ziad, $this->back, 'cash', subtotal: 35, tip: 5);
        $this->directTip($this->ziad, $this->back, 'cash', 6);

        EmployeePayment::create(['employee_id' => $this->omar->id, 'amount' => 15, 'paid_at' => now()]);
    }

    // ---------- fixtures ----------

    private function admin(string $name): Admin
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Admin::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '', $name)).'_'.uniqid().'@nexo.local',
            'password' => Hash::make('Password123'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::where('name', 'admin')->where('guard_name', 'admin')->firstOrFail());

        return $admin;
    }

    private function sale(Employee $e, Admin $a, string $method, float $subtotal, float $tip, float $fee = 0, float $remainder = 0, string $status = 'completed'): PosOrder
    {
        return PosOrder::create([
            'order_number' => 'T-'.uniqid(),
            'employee_id' => $e->id,
            'admin_id' => $a->id,
            'subtotal' => $subtotal,
            'tip' => $tip,
            'card_fee' => $fee,
            'tip_remainder' => $remainder,
            'total' => round($subtotal + $fee + $tip + $remainder, 2),
            'payment_method' => $method,
            'is_tip_only' => false,
            'status' => $status,
        ]);
    }

    /** As PosApiController::storeTip writes one (which only ever writes cash). */
    private function directTip(Employee $e, Admin $a, string $method, float $amount): PosOrder
    {
        return PosOrder::create([
            'order_number' => 'TIP-'.uniqid(),
            'employee_id' => $e->id,
            'admin_id' => $a->id,
            'subtotal' => 0,
            'tip' => $amount,
            'card_fee' => 0,
            'tip_remainder' => 0,
            'total' => $amount,
            'payment_method' => $method,
            'is_tip_only' => true,
            'status' => 'completed',
        ]);
    }

    private function inDrawer(bool $on): void
    {
        app(ShopSettings::class)->save(['direct_tips_in_drawer' => $on]);
    }

    private function earnings(): EmployeeEarningsService
    {
        return app(EmployeeEarningsService::class);
    }

    private function day(): Carbon
    {
        return Carbon::parse(self::DAY, config('app.timezone'));
    }

    /** @return array<string, mixed> the row for one employee */
    private function payrollRow(Employee $employee): array
    {
        return $this->earnings()->payroll($this->day(), $this->day())['rows']
            ->firstWhere(fn ($row) => $row['employee']->id === $employee->id);
    }

    private function range(): array
    {
        return ['from' => self::DAY, 'to' => self::DAY];
    }

    // ---------- the setting ----------

    public function test_direct_tips_go_in_the_drawer_unless_the_shop_says_otherwise(): void
    {
        $this->assertTrue(app(ShopSettings::class)->directTipsInDrawer());

        $this->inDrawer(false);
        $this->assertFalse(app(ShopSettings::class)->directTipsInDrawer());
    }

    // ---------- cash in ----------

    public function test_cash_in_is_cash_services_plus_cash_tips_plus_cash_direct_tips(): void
    {
        $totals = $this->earnings()->payroll($this->day(), $this->day())['totals'];

        // (40 + 10) + (35 + 5) sales, + 20 + 6 direct.
        $this->assertSame(116.0, $totals['cash_in']);
        $this->assertSame(116.0, $totals['cash_total']);
        $this->assertSame(70.0, $this->payrollRow($this->omar)['cash_total']);
        $this->assertSame(30.0, $this->payrollRow($this->omar)['cash_tips'], 'incl. tip: the $10 service tip and the $20 direct tip');
    }

    public function test_with_the_setting_off_cash_in_is_the_sales_alone(): void
    {
        $this->inDrawer(false);

        $totals = $this->earnings()->payroll($this->day(), $this->day())['totals'];

        $this->assertSame(90.0, $totals['cash_in']);
        $this->assertSame(50.0, $this->payrollRow($this->omar)['cash_total']);
        $this->assertSame(10.0, $this->payrollRow($this->omar)['cash_tips']);
    }

    public function test_a_card_direct_tip_follows_the_card_path_exactly_as_a_card_tip_does(): void
    {
        $omar = $this->payrollRow($this->omar);

        // The $8 card direct tip: in Card in and its tips, never in Cash in.
        $this->assertSame(44.65, $omar['card_total']);
        $this->assertSame(13.0, $omar['card_tips']);
        $this->assertSame(70.0, $omar['cash_total']);

        // Off, it is pocketed like the cash ones: in no method column.
        $this->inDrawer(false);
        $this->assertSame(36.65, $this->payrollRow($this->omar)['card_total']);
    }

    public function test_an_order_that_never_settled_counts_nowhere(): void
    {
        $omar = $this->payrollRow($this->omar);

        $this->assertSame(2, $omar['orders']);
        $this->assertSame(70.0, $omar['subtotal']);
        $this->assertSame(43.0, $omar['tips']);
    }

    // ---------- earned and balance ----------

    public function test_earned_is_commission_plus_every_tip_whatever_the_setting(): void
    {
        foreach ([true, false] as $on) {
            $this->inDrawer($on);
            $omar = $this->payrollRow($this->omar);

            $this->assertSame(35.0, $omar['commission']);   // 50% of $70
            $this->assertSame(43.0, $omar['tips']);         // 10 + 5 service, 20 + 8 direct
            $this->assertSame(28.0, $omar['direct_tips']);
            $this->assertSame(78.0, $omar['earned']);
        }
    }

    public function test_in_the_drawer_the_balance_is_earned_minus_paid(): void
    {
        $this->assertSame(63.0, $this->payrollRow($this->omar)['balance']);   // 78 − 15
        $this->assertSame(47.0, $this->payrollRow($this->ziad)['balance']);   // 36 + 11 − 0
    }

    public function test_pocketed_the_balance_takes_the_direct_tips_off(): void
    {
        $this->inDrawer(false);

        $this->assertSame(35.0, $this->payrollRow($this->omar)['balance']);   // 78 − 28 − 15
        $this->assertSame(41.0, $this->payrollRow($this->ziad)['balance']);   // 47 − 6
    }

    /**
     * The mutation guard. With direct tips in the drawer, taking them off the
     * balance again — the old `− direct_tips` — must fail here: the barber
     * would be shorted by exactly their direct tips.
     */
    public function test_subtracting_direct_tips_from_a_drawer_balance_is_caught(): void
    {
        foreach ([$this->omar, $this->ziad] as $employee) {
            $row = $this->payrollRow($employee);

            $this->assertGreaterThan(0, $row['direct_tips']);
            $this->assertSame(round($row['earned'] - $row['paid'], 2), $row['balance'],
                $employee->name.': a direct tip in the drawer is owed, not deducted');
            $this->assertNotSame(round($row['earned'] - $row['direct_tips'] - $row['paid'], 2), $row['balance']);
        }

        $service = $this->earnings();
        $this->assertSame(63.0, $service->balance(78.0, 28.0, 15.0, inDrawer: true));
        $this->assertSame(35.0, $service->balance(78.0, 28.0, 15.0, inDrawer: false));
    }

    // ---------- every report, one source ----------

    #[DataProvider('settings')]
    public function test_transactions_stats_match_the_payroll_totals_for_the_same_range(bool $on): void
    {
        $this->inDrawer($on);
        $owner = $this->admin('Owner');

        $transactions = $this->actingAs($owner, 'admin')
            ->get(route('admin.transactions.index', $this->range()))->assertOk()->viewData('totals');
        $payroll = $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.employees.index', $this->range()))->assertOk()->viewData('totals');

        $this->assertSame($payroll['subtotal'], $transactions['subtotal']);
        $this->assertSame($payroll['fees'], $transactions['fees']);
        $this->assertSame($payroll['direct_tips'], $transactions['direct_tips']);
        $this->assertSame($payroll['tips'], round($transactions['tips'] + $transactions['direct_tips'], 2));
        $this->assertSame(
            round($payroll['cash_total'] + $payroll['zelle_total'] + $payroll['card_total'], 2),
            $transactions['total']
        );
        $this->assertSame($on ? 185.65 : 151.65, $transactions['total']);
    }

    public function test_sales_and_cashiers_count_direct_tips_in_the_drawer_but_not_as_orders(): void
    {
        $owner = $this->admin('Owner');

        $sales = $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.sales', $this->range()))->assertOk()->viewData('totals');

        $this->assertSame(116.0, $sales['cash']);
        $this->assertSame(185.65, $sales['gross']);
        $this->assertSame(4, $sales['orders']);
        $this->assertSame(round(151.65 / 4, 2), $sales['avg_ticket'], 'a tip with no service is not a ticket');
        $this->assertSame(34.0, $sales['direct_tips']);

        $cashiers = $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.cashiers', $this->range()))->assertOk()->viewData('totals');

        $this->assertSame(116.0, $cashiers['cash']);
        $this->assertSame(185.65, $cashiers['gross']);
        $this->assertSame(4, $cashiers['orders']);
    }

    // ---------- parity: off is exactly the old behaviour ----------

    public function test_with_the_setting_off_every_report_shows_the_old_numbers(): void
    {
        $this->inDrawer(false);
        $owner = $this->admin('Owner');

        // Payroll, row by row.
        $payroll = $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.employees.index', $this->range()))->assertOk();
        $old = $this->oldPayroll();

        foreach ($payroll->viewData('rows') as $row) {
            $was = $old[$row['employee']->id];
            foreach (['subtotal', 'tips', 'direct_tips', 'cash_total', 'cash_tips', 'zelle_total', 'zelle_tips',
                'card_total', 'card_tips', 'commission', 'earned', 'paid', 'balance'] as $key) {
                $this->assertEqualsWithDelta($was[$key], $row[$key], 0.001, $row['employee']->name.': '.$key);
            }
            $this->assertSame($was['orders_count'], $row['orders']);
            $this->assertEqualsWithDelta($was['card_fees'], $row['fees'], 0.001);
        }

        // Transactions.
        $transactions = $this->actingAs($owner, 'admin')
            ->get(route('admin.transactions.index', $this->range()))->assertOk()->viewData('totals');
        foreach ($this->oldTransactionsTotals() as $key => $value) {
            $this->assertEqualsWithDelta($value, $transactions[$key], 0.001, 'transactions: '.$key);
        }

        // Sales.
        $sales = $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.sales', $this->range()))->assertOk()->viewData('totals');
        foreach ($this->oldSalesTotals() as $key => $value) {
            $this->assertEqualsWithDelta($value, $sales[$key], 0.001, 'sales: '.$key);
        }

        // Cashiers.
        $cashiers = $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.cashiers', $this->range()))->assertOk()->viewData('totals');
        foreach ($this->oldCashiersTotals() as $key => $value) {
            $this->assertEqualsWithDelta($value, $cashiers[$key], 0.001, 'cashiers: '.$key);
        }
    }

    /**
     * EmployeeReportController::index as it was before this change, verbatim
     * in its arithmetic — the reference the "off" setting must reproduce.
     *
     * @return array<int, array<string, float|int>>
     */
    private function oldPayroll(): array
    {
        $fromUtc = $this->day()->startOfDay()->utc();
        $toUtc = $this->day()->endOfDay()->utc();
        $rows = [];

        foreach (Employee::all() as $employee) {
            $orders = PosOrder::where('employee_id', $employee->id)->settled()
                ->whereBetween('created_at', [$fromUtc, $toUtc])->get();
            $sales = $orders->where('is_tip_only', false);
            $directTips = (float) $orders->where('is_tip_only', true)->sum('tip');
            $tipSum = (float) $orders->sum('tip');
            $commission = $employee->commissionOn((float) $sales->sum('subtotal'));
            $earned = round($commission + $tipSum, 2);
            $paid = (float) EmployeePayment::where('employee_id', $employee->id)
                ->whereBetween('paid_at', [$fromUtc, $toUtc])->sum('amount');

            $rows[$employee->id] = [
                'orders_count' => $sales->count(),
                'subtotal' => (float) $sales->sum('subtotal'),
                'card_fees' => (float) $sales->sum('card_fee') + (float) $sales->sum('tip_remainder'),
                'tips' => $tipSum,
                'direct_tips' => $directTips,
                'cash_total' => (float) $sales->where('payment_method', 'cash')->sum('total'),
                'cash_tips' => (float) $sales->where('payment_method', 'cash')->sum('tip'),
                'zelle_total' => (float) $sales->where('payment_method', 'zelle')->sum('total'),
                'zelle_tips' => (float) $sales->where('payment_method', 'zelle')->sum('tip'),
                'card_total' => (float) $sales->where('payment_method', 'card')->sum('total'),
                'card_tips' => (float) $sales->where('payment_method', 'card')->sum('tip'),
                'commission' => $commission,
                'earned' => $earned,
                'paid' => $paid,
                'balance' => round($earned - $directTips - $paid, 2),
            ];
        }

        return $rows;
    }

    /** TransactionsController's old stat cards. */
    private function oldTransactionsTotals(): array
    {
        $orders = PosOrder::completedIn($this->day(), $this->day())->get();
        $sales = $orders->where('is_tip_only', false);

        return [
            'orders' => $sales->count(),
            'subtotal' => (float) $sales->sum('subtotal'),
            'fees' => (float) $sales->sum('card_fee') + (float) $sales->sum('tip_remainder'),
            'tips' => (float) $sales->sum('tip'),
            'direct_tips' => (float) $orders->where('is_tip_only', true)->sum('tip'),
            'total' => (float) $sales->sum('total'),
        ];
    }

    /** ReportsController::sales's old totals. */
    private function oldSalesTotals(): array
    {
        $orders = PosOrder::completedIn($this->day(), $this->day())->where('is_tip_only', false)->get();

        return [
            'orders' => $orders->count(),
            'gross' => (float) $orders->sum('total'),
            'subtotal' => (float) $orders->sum('subtotal'),
            'card_fees' => (float) $orders->sum('card_fee') + (float) $orders->sum('tip_remainder'),
            'tips' => (float) $orders->sum('tip'),
            'cash' => (float) $orders->where('payment_method', 'cash')->sum('total'),
            'card' => (float) $orders->where('payment_method', 'card')->sum('total'),
            'zelle' => (float) $orders->where('payment_method', 'zelle')->sum('total'),
            'cash_count' => $orders->where('payment_method', 'cash')->count(),
            'card_count' => $orders->where('payment_method', 'card')->count(),
            'zelle_count' => $orders->where('payment_method', 'zelle')->count(),
            'avg_ticket' => round($orders->sum('total') / $orders->count(), 2),
        ];
    }

    /** ReportsController::cashiers's old totals. */
    private function oldCashiersTotals(): array
    {
        $orders = PosOrder::completedIn($this->day(), $this->day())->where('is_tip_only', false)->get();

        return [
            'orders' => $orders->count(),
            'gross' => (float) $orders->sum('total'),
            'cash' => (float) $orders->where('payment_method', 'cash')->sum('total'),
            'zelle' => (float) $orders->where('payment_method', 'zelle')->sum('total'),
            'card' => (float) $orders->where('payment_method', 'card')->sum('total'),
            'fees' => (float) $orders->sum('card_fee') + (float) $orders->sum('tip_remainder'),
            'tips' => (float) $orders->sum('tip'),
        ];
    }

    public static function settings(): array
    {
        return ['in the drawer' => [true], 'pocketed' => [false]];
    }

    // ---------- the screens ----------

    public function test_payroll_shows_direct_tips_as_owed_when_they_are_in_the_drawer(): void
    {
        $owner = $this->admin('Owner');

        $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.employees.index', $this->range()))
            ->assertOk()
            ->assertSee('Direct tips (no service, or cash on a card-paid service) go in the drawer', false)
            ->assertSee('$28.00', false)
            ->assertDontSee('−$28.00', false)
            ->assertSee('incl. tip $30.00', false)
            ->assertSee('$63.00', false);

        $this->inDrawer(false);

        $this->actingAs($owner, 'admin')
            ->get(route('admin.reports.employees.index', $this->range()))
            ->assertOk()
            ->assertSee('−$28.00', false)
            ->assertSee('$35.00', false);
    }

    public function test_transactions_label_a_direct_tip_as_a_cash_tip_with_no_service(): void
    {
        $owner = $this->admin('Owner');

        $this->actingAs($owner, 'admin')
            ->get(route('admin.transactions.index', $this->range()))
            ->assertOk()
            ->assertSee('cash tip, no service')
            ->assertSee('card tip, no service')
            ->assertDontSee('not through the drawer')
            ->assertDontSee('not in Total');

        $this->inDrawer(false);

        $this->actingAs($owner, 'admin')
            ->get(route('admin.transactions.index', $this->range()))
            ->assertOk()
            ->assertSee('handed to the employee, not through the drawer')
            ->assertSee('not in Total');
    }

    // ---------- where the shop changes it ----------

    public function test_the_dashboard_settings_screen_offers_it_and_saves_it_both_ways(): void
    {
        $owner = $this->admin('Owner');

        $this->actingAs($owner, 'admin')
            ->get(route('admin.booking_settings.index'))
            ->assertOk()
            ->assertSee('name="direct_tips_in_drawer"', false)
            ->assertSee('Direct tips go in the drawer');

        // A checkbox that is not ticked is not posted: that is "off".
        $this->actingAs($owner, 'admin')
            ->post(route('admin.booking_settings.update'), $this->settingsPayload())
            ->assertSessionHasNoErrors();
        $this->assertFalse(app(ShopSettings::class)->directTipsInDrawer());

        $this->actingAs($owner, 'admin')
            ->post(route('admin.booking_settings.update'), $this->settingsPayload(['direct_tips_in_drawer' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertTrue(app(ShopSettings::class)->directTipsInDrawer());
    }

    #[DataProvider('portals')]
    public function test_the_portal_managers_settings_offer_it_and_save_it_both_ways(string $p): void
    {
        $boss = Employee::factory()->published()->withPortal('2290000100')->manager()->create(['name' => 'Ahmed Owner']);

        $this->actingAs($boss, 'employee')
            ->get(route($p.'settings'))
            ->assertOk()
            ->assertSee('name="direct_tips_in_drawer"', false);

        $this->actingAs($boss, 'employee')
            ->post(route($p.'settings.save'), $this->settingsPayload())
            ->assertSessionHasNoErrors();
        $this->assertFalse(app(ShopSettings::class)->directTipsInDrawer());

        $this->actingAs($boss, 'employee')
            ->post(route($p.'settings.save'), $this->settingsPayload(['direct_tips_in_drawer' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertTrue(app(ShopSettings::class)->directTipsInDrawer());
    }

    private function settingsPayload(array $overrides = []): array
    {
        $week = [];
        for ($day = 0; $day <= 6; $day++) {
            $week[$day] = $day === 0 ? ['from' => '10:00', 'to' => '16:00'] : ['from' => '09:00', 'to' => '19:00'];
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
}
