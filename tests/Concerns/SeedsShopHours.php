<?php

namespace Tests\Concerns;

use App\Models\BookingSetting;
use App\Models\OpeningHour;
use App\Services\EmployeeAvailability;
use App\Services\ShopSettings;

/**
 * Puts a known week into opening_hours.
 *
 * The hours are data now, and a migration seeds the shop's real ones — so a
 * test that wants a particular Wednesday has to say so rather than relying on
 * what happens to be in the table. seedLegacyShopHours() restores the four
 * constants BookingSlotService used to carry, which is how the tests written
 * against those constants stay meaningful: they still assert the same
 * behaviour, they just no longer assert where it comes from.
 */
trait SeedsShopHours
{
    /** 0 = Sunday, matching Carbon. A null value closes that day. */
    protected function seedShopHours(array $week): void
    {
        foreach ($week as $index => $hours) {
            OpeningHour::updateOrCreate(
                ['day' => ShopSettings::WEEKDAY_NAMES[$index]],
                $hours === null
                    ? ['from' => null, 'to' => null, 'is_closed' => true]
                    : ['from' => $hours[0], 'to' => $hours[1], 'is_closed' => false]
            );
        }

        $this->forgetShopCaches();
    }

    /** Mon–Sat 9:00–8:00, Sun 10:00–5:00 — the shop as it was in code. */
    protected function seedLegacyShopHours(): void
    {
        $this->seedShopHours([
            0 => ['10:00', '17:00'],
            1 => ['09:00', '20:00'],
            2 => ['09:00', '20:00'],
            3 => ['09:00', '20:00'],
            4 => ['09:00', '20:00'],
            5 => ['09:00', '20:00'],
            6 => ['09:00', '20:00'],
        ]);
    }

    protected function setShopSetting(string $key, mixed $value): void
    {
        app(ShopSettings::class)->save([$key => $value]);

        $this->forgetShopCaches();
    }

    /**
     * Both layers.
     *
     * The model events do this in the app, but a test that writes with
     * DB::table() or travels in time bypasses them, and a stale roster is a
     * confusing way to fail.
     */
    protected function forgetShopCaches(): void
    {
        ShopSettings::forget();
        app(EmployeeAvailability::class)->flush();

        // Touch the model so a test that only ever reads still gets a clean
        // settings cache after changing a row by hand.
        BookingSetting::query()->getQuery();
    }
}
