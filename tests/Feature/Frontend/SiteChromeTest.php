<?php

namespace Tests\Feature\Frontend;

use App\Models\Setting;
use App\Models\ShopClosure;
use App\Support\Asset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * The layout every public page shares: the stylesheet, the header, the
 * footer's hours and the closed-day banner.
 */
class SiteChromeTest extends TestCase
{
    use RefreshDatabase;
    use SeedsShopHours;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday.
        $this->travelTo('2026-11-18 08:00:00');
        $this->seedShopHours([
            0 => ['10:00', '16:00'],
            1 => ['09:00', '19:00'], 2 => ['09:00', '19:00'], 3 => ['09:00', '19:00'],
            4 => ['09:00', '19:00'], 5 => ['09:00', '19:00'],
            6 => ['09:00', '19:30'],
        ]);
    }

    // ---------- assets ----------

    public function test_the_compiled_stylesheet_is_linked_with_its_fingerprint(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(Asset::url('frontend_assets/css/app.css'), false)
            ->assertSee(Asset::url('frontend_assets/js/site.js'), false);
    }

    /**
     * The old layout loaded Tailwind's in-browser compiler from a CDN on every
     * page, and the old output.css beside it. Neither belongs in the page now.
     */
    public function test_no_runtime_tailwind_and_no_stale_stylesheet(): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('@tailwindcss/browser', $body);
        $this->assertDoesNotMatchRegularExpression('/href="[^"]*output\.css/', $body);
    }

    public function test_both_fonts_are_preloaded_with_the_same_url_the_css_uses(): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        foreach (['league-gothic-latin.woff2', 'hanken-grotesk-latin-var.woff2'] as $font) {
            $this->assertStringContainsString(
                'href="'.Asset::url('frontend_assets/fonts/'.$font).'"',
                $body,
                "$font is not preloaded."
            );
        }
    }

    // ---------- header ----------

    public function test_the_header_carries_the_five_destinations_and_book_now(): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        foreach (['home', 'barbers.index', 'services', 'gallery', 'contact', 'book'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $body, "No link to $route.");
        }
    }

    public function test_the_page_you_are_on_is_marked(): void
    {
        $this->get(route('barbers.index'))
            ->assertOk()
            ->assertSee('href="'.route('barbers.index').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    // ---------- footer hours ----------

    /**
     * The footer reads ShopSettings, the same source as the booking form —
     * so these are the Google hours seeded above, collapsed and shortened.
     */
    public function test_the_footer_shows_the_shops_own_hours(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Monday – Friday')
            ->assertSee('9 am – 7 pm')
            ->assertSee('9 am – 7:30 pm')
            ->assertSee('10 am – 4 pm');
    }

    public function test_changing_the_hours_changes_the_footer(): void
    {
        $this->seedShopHours([3 => null]); // Wednesday closed

        $this->get('/')->assertOk()->assertSee('Closed');
    }

    // ---------- the closed banner ----------

    public function test_no_banner_on_an_ordinary_day(): void
    {
        $this->get('/')->assertOk()->assertDontSee('data-shop-banner', false);
    }

    public function test_a_closure_today_raises_the_banner_with_its_note(): void
    {
        ShopClosure::create(['date' => '2026-11-18', 'note' => 'Thanksgiving']);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-shop-banner', false)
            ->assertSee('The shop is closed today — Thanksgiving.')
            ->assertSee('Book ahead');
    }

    public function test_a_weekday_the_shop_does_not_open_raises_it_too(): void
    {
        $this->seedShopHours([3 => null]);

        $this->get('/')
            ->assertOk()
            ->assertSee('The shop is closed today.');
    }

    /**
     * With online booking off there is nothing to book ahead, so the banner
     * offers the phone. And on an open day booking-off raises no banner at all:
     * every page but /book is meant to be unaffected.
     */
    public function test_with_booking_switched_off_the_banner_offers_the_phone(): void
    {
        Setting::create(['key' => 'phone', 'value' => '(224) 669-8063']);
        $this->setShopSetting('online_booking_enabled', false);

        $this->get('/')->assertOk()->assertDontSee('data-shop-banner', false);

        ShopClosure::create(['date' => '2026-11-18', 'note' => 'Thanksgiving']);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-shop-banner', false)
            ->assertDontSee('Book ahead')
            ->assertSee('Call (224) 669-8063')
            ->assertSee('tel:+12246698063', false);
    }

    // ---------- settings ----------

    public function test_seed_social_links_are_never_printed(): void
    {
        Setting::create(['key' => 'instagram', 'value' => 'https://instagram.com/company/example']);
        Setting::create(['key' => 'facebook', 'value' => 'https://facebook.com/nexobarbers']);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('instagram.com/company/example', false)
            ->assertSee('https://facebook.com/nexobarbers', false);
    }

    /** One settings read per page, however many partials ask. */
    public function test_settings_are_read_once_per_request(): void
    {
        Setting::create(['key' => 'phone', 'value' => '(224) 669-8063']);

        \DB::enableQueryLog();
        $this->get('/')->assertOk();
        $reads = collect(\DB::getQueryLog())
            ->filter(fn ($q) => str_contains($q['query'], 'from "settings"') && str_contains($q['query'], '"key"'))
            ->count();
        \DB::disableQueryLog();

        $this->assertLessThanOrEqual(1, $reads, "The settings table was read $reads times for one page.");
    }
}
