<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\PosOrderItem;
use App\Services\EmployeeEarningsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Aggregate reports for the Flutter POS. Scope is strictly `pos_orders`
 * (mobile app); the browser Web POS lives in a separate table and is not
 * mixed in here to keep numbers unambiguous.
 *
 * Sales and Cashiers read their money from EmployeeEarningsService, the same
 * source as Transactions and Employee Payroll, so the four agree.
 *
 * Time boundary: `pos_orders.created_at` in the app timezone. Only orders
 * with status = 'completed' count.
 */
class ReportsController extends Controller
{
    public function __construct(private readonly EmployeeEarningsService $earnings) {}

    public function index()
    {
        return view('admin.reports.index');
    }

    // ---------- Sales ----------

    public function sales(Request $request)
    {
        [$from, $to] = $this->parseRange($request, defaultDays: 29);

        $orders = $this->earnings->orders($from, $to);
        $inDrawer = $this->earnings->directTipsInDrawer();
        $money = $this->earnings->totals($orders, $inDrawer);

        // Gross, Cash/Zelle/Card and Tips are what came in through the shop —
        // with direct tips in the drawer, those too. Orders and the average
        // ticket are sales only: a tip with no service is not a ticket.
        $totals = [
            'orders'      => $money['orders'],
            'gross'       => $money['total'],
            'subtotal'    => $money['subtotal'],
            'card_fees'   => $money['fees'],
            'tips'        => $money['tips_in'],
            'direct_tips' => $inDrawer ? $money['direct_tips'] : 0.0,
            'cash'        => $money['cash_total'],
            'card'        => $money['card_total'],
            'zelle'       => $money['zelle_total'],
            'cash_count'  => $money['cash_count'],
            'card_count'  => $money['card_count'],
            'zelle_count' => $money['zelle_count'],
            'avg_ticket'  => $money['orders'] > 0
                ? round($money['sales_total'] / $money['orders'], 2)
                : 0.0,
        ];

        // Per-day breakdown. created_at is stored in the shop's local time,
        // so its DATE() is the shop's day.
        $daily = $this->earnings->totalsBy($orders, 'DATE(created_at)', $inDrawer)
            ->map(fn (array $day, string $date) => [
                'date'      => $date,
                'orders'    => $day['orders'],
                'subtotal'  => $day['subtotal'],
                'card_fees' => $day['fees'],
                'tips'      => $day['tips_in'],
                'total'     => $day['total'],
                'cash'      => $day['cash_total'],
                'zelle'     => $day['zelle_total'],
                'card'      => $day['card_total'],
            ])
            ->sortByDesc('date')
            ->values();

        return view('admin.reports.sales', compact('from', 'to', 'totals', 'daily', 'inDrawer'));
    }

    // ---------- Services ----------

    public function services(Request $request)
    {
        [$from, $to] = $this->parseRange($request, defaultDays: 29);

        $rows = PosOrderItem::query()
            ->select([
                'name',
                'is_custom',
                DB::raw('SUM(quantity) as qty'),
                DB::raw('SUM(price * quantity) as revenue'),
                DB::raw('COUNT(*) as line_count'),
            ])
            ->whereHas('posOrder', function ($q) use ($from, $to) {
                $q->completedIn($from, $to)->where('is_tip_only', false);
            })
            ->groupBy('name', 'is_custom')
            ->orderByDesc('revenue')
            ->get();

        $totals = [
            'items'   => (int) $rows->sum('qty'),
            'revenue' => (float) $rows->sum('revenue'),
            'lines'   => (int) $rows->sum('line_count'),
        ];

        return view('admin.reports.services', compact('from', 'to', 'rows', 'totals'));
    }

    // ---------- Cashiers ----------

    public function cashiers(Request $request)
    {
        [$from, $to] = $this->parseRange($request, defaultDays: 29);

        $inDrawer = $this->earnings->directTipsInDrawer();
        $byCashier = $this->earnings->totalsBy($this->earnings->orders($from, $to), 'admin_id', $inDrawer);
        $admins = Admin::whereIn('id', $byCashier->keys()->filter()->all())->get(['id', 'name', 'email'])->keyBy('id');

        // What each cashier rang up and took in. With direct tips in the
        // drawer, the tips they put in it count in their cash and gross too.
        $rows = $byCashier
            ->map(fn (array $money, string $adminId) => [
                'admin_id' => $adminId !== '' ? (int) $adminId : null,
                'name'     => $admins[$adminId]->name ?? '—',
                'email'    => $admins[$adminId]->email ?? '',
                'orders'   => $money['orders'],
                'gross'    => $money['total'],
                'cash'     => $money['cash_total'],
                'zelle'    => $money['zelle_total'],
                'card'     => $money['card_total'],
                'fees'     => $money['fees'],
                'tips'     => $money['tips_in'],
            ])
            ->sortByDesc('gross')
            ->values();

        $totals = [
            'orders' => (int) $rows->sum('orders'),
            'gross'  => round((float) $rows->sum('gross'), 2),
            'cash'   => round((float) $rows->sum('cash'), 2),
            'zelle'  => round((float) $rows->sum('zelle'), 2),
            'card'   => round((float) $rows->sum('card'), 2),
            'fees'   => round((float) $rows->sum('fees'), 2),
            'tips'   => round((float) $rows->sum('tips'), 2),
        ];

        return view('admin.reports.cashiers', compact('from', 'to', 'rows', 'totals', 'inDrawer'));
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
