<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Employee;
use App\Models\Service;
use App\Models\BookingSetting;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use App\Models\OpeningHour;
use App\Models\Setting;
use App\Models\ShopClosure;
use App\Services\CheckoutService;
use App\Services\EmployeeAvailability;
use App\Services\ShopSettings;
use App\Services\Payment\PaymentGateways\PaymentGatewayManager;
use App\Services\Payment\PaymentGateways\TelrGateway;
use App\Support\Portal;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        /*
         * Singletons, because both memoise.
         *
         * ShopSettings caches the dials and the week; EmployeeAvailability
         * memoises the day's roster, which one page asks about once per slot.
         * A fresh instance per resolution would throw that away and turn a
         * page of thirty time chips back into a page of queries.
         */
        $this->app->singleton(ShopSettings::class);
        $this->app->singleton(EmployeeAvailability::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if(env('APP_SECURE')){
            URL::forceScheme('https');
        }

        $this->forgetShopCachesOnWrite();

        /*
         * Shared with every view — and "every view" means every partial too.
         *
         * A composer bound to '*' runs once per view RENDERED, so a page made
         * of twenty partials ran these two queries twenty times. The answers
         * cannot change inside one request, so they are worked out once and
         * kept on the request: not in a static, because the test suite (and
         * any queue worker) serves many requests from one process and must
         * see what the previous one wrote.
         */
        View::composer('*', function ($view) {
            $request = request();

            $shared = $request->attributes->get('view.shared');

            if ($shared === null) {
                $shared = [
                    'settings' => new Setting(),
                    'shared_categories' => Category::active()->get()->take(5),
                    'shared_services' => Service::get()->take(5),
                    // Cached and cannot throw: see Employee::publicBarbersCached().
                    'shared_barbers' => Employee::publicBarbersCached(),
                ];

                $request->attributes->set('view.shared', $shared);
            }

            $view->with($shared);
        });

        /*
         * The public site.
         *
         * $site (the shop's settings, read once per request) on every public
         * view: a page's own sections are rendered BEFORE the layout it
         * extends, so a variable composed onto the layout alone is not yet
         * defined when the page asks for it.
         *
         * The header, footer and closed banner need more, and only the
         * layout uses them — composed there once, inherited by its partials.
         */
        View::composer(['frontend.*', 'errors.404'], fn ($view) => $view->with('site', \App\Support\Site::current()));
        View::composer('frontend.layouts.app', \App\View\Composers\SiteChrome::class);

        $this->bootPortal();
    }

    /**
     * The employee portal's shared wiring.
     *
     * Kept apart from the composer above because none of it touches the
     * database, and the portal should not acquire a dependency on the CMS
     * tables by accident.
     */
    private function bootPortal(): void
    {
        /*
         * One login bucket per IP for the whole portal.
         *
         * `throttle:5,1` would key on the request fingerprint, which includes
         * the URI — so /me/login and /work/login would get five attempts each
         * and the real limit would be ten. Keying on the IP alone makes the
         * two mounts share one allowance, which is what "5 a minute" meant.
         */
        /*
         * The booking modal's phone lookup. Ten a minute per IP: enough for a
         * customer who mistypes their number a few times, little enough that
         * walking a range of numbers to see which ones the shop knows is not
         * worth anyone's afternoon.
         */
        RateLimiter::for('booking-identify', function ($request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('portal-login', function ($request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        /*
         * Everything a portal view needs to know about which version it is in.
         *
         * Scoped to portal.* views, and deliberately free of queries: the one
         * model read here is the already-authenticated employee, which the
         * guard has resolved before any view renders.
         */
        View::composer('portal.*', function ($view) {
            $variant = Portal::variant();
            $employee = Auth::guard('employee')->user();

            $view->with([
                'portalVariant' => $variant,
                'portalIsDesktop' => $variant === Portal::DESKTOP,
                'portalLayout' => Portal::layout(),

                // Builds links that stay in the version the barber is using.
                'portalRoute' => fn (string $screen, array $parameters = []) => Portal::route($screen, $parameters),

                // The same screen in the other version — the handover target
                // when a /work window is too narrow for it.
                'portalCounterpart' => Portal::counterpartUrl(),
                'portalMinWidth' => Portal::MIN_DESKTOP_WIDTH,

                // 'today', 'bookings', ... — the screen without either
                // version's prefix, so nav highlighting is written once.
                'portalScreen' => Portal::screenFrom(request()->route()?->getName() ?? ''),

                'portalUser' => $employee,

                // Whether this employee reads the whole shop or their own
                // chair. Here rather than in each view so a screen cannot
                // accidentally ask a different question than the controller
                // that filled it did.
                'portalIsManager' => (bool) $employee?->isManager(),
            ]);
        });
    }

    /**
     * Drop the cached shop settings whenever anything they are built from
     * changes.
     *
     * Hung off the models rather than called from the controllers, so it
     * happens however a row is written — either settings form, a migration,
     * an artisan command, tinker at three in the morning. A cache that is
     * only invalidated by the screen that usually changes it is a cache that
     * is wrong the one time somebody uses a different door.
     */
    private function forgetShopCachesOnWrite(): void
    {
        $availability = fn () => $this->app->resolved(EmployeeAvailability::class)
            ? $this->app->make(EmployeeAvailability::class)->flush()
            : null;

        foreach ([BookingSetting::class, OpeningHour::class, ShopClosure::class] as $model) {
            $model::saved(function () use ($availability) {
                ShopSettings::forget();
                $availability();
            });
            $model::deleted(function () use ($availability) {
                ShopSettings::forget();
                $availability();
            });
        }

        // The barbers' own hours do not touch the settings cache, but they do
        // invalidate a roster that has already been worked out this request.
        foreach ([EmployeeWeeklyHour::class, EmployeeDayOverride::class] as $model) {
            $model::saved($availability);
            $model::deleted($availability);
        }
    }
}
