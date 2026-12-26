<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Employee;
use App\Services\EmployeeEarningsService;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
            ->with(['items', 'employee', 'admin']);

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
            'employees' => Employee::orderBy('name')->get(['id', 'name']),
            'cashiers'  => Admin::orderBy('name')->get(['id', 'name', 'email']),
        ]);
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
