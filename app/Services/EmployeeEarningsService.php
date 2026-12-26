<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeePayment;
use App\Models\PosOrder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * THE MONEY: what the tablet POS took in, where it went, and what each barber
 * earned and is still owed. Every report reads it from here — Transactions,
 * Employee Payroll, the Sales overview and the Cashiers report — so they
 * cannot disagree with each other: there is no second copy of a rule to drift.
 *
 * Scope is `pos_orders`, settled only (PosOrder::scopeSettled): a card sale
 * that never cleared moved no money and counts nowhere.
 *
 * THE DEFINITIONS
 *
 *   sale         a settled order with is_tip_only = 0
 *   direct tip   a settled order with is_tip_only = 1 — a tip with no service,
 *                or a cash tip on a service the customer paid by card
 *   services     SUM(sale.subtotal)                    the commission base
 *   fees         SUM(sale.card_fee + sale.tip_remainder) the shop's, never commissioned
 *   tips         SUM(tip) over every order              service tips + direct tips
 *   commission   services × rate                         Employee::commissionOn()
 *   earned       commission + tips
 *   paid         SUM(employee_payments.amount)           paid_at in range
 *   total        SUM(total) of what came in through the shop (drawer + bank)
 *   tips_in      SUM(tip) of the same — the tips that came through the shop
 *
 * DIRECT TIPS AND THE DRAWER (`direct_tips_in_drawer`, ShopSettings)
 *
 *   ON  (Nexo):  a direct tip goes in the drawer like any cash. It is money in
 *                through its payment method — cash_in = cash services + cash
 *                tips + cash direct tips; a card direct tip, if one ever
 *                exists, follows the card path exactly as a card tip does —
 *                and the shop owes it to the barber like any other tip:
 *                    balance = earned − paid
 *   OFF:         the barber pockets it on the spot. It is earned, but it never
 *                reached the drawer and the shop does not owe it:
 *                    balance = earned − direct tips − paid
 *                and it is in no payment-method column. (The rule before
 *                December 2026, kept exactly for a shop that works this way.)
 *
 * Everything is aggregated in SQL (one query per report, grouped where a
 * report has rows), so a month of tickets costs one round trip, not a
 * collection of thousands.
 */
class EmployeeEarningsService
{
    /** The ways money arrives, in the order every report shows them. */
    public const METHODS = ['cash', 'zelle', 'card'];

    public function __construct(private readonly ShopSettings $shop) {}

    public function directTipsInDrawer(): bool
    {
        return $this->shop->directTipsInDrawer();
    }

    /**
     * Settled orders on whole days from $from to $to, in the shop's timezone.
     *
     * The boundary every report has always used (PosOrder::scopeCompletedIn),
     * kept so the numbers match what each screen showed before.
     */
    public function orders(Carbon $from, Carbon $to): Builder
    {
        return PosOrder::query()->completedIn($from, $to);
    }

    /**
     * The money in a query of settled orders.
     *
     * @return array<string, float|int>
     */
    public function totals(Builder $orders, ?bool $inDrawer = null): array
    {
        $inDrawer ??= $this->directTipsInDrawer();

        $row = (clone $orders)->toBase()
            ->selectRaw($this->sumsSql($inDrawer))
            ->first();

        return $this->shape((array) $row);
    }

