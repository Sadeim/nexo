<?php

namespace App\View\Composers;

use App\Services\ShopSettings;
use App\Support\Site;
use Carbon\Carbon;
use Illuminate\View\View;

/**
 * Everything the public site's header, footer and banner need.
 *
 * Bound to the layout only. Blade hands a view's variables down to every
 * partial it @includes, so composing the layout once is enough — composing
 * each partial would re-run this for every card in every loop.
 *
 * Opening hours and the closed banner come from ShopSettings, which is the
 * one reader of those tables. Nothing here touches opening_hours or
 * shop_closures directly.
 */
class SiteChrome
{
    public function __construct(private readonly ShopSettings $shop) {}

    public function compose(View $view): void
    {
        $view->with([
            'site' => Site::current(),
            'siteNav' => $this->nav(),
            // Never allowed to throw. This layout also draws the 404 page,
            // and an error page that errors is a 500 on top of a 404.
            'shopBanner' => $this->safely(fn () => $this->banner(), null),
            'footerHours' => $this->safely(fn () => $this->footerHours(), []),
        ]);
    }

    private function safely(callable $read, mixed $fallback): mixed
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            report($e);

            return $fallback;
        }
    }

    /**
     * The five destinations, with the one you are on marked.
     *
     * Matched on route names, with patterns, so a barber's own page lights up
     * Barbers and /book lights up nothing.
     *
     * @return list<array{label:string, href:string, active:bool}>
     */
    private function nav(): array
    {
        $links = [
            ['Home', 'home', ['home']],
            ['Barbers', 'barbers.index', ['barbers.*']],
            ['Services', 'services', ['services']],
            ['Gallery', 'gallery', ['gallery']],
            ['Contact', 'contact', ['contact']],
        ];

        return array_map(fn (array $link) => [
            'label' => $link[0],
            'href' => route($link[1]),
            'active' => request()->routeIs(...$link[2]),
        ], $links);
    }

    /**
     * The strip above the header on a day the shop is shut.
     *
     * Shown only for TODAY being closed — a holiday from the closures list,
     * or a weekday the shop does not open. The note from the closure is the
     * message when there is one ("Closed for Thanksgiving").
     *
     * Switching online booking off does not raise a banner of its own: the
     * shop is open, the door is too, and every page but /book is meant to be
     * unaffected. It does change what the banner offers on a closed day — a
     * phone number instead of "book ahead", because there is nothing to book.
     *
     * @return array{message:string, bookable:bool}|null
     */
    private function banner(): ?array
    {
        $today = Carbon::today()->toDateString();

        if ($this->shop->isOpenOn($today)) {
            return null;
        }

        $note = trim((string) $this->shop->closureFor($today)?->note);

        return [
            'message' => $note !== ''
                ? 'The shop is closed today — '.rtrim($note, '.').'.'
                : 'The shop is closed today.',
            'bookable' => $this->shop->onlineBookingEnabled(),
        ];
    }

    /**
     * The week as the footer prints it: "Monday – Friday · 9 am – 7 pm".
     *
     * The rows are ShopSettings::displayHours(), which already collapses
     * identical days; this only shortens the clock for a narrow column.
     *
     * @return list<array{days:string, hours:string}>
     */
    public function footerHours(): array
    {
        return array_map(fn (array $row) => [
            'days' => $row['days'],
            'hours' => $row['closed'] ? 'Closed' : self::short($row['open']).' – '.self::short($row['close']),
        ], $this->shop->displayHours());
    }

    /** "9:00 AM" → "9 am", "7:30 PM" → "7:30 pm". */
    public static function short(?string $clock): string
    {
        if (! $clock) {
            return '';
        }

        return strtolower(str_replace(':00', '', $clock));
    }
}
