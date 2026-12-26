<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Employee;
use App\Models\PosOrder;
use App\Models\PosOrderAudit;
use App\Services\EmployeeEarningsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * One page showing every field of every POS sale — the full ledger, as
 * opposed to the trimmed "POS Orders" list.
 *
 * Scope is `pos_orders` (the tablet POS). The browser-based Web POS writes to
 * a separate `pos_transactions` table with a different shape and no employee
 * attribution, so mixing the two here would produce numbers that don't
 * reconcile; it keeps its own screen.
 *
 * Only SETTLED orders are listed. A card sale that is still awaiting_payment /
 * processing, or that ended failed / canceled, never moved money and must not
 * show up in any list or total.
 */
class TransactionsController extends Controller
{
    /** Rows per page. */
    private const PER_PAGE = 50;

    public function __construct(private readonly EmployeeEarningsService $earnings) {}

    public function index(Request $request)
    {
        [$from, $to] = $this->parseRange($request, defaultDays: 29);

        $query = $this->earnings->orders($from, $to)
            ->with(['items', 'employee', 'admin', 'audits.admin']);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        if ($request->filled('admin_id')) {
            $query->where('admin_id', $request->admin_id);
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }
        if ($request->filled('q')) {
            $term = trim($request->q);
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'LIKE', "%{$term}%")
                  ->orWhere('customer_email', 'LIKE', "%{$term}%")
                  ->orWhere('reference', 'LIKE', "%{$term}%")
                  ->orWhere('payment_intent_id', 'LIKE', "%{$term}%");
            });
        }

        // Totals cover the WHOLE filtered set, not just the visible page, and
        // come from the one money source (EmployeeEarningsService), so they
        // agree with Employee Payroll for the same range. "Total" is what came
        // in through the shop — with direct tips in the drawer, those too.
        $money = $this->earnings->totals($query);

        $totals = [
            'orders'      => $money['orders'],
            'subtotal'    => $money['subtotal'],
            'fees'        => $money['fees'],
            'tips'        => $money['service_tips'],
            'direct_tips' => $money['direct_tips'],
            'total'       => $money['total'],
        ];

        $orders = $query->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.transactions.index', [
            'orders'    => $orders,
            'totals'    => $totals,
            'directTipsInDrawer' => $this->earnings->directTipsInDrawer(),
            'from'      => $from,
            'to'        => $to,
            'employees' => $employees = Employee::orderBy('name')->get(['id', 'name']),
            // Audit rows hold employee ids; the row's "edited" hover names them.
            'employeeNames' => $employees->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name]),
            // Who a sale can be moved to.
            'activeEmployees' => Employee::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'cashiers'  => Admin::orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    /**
     * Move a sale to another employee — the one thing about a rung-up sale
     * the dashboard may change. The amount, tip, method and time stay as the
     * tablet recorded them.
     *
     * Commission, tips and balances follow on their own: every report reads
     * employee_id live through EmployeeEarningsService. The change is written
     * to pos_order_audits — who, from whom, to whom, when — and shown on the
     * row and on the order's page. A moved sale no longer counts towards the
     * tablet's duplicate-order lock for anyone (PosOrderLock).
     */
    public function updateEmployee(Request $request, int $id)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('is_active', true)],
        ], [
            'employee_id.exists' => 'Choose an active employee.',
        ]);

        $order = PosOrder::findOrFail($id);
        $from = $order->employee_id !== null ? (int) $order->employee_id : null;
        $to = (int) $data['employee_id'];

        if ($from === $to) {
            return back()->with('success', 'Order #'.$order->order_number.' is already with that employee — nothing changed.');
        }

        DB::transaction(function () use ($order, $from, $to) {
            $order->forceFill(['employee_id' => $to])->save();

            PosOrderAudit::create([
                'order_id' => $order->id,
                'field' => PosOrderAudit::FIELD_EMPLOYEE,
                'old_value' => $from !== null ? (string) $from : null,
                'new_value' => (string) $to,
                'admin_id' => auth('admin')->id(),
            ]);
        });

        $names = Employee::whereIn('id', array_filter([$from, $to]))->pluck('name', 'id');

        return back()->with('success', 'Order #'.$order->order_number.' moved from '
            .($from !== null ? ($names[$from] ?? 'employee #'.$from) : 'nobody')
            .' to '.($names[$to] ?? 'employee #'.$to).'.');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function parseRange(Request $request, int $defaultDays = 0): array
    {
        $tz = config('app.timezone');

        $from = $request->filled('from')
            ? Carbon::parse($request->from, $tz)
            : Carbon::now($tz)->subDays($defaultDays);

        $to = $request->filled('to')
            ? Carbon::parse($request->to, $tz)
            : Carbon::now($tz);

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
