<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeePayment;
use App\Services\EmployeeEarningsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Who do I owe how much" — per-employee report over a date range, plus the
 * ledger of payouts (record + list + delete).
 *
 * The numbers are EmployeeEarningsService's, the same source as Transactions,
 * the Sales overview and the Cashiers report: commission, tips, direct tips,
 * Cash In and the balance are defined there once. This controller only picks
 * the range.
 *
 * Only orders from the tablet POS count here (pos_orders). Web POS
 * (pos_transactions) is not attributed to an employee, so it isn't summed.
 */
class EmployeeReportController extends Controller
{
    public function __construct(private readonly EmployeeEarningsService $earnings) {}

    public function index(Request $request)
    {
        [$from, $to] = $this->parseRange($request);

        $payroll = $this->earnings->payroll($from, $to);

        return view('admin.reports.employees', [
            'rows' => $payroll['rows'],
            'totals' => $payroll['totals'],
            'directTipsInDrawer' => $payroll['direct_tips_in_drawer'],
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function pay(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'amount'      => 'required|numeric|min:0.01',
            'period_from' => 'nullable|date',
            'period_to'   => 'nullable|date|after_or_equal:period_from',
            'notes'       => 'nullable|string|max:1000',
        ]);

        EmployeePayment::create([
            'employee_id' => $data['employee_id'],
            'admin_id'    => Auth::guard('admin')->id(),
            'amount'      => $data['amount'],
            'period_from' => $data['period_from'] ?? null,
            'period_to'   => $data['period_to'] ?? null,
            'paid_at'     => now(),
            'notes'       => $data['notes'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Payment recorded.');
    }

    public function history($employeeId, Request $request)
    {
        $employee = Employee::findOrFail($employeeId);
        [$from, $to] = $this->parseRange($request, defaultDays: 90);

        $payments = EmployeePayment::with('admin')
            ->where('employee_id', $employee->id)
            ->whereBetween('paid_at', [
                $from->copy()->startOfDay()->utc(),
                $to->copy()->endOfDay()->utc(),
            ])
            ->orderBy('paid_at', 'desc')
            ->get();

        $total = (float) $payments->sum('amount');

        return view('admin.reports.employee_history', compact('employee', 'payments', 'from', 'to', 'total'));
    }

    public function destroyPayment($id)
    {
        $payment = EmployeePayment::findOrFail($id);
        $payment->delete();
        return redirect()->back()->with('success', 'Payment deleted.');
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
