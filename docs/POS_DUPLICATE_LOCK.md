# POS duplicate-order lock — API contract

Server side since 26 Dec 2026 (`App\Services\PosOrderLock`). The tablet app
needs an update to offer the manager PIN; until then it shows the `message`
of the refusal, which is written to be read as it is.

## The rule

No second **sale** for the same barber within `pos_min_minutes_between_orders`
minutes of their last one (Booking & Hours → *Minutes between two sales for one
barber*; 20 at Nexo; **0 switches the lock off**).

- Per barber — another barber's sale never holds anyone up.
- What holds a barber: their latest sale that is `completed`, or still on the
  reader (`awaiting_payment`, `processing`). A failed or cancelled card sale
  does not.
- **Direct tips are exempt both ways**: `POST /tips` is never checked, and a
  tip never starts a lock.
- A sale an admin moved to another barber in the dashboard does not count.
- The window is inclusive: a sale rung at 12:00:00 with a 20-minute lock holds
  that barber until 12:20:00; 12:20:01 goes through.

## Endpoints that check it

`POST /api/pos/v1/orders` and `POST /api/pos/v1/card/start`.

On `card/start` the check comes **after** the idempotent replay: resending the
same `idempotency_key` always returns that sale, never a lock. A sale that was
refused was not created, so the PIN resend may — and should — reuse the same
`idempotency_key`.

### Request — one new optional field

```json
{ "...": "everything as today", "override_pin": "4321" }
```

Only looked at when the barber is locked. A PIN sent with a sale that was not
locked is ignored (no override is recorded).

### 423 Locked — `too_soon`

```json
{
  "success": false,
  "reason": "too_soon",
  "message": "ALI already rang up a sale 4 min ago. Try again in 16 min, or ask a manager to override.",
  "employee": { "id": 3, "name": "ALI" },
  "last_order_at": "2026-12-26T15:31:07-06:00",
  "last_order_number": "N2612269EB82",
  "minutes_ago": 4,
  "minutes_remaining": 16,
  "lock_minutes": 20
}
```

### 423 Locked — `bad_pin`

Same body, `"reason": "bad_pin"`, and `message` either `"Wrong manager PIN."`
or, when no PIN has been set, `"No manager PIN is set up yet. It is set in the
dashboard under Booking & Hours."`

### 429 Too Many Requests — `too_many_attempts`

After 5 wrong PINs in a minute **from that token**. Any PIN — the right one too
— is refused until the minute is up. Other tablets are unaffected.

```json
{
  "success": false,
  "reason": "too_many_attempts",
  "message": "Too many wrong PINs. Try again in 42 seconds.",
  "retry_after": 42
}
```

Header: `Retry-After: 42`.

### 201 / 200 — the PIN was right

Exactly the normal success response. The sale's audit trail
(`pos_order_audits`) gets `field = override`, `new_value = duplicate_lock`,
`reason = pin`, `old_value` = the order number that held the lock; the
dashboard shows an **override** badge on the row.

## Flutter changes (`~/Desktop/apps/nexo_pos`)

1. `lib/services/pos_service.dart` — `createOrder(..., {String? overridePin})`
   sends `override_pin` when set. `PosResult` gains the lock details: parse
   `e.response?.statusCode` and `e.response?.data` (`reason`, `employee.name`,
   `minutes_ago`, `minutes_remaining`, `retry_after`) in the `DioException`
   branch.
2. `lib/services/card_payment_service.dart` — the same for `start(...)`, and
   keep the same `idempotency_key` for the PIN resend.
3. New `lib/screens/pos/manager_pin_dialog.dart` — "ALI already rang up a sale
   4 min ago. Enter manager PIN to continue", an obscured numeric field (4–8
   digits), Continue / Cancel. It resends through a callback and stays open
   on `bad_pin`: shake the field, clear it. On `too_many_attempts`: show the
   message and disable Continue for `retry_after` seconds.
4. `lib/screens/pos/pos_screen.dart` (`createOrder` call, ~line 228) — on
   `reason == 'too_soon'` open the dialog instead of the red snackbar.
5. `lib/screens/pos/card_payment_modal.dart` (`_svc.start`, ~line 93) — the
   same, before the reader flow begins.

Today's app, unchanged: Dio raises on the 423, `PosService._err` /
`CardPaymentService._err` return `message`, and it appears in the red snackbar
(cash) or the card modal (card).
