<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PosOrder;
use App\Models\PosOrderAudit;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The tablet's duplicate-order lock, enforced on the server.
 *
 * The same haircut rung up twice is the commonest mistake at the counter, and
 * it pays the barber twice. So: no second sale for the same barber within
 * `pos_min_minutes_between_orders` minutes (ShopSettings; 20 at Nexo, 0 turns
 * it off) unless a manager enters the PIN.
 *
 *   - Per barber. Another barber's sale never holds anyone up.
 *   - What holds a barber: their latest sale, settled or still pending on the
 *     card reader (completed, awaiting_payment, processing). A card sale that
 *     failed or was cancelled moved no money and does not count.
 *   - Direct tips are exempt both ways: one never starts a lock (is_tip_only
 *     rows are skipped here) and POST /tips is never checked.
 *   - A sale an admin moved to another barber (POST admin/transactions/{id}/
 *     employee) does not count for anyone: its row carries an employee_id
 *     audit, and those rows are skipped.
 *   - The PIN: the same request carries `override_pin`. Right → the sale goes
 *     through and the override is written to pos_order_audits. Wrong → 423
 *     again. Five wrong PINs a minute per tablet token → 429 until the
 *     minute is up, whatever is typed.
 *
 * Every refusal has a `message` a person can read, because the app that is on
 * the tablets today shows that text and nothing else.
 */
class PosOrderLock
{
    /** Statuses that hold a barber: money moved, or is moving on the reader. */
    public const HOLDING_STATUSES = ['completed', 'awaiting_payment', 'processing'];

    public const MAX_WRONG_PINS = 5;

    public const WRONG_PIN_DECAY_SECONDS = 60;

    /** Request attribute carrying the order a valid PIN let this sale past. */
    private const OVERRIDE_ATTRIBUTE = 'pos_lock_overridden';

    public function __construct(private readonly ShopSettings $shop) {}

    /**
     * The sale that currently holds this barber, or null when they are free.
     */
    public function holdingOrder(int $employeeId, ?Carbon $now = null): ?PosOrder
    {
        $minutes = $this->shop->posMinMinutesBetweenOrders();

        if ($minutes <= 0) {
            return null;
        }

        $now ??= now();

        return PosOrder::query()
            ->where('employee_id', $employeeId)
            ->where('is_tip_only', false)
            ->whereIn('status', self::HOLDING_STATUSES)
            ->where('created_at', '>=', $now->copy()->subMinutes($minutes))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('pos_order_audits')
                ->whereColumn('pos_order_audits.order_id', 'pos_orders.id')
                ->where('pos_order_audits.field', PosOrderAudit::FIELD_EMPLOYEE))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Check a new sale for this barber. Null means go ahead (free, or a valid
     * PIN); otherwise the response to send back instead of creating it.
     */
    public function refuse(Request $request, int $employeeId): ?JsonResponse
    {
        $holding = $this->holdingOrder($employeeId);

        if (! $holding) {
            return null;
        }

        $pin = $request->input('override_pin');

        if ($pin === null || $pin === '') {
            return $this->locked($holding, 'too_soon');
        }

        $throttleKey = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_WRONG_PINS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'reason' => 'too_many_attempts',
                'message' => 'Too many wrong PINs. Try again in '.max(1, $seconds).' seconds.',
                'retry_after' => max(1, $seconds),
            ], 429)->header('Retry-After', (string) max(1, $seconds));
        }

        if (! $this->shop->posOverridePinMatches((string) $pin)) {
            RateLimiter::hit($throttleKey, self::WRONG_PIN_DECAY_SECONDS);

            return $this->locked($holding, 'bad_pin');
        }

        RateLimiter::clear($throttleKey);
        $request->attributes->set(self::OVERRIDE_ATTRIBUTE, $holding);

        return null;
    }

    /**
     * Once the sale exists: if a PIN let it through, say so in its audit
     * trail. Safe to call on any sale (and twice on the same one).
     */
    public function recordOverride(Request $request, PosOrder $order): void
    {
        $holding = $request->attributes->get(self::OVERRIDE_ATTRIBUTE);

        if (! $holding instanceof PosOrder) {
            return;
        }

        PosOrderAudit::firstOrCreate(
            ['order_id' => $order->id, 'field' => PosOrderAudit::FIELD_OVERRIDE],
            [
                'old_value' => $holding->order_number,
                'new_value' => 'duplicate_lock',
                'admin_id' => null,
                'reason' => 'pin',
            ]
        );
    }

    // ---------- internals ----------

    private function locked(PosOrder $holding, string $reason): JsonResponse
    {
        $minutes = $this->shop->posMinMinutesBetweenOrders();
        $employee = Employee::find($holding->employee_id);
        $name = trim((string) ($employee->name ?? '')) ?: 'This barber';

        $last = Carbon::parse($holding->created_at);
        $ago = (int) floor(max(0, $last->diffInSeconds(now(), false)) / 60);
        // To the end of the window (it clears the second after), never "0 min".
        $secondsLeft = max(1, (int) now()->diffInSeconds($last->copy()->addMinutes($minutes), false));
        $remaining = max(1, (int) ceil($secondsLeft / 60));

        $when = $ago === 0 ? 'less than a minute ago' : $ago.' min ago';

        $message = match ($reason) {
            'bad_pin' => $this->shop->hasPosOverridePin()
                ? 'Wrong manager PIN.'
                : 'No manager PIN is set up yet. It is set in the dashboard under Booking & Hours.',
            default => $name.' already rang up a sale '.$when.'. Try again in '.$remaining.' min, or ask a manager to override.',
        };

        return response()->json([
            'success' => false,
            'reason' => $reason,
            'message' => $message,
            'employee' => ['id' => (int) $holding->employee_id, 'name' => $name],
            'last_order_at' => $last->toIso8601String(),
            'last_order_number' => $holding->order_number,
            'minutes_ago' => $ago,
            'minutes_remaining' => $remaining,
            'lock_minutes' => $minutes,
        ], 423);
    }

    private function throttleKey(Request $request): string
    {
        $token = $request->attributes->get('pos_token');

        return 'pos-override-pin:'.($token->id ?? $request->ip());
    }
}