    /**
     * The same money, one entry per value of $column (employee_id, admin_id)
     * or of a raw SQL expression (a day).
     *
     * @return Collection<int|string, array<string, float|int>>
     */
    public function totalsBy(Builder $orders, string $groupSql, ?bool $inDrawer = null): Collection
    {
        $inDrawer ??= $this->directTipsInDrawer();

        return (clone $orders)->toBase()
            ->selectRaw($groupSql.' AS group_key, '.$this->sumsSql($inDrawer))
            ->groupByRaw($groupSql)
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->group_key => $this->shape((array) $row)]);
    }

    /**
     * Employee Payroll: every employee's money, commission, earnings, payouts
     * and balance over the range, and the column totals.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, totals: array<string, float|int>, direct_tips_in_drawer: bool}
     */
    public function payroll(Carbon $from, Carbon $to, ?bool $inDrawer = null): array
    {
        $inDrawer ??= $this->directTipsInDrawer();

        $money = $this->totalsBy($this->orders($from, $to), 'employee_id', $inDrawer);

        $paid = EmployeePayment::query()
            ->whereBetween('paid_at', $this->bounds($from, $to))
            ->selectRaw('employee_id, SUM(amount) AS amount')
            ->groupBy('employee_id')
            ->pluck('amount', 'employee_id');

        $rows = Employee::orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (Employee $employee) => $this->employeeRow(
                $employee,
                $money->get((string) $employee->id) ?? $this->shape([]),
                (float) ($paid[$employee->id] ?? 0),
                $inDrawer
            ));

        $totals = [];
        foreach (array_keys($this->employeeRow(new Employee, $this->shape([]), 0, $inDrawer)) as $key) {
            if ($key !== 'employee' && $key !== 'commission_rate') {
                $totals[$key] = round((float) $rows->sum($key), 2);
            }
        }

        return ['rows' => $rows, 'totals' => $totals, 'direct_tips_in_drawer' => $inDrawer];
    }

    /**
     * One employee's line: their money plus commission, earned, paid, balance.
     *
     * @param  array<string, float|int>  $money  from totals()/totalsBy()
     * @return array<string, mixed>
     */
    public function employeeRow(Employee $employee, array $money, float $paid, bool $inDrawer): array
    {
        $commission = $employee->commissionOn((float) $money['subtotal']);
        $earned = round($commission + (float) $money['tips'], 2);

        return $money + [
            'employee' => $employee,
            'commission_rate' => (float) $employee->commission_rate,
            'commission' => $commission,
            'earned' => $earned,
            'paid' => round($paid, 2),
            'balance' => $this->balance($earned, (float) $money['direct_tips'], $paid, $inDrawer),
        ];
    }

    /**
     * What the shop still owes a barber.
     *
     * In the drawer, a direct tip is the shop's to hand over like any tip.
     * Pocketed on the spot, it was settled the moment it changed hands.
     */
    public function balance(float $earned, float $directTips, float $paid, bool $inDrawer): float
    {
        return round($earned - ($inDrawer ? 0.0 : $directTips) - $paid, 2);
    }

    /**
     * The UTC boundaries of the range, as every report has always queried
     * them — created_at and paid_at alike.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function bounds(Carbon $from, Carbon $to): array
    {
        return [$from->copy()->startOfDay()->utc(), $to->copy()->endOfDay()->utc()];
    }

    // ---------- internals ----------

    /**
     * Every sum, as SQL. $inDrawer is a bool from settings, never request
     * input; it only decides whether a direct tip counts in its method's
     * column.
     */
    private function sumsSql(bool $inDrawer): string
    {
        // Which orders' money arrived through a payment method.
        $through = $inDrawer ? '1 = 1' : 'is_tip_only = 0';

        $sums = [
            'COALESCE(SUM(CASE WHEN is_tip_only = 0 THEN 1 ELSE 0 END), 0) AS orders',
            'COALESCE(SUM(CASE WHEN is_tip_only = 1 THEN 1 ELSE 0 END), 0) AS direct_tip_count',
            'COALESCE(SUM(CASE WHEN is_tip_only = 0 THEN subtotal ELSE 0 END), 0) AS subtotal',
            'COALESCE(SUM(CASE WHEN is_tip_only = 0 THEN COALESCE(card_fee, 0) + COALESCE(tip_remainder, 0) ELSE 0 END), 0) AS fees',
            'COALESCE(SUM(CASE WHEN is_tip_only = 0 THEN tip ELSE 0 END), 0) AS service_tips',
            'COALESCE(SUM(CASE WHEN is_tip_only = 1 THEN tip ELSE 0 END), 0) AS direct_tips',
            'COALESCE(SUM(CASE WHEN is_tip_only = 0 THEN total ELSE 0 END), 0) AS sales_total',
            // What came in through the shop, drawer and bank: the sales, and
            // the direct tips when they go in the drawer.
            "COALESCE(SUM(CASE WHEN {$through} THEN total ELSE 0 END), 0) AS total",
            "COALESCE(SUM(CASE WHEN {$through} THEN tip ELSE 0 END), 0) AS tips_in",
        ];

        foreach (self::METHODS as $method) {
            $sums[] = "COALESCE(SUM(CASE WHEN payment_method = '{$method}' AND {$through} THEN total ELSE 0 END), 0) AS {$method}_total";
            $sums[] = "COALESCE(SUM(CASE WHEN payment_method = '{$method}' AND {$through} THEN tip ELSE 0 END), 0) AS {$method}_tips";
            $sums[] = "COALESCE(SUM(CASE WHEN payment_method = '{$method}' AND is_tip_only = 0 THEN 1 ELSE 0 END), 0) AS {$method}_count";
        }

        return implode(",\n", $sums);
    }

    /**
     * Raw sums into the one shape every report uses, rounded to the cent.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, float|int>
     */
    private function shape(array $row): array
    {
        $money = fn (string $key) => round((float) ($row[$key] ?? 0), 2);

        $shaped = [
            'orders' => (int) ($row['orders'] ?? 0),
            'direct_tip_count' => (int) ($row['direct_tip_count'] ?? 0),
            'subtotal' => $money('subtotal'),
            'fees' => $money('fees'),
            'service_tips' => $money('service_tips'),
            'direct_tips' => $money('direct_tips'),
            'tips' => round($money('service_tips') + $money('direct_tips'), 2),
            'sales_total' => $money('sales_total'),
            'total' => $money('total'),
            'tips_in' => $money('tips_in'),
        ];

        foreach (self::METHODS as $method) {
            $shaped[$method.'_total'] = $money($method.'_total');
            $shaped[$method.'_tips'] = $money($method.'_tips');
            $shaped[$method.'_count'] = (int) ($row[$method.'_count'] ?? 0);
        }

        // The drawer, by name: what the cash count at the end of the day
        // should come to.
        $shaped['cash_in'] = $shaped['cash_total'];

        return $shaped;
    }
}
