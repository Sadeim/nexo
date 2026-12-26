<?php

namespace App\Services;

use App\Models\BookingSetting;
use App\Models\OpeningHour;
use App\Models\ShopClosure;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Everything about when this shop is open, in one place Ahmed can edit.
 *
 * None of this is in code any more and none of it is in .env. The slot
 * length, how far ahead the diary opens, the weekly hours, the holidays and
 * the words shown when booking is switched off are all rows, because every
 * one of them is a question about a barbershop rather than about software —
 * and the person who knows the answer cannot deploy.
 *
 * THERE IS ONE READER. BookingSlotService, the date strip, the footer, the
 * contact page, the barber page and the header banner all come through here.
 * The previous arrangement — hours hard-coded in one class and a disused
 * opening_hours table saying something different — is exactly what this
 * exists to prevent happening twice.
 *
 * EVERY VALUE HAS A DEFAULT and the tables may be empty. A fresh database, a
 * test, and a shop that has never opened the settings screen all behave the
 * way the site behaved before any of this existed.
 */
class ShopSettings
{
    /**
     * What the shop does when nobody has said otherwise.
     *
     * These are not arbitrary: they are the constants BookingSlotService used
     * to carry, so an empty table reproduces the old behaviour exactly.
     */
    public const DEFAULTS = [
        'slot_minutes' => 20,
        'last_slot_offset_minutes' => 20,
        'max_advance_days' => 14,
        'min_lead_minutes' => 0,
        'online_booking_enabled' => true,
        'closed_message' => 'Online booking is closed right now. Please call the shop and we will fit you in.',
        // Money, not hours, but a shop rule all the same: do tips with no
        // service go in the drawer (true — Nexo's way) or straight into the
        // barber's pocket (false — how the reports worked before December
        // 2026)? EmployeeEarningsService is the one reader.
        'direct_tips_in_drawer' => true,
        // The tablet's duplicate-order lock (App\Services\PosOrderLock): no
        // second sale for the same barber within this many minutes unless a
        // manager enters the PIN. 0 switches the lock off.
        'pos_min_minutes_between_orders' => 20,
        // That PIN — a bcrypt hash, never the digits, and never sent to a
        // screen (formValues() leaves it out). Empty means none is set, and
        // then nothing can override the lock.
        'pos_override_pin' => '',
    ];

    /**
     * The weekly hours the shop keeps when opening_hours is empty — the old
     * Mon–Sat 9:00–8:00, Sun 10:00–5:00 constants, as closing times.
     *
     * Keyed by Carbon's dayOfWeek: 0 is Sunday.
     *
     * @var array<int, array{0:string,1:string}>
     */
    public const DEFAULT_WEEK = [
        0 => ['10:00', '17:00'],
        1 => ['09:00', '20:00'],
        2 => ['09:00', '20:00'],
        3 => ['09:00', '20:00'],
        4 => ['09:00', '20:00'],
        5 => ['09:00', '20:00'],
        6 => ['09:00', '20:00'],
    ];

    /** opening_hours stores day names; everything else here counts from Sunday. */
    public const WEEKDAY_NAMES = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    /** Bounds the forms enforce, kept here so both forms enforce the same ones. */
    public const LIMITS = [
        'slot_minutes' => [5, 120],
        'last_slot_offset_minutes' => [0, 120],
        'max_advance_days' => [1, 90],
        'min_lead_minutes' => [0, 10080],
        'pos_min_minutes_between_orders' => [0, 240],
    ];

    public const CACHE_KEY = 'shop.settings';
    public const CACHE_WEEK_KEY = 'shop.week';
    public const CACHE_TTL = 600;

    // ---------- the dials ----------

    /** @return array<string, mixed> */
    public function all(): array
    {
        $stored = Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL,
            fn () => BookingSetting::pluck('value', 'key')->all()
        );

        $values = self::DEFAULTS;

        foreach ($stored as $key => $value) {
            if (! array_key_exists($key, $values) || $value === null) {
                continue;
            }

            $values[$key] = $this->castLike(self::DEFAULTS[$key], $value);
        }

        return $values;
    }

    public function slotMinutes(): int
    {
        return $this->bounded('slot_minutes');
    }

    /**
     * How long before closing the last appointment may start.
     *
     * Separate from the slot length on purpose: a shop can run a 20-minute
     * grid and still want the last chair empty half an hour before the door
     * is locked.
     */
    public function lastSlotOffsetMinutes(): int
    {
        return $this->bounded('last_slot_offset_minutes');
    }

    /** Today counts as day zero, so 14 opens fifteen dates. */
    public function maxAdvanceDays(): int
    {
        return $this->bounded('max_advance_days');
    }

    public function minLeadMinutes(): int
    {
        return $this->bounded('min_lead_minutes');
    }

    public function onlineBookingEnabled(): bool
    {
        return (bool) $this->all()['online_booking_enabled'];
    }

    /**
     * Whether a direct tip (no service, or cash on a card-paid service) goes
     * in the drawer like any cash — counted in Cash In and owed to the barber
     * — or is pocketed on the spot. See EmployeeEarningsService.
     */
    public function directTipsInDrawer(): bool
    {
        return (bool) $this->all()['direct_tips_in_drawer'];
    }

    /** Minutes between two sales for the same barber; 0 means no lock. */
    public function posMinMinutesBetweenOrders(): int
    {
        return $this->bounded('pos_min_minutes_between_orders');
    }

    public function hasPosOverridePin(): bool
    {
        return (string) $this->all()['pos_override_pin'] !== '';
    }

    /** Whether $pin is the manager PIN. Always false when none is set. */
    public function posOverridePinMatches(?string $pin): bool
    {
        $hash = (string) $this->all()['pos_override_pin'];

        return $hash !== '' && $pin !== null && $pin !== '' && Hash::check($pin, $hash);
    }

    /**
     * The dials as a settings screen may show them: everything except the
     * PIN's hash, which never leaves the server, and whether one is set.
     *
     * @return array<string, mixed>
     */
    public function formValues(): array
    {
        $values = $this->all();
        $values['pos_override_pin_set'] = $values['pos_override_pin'] !== '';
        $values['pos_override_pin'] = '';

        return $values;
    }

    public function closedMessage(): string
    {
        $message = trim((string) $this->all()['closed_message']);

        // Never nothing: a switched-off booking page with no explanation is
        // a broken site as far as the customer standing in front of it is
        // concerned.
        return $message !== '' ? $message : self::DEFAULTS['closed_message'];
    }

    // ---------- the week ----------

    /**
     * Every weekday's window, as minutes from midnight.
     *
     * @return array<int, array{closed:bool, open:?int, close:?int}>
     */
    public function week(): array
    {
        return Cache::remember(self::CACHE_WEEK_KEY, self::CACHE_TTL, function () {
            $rows = OpeningHour::all()->keyBy(fn ($row) => strtolower(trim((string) $row->day)));

            $week = [];

            foreach (self::WEEKDAY_NAMES as $index => $name) {
                $week[$index] = $this->weekdayFrom($rows->get(strtolower($name)), $index);
            }

            return $week;
        });
    }

    /**
     * One weekday, from its row or from the default.
     *
     * A row that cannot be read — the "07:30" closing time the theme shipped,
     * a close at or before the open — falls back to the default rather than
     * shutting the shop. Refusing every booking is the more expensive way to
     * be wrong, and the form will not let a new one be saved like that.
     *
     * @return array{closed:bool, open:?int, close:?int}
     */
    private function weekdayFrom(?OpeningHour $row, int $index): array
    {
        if ($row && $row->is_closed) {
            return ['closed' => true, 'open' => null, 'close' => null];
        }

        if ($row) {
            $open = $this->toMinutes((string) $row->from);
            $close = $this->toMinutes((string) $row->to);

            if ($open !== null && $close !== null && $close > $open) {
                return ['closed' => false, 'open' => $open, 'close' => $close];
            }

            Log::warning('Unusable opening_hours row; falling back to the default week', [
                'day' => $row->day,
                'from' => $row->from,
                'to' => $row->to,
            ]);
        }

        [$from, $to] = self::DEFAULT_WEEK[$index];

        return [
            'closed' => false,
            'open' => $this->toMinutes($from),
            'close' => $this->toMinutes($to),
        ];
    }

    // ---------- one date ----------

    /**
     * The shop's window on a given date, or null when it is shut.
     *
     * Null covers both reasons — the weekday is marked closed, and the date
     * is a one-off closure — because every caller treats them the same way.
     * Use closureFor() when the reason matters, which it does for the banner.
     *
     * @return array{0:int,1:int}|null  [open, close] in minutes from midnight
     */
    public function windowFor(string $date): ?array
    {
        if ($this->closureFor($date)) {
            return null;
        }

        $day = $this->week()[(int) Carbon::parse($date)->dayOfWeek];

        if ($day['closed'] || $day['open'] === null || $day['close'] === null) {
            return null;
        }

        return [$day['open'], $day['close']];
    }

    /** The last minute an appointment may START on a date, or null if shut. */
    public function lastSlotMinuteFor(string $date): ?int
    {
        $window = $this->windowFor($date);

        if ($window === null) {
            return null;
        }

        $last = $window[1] - $this->lastSlotOffsetMinutes();

        return $last >= $window[0] ? $last : null;
    }

    public function isOpenOn(string $date): bool
    {
        return $this->windowFor($date) !== null;
    }

    /** The closure row for a date, which carries the note the banner shows. */
    public function closureFor(string $date): ?ShopClosure
    {
        $day = Carbon::parse($date)->toDateString();

        return $this->closures()->first(
            fn (ShopClosure $closure) => $closure->date->toDateString() === $day
        );
    }

    /**
     * Closures from today forward. Past ones are history and nothing reads
     * them, so they are not carried around.
     *
     * @return Collection<int, ShopClosure>
     */
    public function closures(): Collection
    {
        return Cache::remember(
            'shop.closures',
            self::CACHE_TTL,
            fn () => ShopClosure::query()
                ->where('date', '>=', Carbon::today()->toDateString())
                ->orderBy('date')
                ->get()
        );
    }

    /** Is this date inside the window the diary is open for at all? */
    public function isWithinBookingWindow(string $date): bool
    {
        $day = Carbon::parse($date)->startOfDay();
        $today = Carbon::today();

        return ! $day->lt($today)
            && ! $day->gt($today->copy()->addDays($this->maxAdvanceDays()));
    }

    // ---------- for people to read ----------

    /**
     * The week as a page shows it, consecutive identical days collapsed —
     * "Monday – Friday · 9:00 AM – 7:00 PM".
     *
     * Built here so the footer, the contact page and the barber page cannot
     * each round it differently. The close shown is the door closing, not the
     * last slot: that is what a customer means by "closes at".
     *
     * @return array<int, array{days:string, open:?string, close:?string, closed:bool}>
     */
    public function displayHours(): array
    {
        // Monday first, the way an opening-hours sign is written.
        $order = [1, 2, 3, 4, 5, 6, 0];
        $week = $this->week();

        $rows = [];

        foreach ($order as $index) {
            $day = $week[$index];
            $signature = $day['closed'] ? 'closed' : $day['open'].'-'.$day['close'];
            $last = count($rows) - 1;

            if ($last >= 0 && $rows[$last]['signature'] === $signature) {
                $rows[$last]['to'] = $index;

                continue;
            }

            $rows[] = [
                'signature' => $signature,
                'from' => $index,
                'to' => $index,
                'day' => $day,
            ];
        }

        return array_map(function (array $row) {
            $days = $row['from'] === $row['to']
                ? self::WEEKDAY_NAMES[$row['from']]
                : self::WEEKDAY_NAMES[$row['from']].' – '.self::WEEKDAY_NAMES[$row['to']];

            return [
                'days' => $days,
                'closed' => $row['day']['closed'],
                'open' => $row['day']['closed'] ? null : $this->toClock($row['day']['open']),
                'close' => $row['day']['closed'] ? null : $this->toClock($row['day']['close']),
            ];
        }, $rows);
    }

    // ---------- writing ----------

    /**
     * Save some dials. Only known keys are written, so a stray form field
     * cannot invent a setting nothing reads.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::DEFAULTS)) {
                continue;
            }

            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }

            BookingSetting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }

        self::forget();
    }

    /**
     * The week as a form wants it: 'HH:MM' strings, keyed 0–6.
     *
     * Beside week() rather than in a view, because the form that writes these
     * rows and the service that reads them have to agree on the format. The
     * value that comes out of here is exactly the value saveWeek() takes back.
     *
     * @return array<int, array{closed:bool, from:?string, to:?string}>
     */
    public function weekForForm(): array
    {
        $rows = [];

        foreach ($this->week() as $index => $day) {
            $rows[$index] = [
                'closed' => (bool) $day['closed'],
                'from' => $day['closed'] ? null : $this->toInput($day['open']),
                'to' => $day['closed'] ? null : $this->toInput($day['close']),
            ];
        }

        return $rows;
    }

    /**
     * Write the shop's weekly hours.
     *
     * Keyed by weekday index, each either null (closed) or ['HH:MM','HH:MM'].
     * Rows are matched on the day NAME because that is what the column holds
     * and what the theme's own admin screen has always written — so the two
     * screens edit the same seven rows rather than growing a second set.
     *
     * about_id is left alone: the migration made it nullable precisely so
     * these rows can exist without belonging to a CMS "about" block, and a
     * row that already carries one keeps it.
     *
     * @param  array<int, array{0:string,1:string}|null>  $week
     */
    public function saveWeek(array $week): void
    {
        foreach ($week as $index => $hours) {
            if (! isset(self::WEEKDAY_NAMES[$index])) {
                continue;
            }

            $name = self::WEEKDAY_NAMES[$index];

            $row = OpeningHour::whereRaw('LOWER(TRIM(day)) = ?', [strtolower($name)])->first()
                ?? new OpeningHour(['day' => $name]);

            $row->fill($hours === null
                ? ['from' => null, 'to' => null, 'is_closed' => true]
                : ['from' => $hours[0], 'to' => $hours[1], 'is_closed' => false]);

            $row->save();
        }

        self::forget();
    }

    /**
     * Drop the cache.
     *
     * Called from the model events registered in AppServiceProvider, so it
     * happens however a row is written — a form, a migration, tinker — and
     * not only when the settings screen is the thing that changed it.
     */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::CACHE_WEEK_KEY);
        Cache::forget('shop.closures');
    }

    // ---------- internals ----------

    /** An out-of-range stored value is ignored, not obeyed. */
    private function bounded(string $key): int
    {
        $value = (int) $this->all()[$key];
        [$min, $max] = self::LIMITS[$key];

        return ($value >= $min && $value <= $max) ? $value : (int) self::DEFAULTS[$key];
    }

    private function castLike(mixed $default, mixed $value): mixed
    {
        if (is_bool($default)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
        }

        if (is_int($default)) {
            return is_numeric($value) ? (int) $value : $default;
        }

        return (string) $value;
    }

    /** 'HH:MM' to minutes from midnight. Null when it is not a time at all. */
    private function toMinutes(?string $time): ?int
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        if (! preg_match('/^\s*(\d{1,2}):(\d{2})/', $time, $m)) {
            return null;
        }

        $hours = (int) $m[1];
        $minutes = (int) $m[2];

        if ($hours > 23 || $minutes > 59) {
            return null;
        }

        return $hours * 60 + $minutes;
    }

    /** Minutes to 'HH:MM', which is what <input type="time"> speaks. */
    private function toInput(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function toClock(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        return Carbon::createFromTime(intdiv($minutes, 60), $minutes % 60)->format('g:i A');
    }
}
