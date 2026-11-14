<?php

namespace Tests\Feature\Frontend;

use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\Faq;
use App\Models\Service;
use App\Models\Setting;
use App\Models\ShopClosure;
use App\Models\Testimonial;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesUploads;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * The redesigned homepage, on the shop's own data.
 *
 * Two promises are tested here. The page renders on an empty database —
 * a section with nothing in it is dropped, never drawn empty — and every
 * section that has data shows THAT data, out of the same tables the
 * dashboard edits.
 */
class HomePageTest extends TestCase
{
    use FakesUploads;
    use RefreshDatabase;
    use SeedsShopHours;

    /** A Wednesday morning: the shop is open. */
    private const WEDNESDAY = '2026-11-18 08:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::WEDNESDAY);
        $this->seedShopHours([
            0 => ['10:00', '16:00'],
            1 => ['09:00', '19:00'], 2 => ['09:00', '19:00'], 3 => ['09:00', '19:00'],
            4 => ['09:00', '19:00'], 5 => ['09:00', '19:00'],
            6 => ['09:00', '19:30'],
        ]);
    }

    // ---------- an empty shop ----------

    public function test_it_renders_with_nothing_in_the_cms(): void
    {
        // The 14 Nov migration adds five reviews and the Google numbers to
        // every database, this one included. "Nothing" means emptied.
        Testimonial::query()->delete();
        Setting::whereIn('key', ['google_rating', 'google_review_count'])->delete();

        $body = $this->get('/')->assertOk()->getContent();

        // The hero and the closing call always render: they are the shop,
        // not content about it.
        $this->assertStringContainsString('Timeless cuts.', $body);
        $this->assertStringContainsString('Look sharp.', $body);

        // Everything that depends on a table is absent, heading and all.
        foreach (['id="services"', 'id="barbers"', 'Good to', 'The word is'] as $section) {
            $this->assertStringNotContainsString($section, $body, "An empty $section section was drawn.");
        }

        // The photos are the design's own, not stripes: the hero, the
        // gallery strip, inside the shop, the closing band.
        $this->assertStringContainsString('frontend_assets/media/photos/p04-', $body);
        $this->assertStringContainsString('id="gallery"', $body);
        $this->assertStringContainsString('id="shop"', $body);
        $this->assertStringNotContainsString('data-source="cms"', $body);
    }

    // ---------- the menu ----------

    public function test_the_price_list_shows_prices_and_durations(): void
    {
        Service::create(['name' => 'Skin Fade', 'price' => 40, 'duration_minutes' => 40]);
        Service::create(['name' => 'Beard Trim', 'price' => 22.5, 'duration_minutes' => 20]);
        Service::create(['name' => 'Haircut & Beard', 'price' => 55, 'is_featured' => 1]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Skin Fade')
            ->assertSee('$40')
            ->assertSee('40 min')
            ->assertSee('$22.50')
            // Packages are the is_featured rows, in their own box.
            ->assertSee('Packages')
            ->assertSee('Haircut &amp; Beard', false)
            ->assertSee('$55');
    }

    /**
     * The old homepage printed `description` followed by a dollar sign —
     * that is where prices lived before the price column. A row nobody has
     * re-priced must still show its number, not a blank.
     */
    public function test_a_price_still_kept_in_the_description_is_shown(): void
    {
        Service::create(['name' => 'Line Up', 'description' => '15', 'price' => null]);

        $this->get('/')->assertOk()->assertSee('$15');
    }

    public function test_service_cards_link_to_the_booking_page_with_the_service(): void
    {
        $fade = Service::create(['name' => 'Skin Fade', 'price' => 40]);

        $this->get('/')
            ->assertOk()
            ->assertSee(route('book', ['service' => $fade->id]), false);
    }

    // ---------- barbers ----------

    public function test_barber_cards_book_with_that_barber(): void
    {
        $omar = Employee::factory()->published()->create(['name' => 'Omar Haddad']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Book with Omar')
            ->assertSee(route('book', ['barber' => $omar->slug]), false)
            ->assertSee(route('barbers.show', $omar->slug), false);
    }

    public function test_a_barber_who_is_off_today_says_so(): void
    {
        $omar = Employee::factory()->published()->create(['name' => 'Omar Haddad']);
        Employee::factory()->published()->create(['name' => 'Sami Nasser']);

        EmployeeDayOverride::create([
            'employee_id' => $omar->id,
            'date' => '2026-11-18',
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $body = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($body, 'Off today'), 'Exactly one barber is off.');
        $this->assertMatchesRegularExpression(
            '/data-barber-card="'.preg_quote($omar->slug, '/').'".*?Off today/s',
            $body
        );
    }

    /** A closed shop is not six barbers who all happen to be off. */
    public function test_nobody_is_off_today_when_the_shop_is_shut(): void
    {
        Employee::factory()->published()->count(2)->create();
        ShopClosure::create(['date' => '2026-11-18', 'note' => 'Thanksgiving']);

        $this->get('/')->assertOk()->assertDontSee('Off today');
    }

    // ---------- the rest of the CMS ----------

    public function test_gallery_reviews_and_faqs_come_from_their_tables(): void
    {
        Work::create(['title' => 'Mid fade', 'slug' => 'mid-fade', 'image' => $this->fakeUpload('uploads/works/a.jpg'), 'is_featured' => 1]);
        Testimonial::create(['name' => 'Marcus R.', 'message' => 'Best fade in years.', 'rating' => 5]);
        Faq::create(['question' => 'Do you take walk-ins?', 'answer' => 'When a chair is free.']);

        $this->get('/')
            ->assertOk()
            ->assertSee('-a.webp', false)
            ->assertSee('alt="Mid fade"', false)
            ->assertSee('Best fade in years.')
            ->assertSee('Marcus R.')
            ->assertSee('Do you take walk-ins?')
            ->assertSee('When a chair is free.');
    }

    public function test_the_google_badge_reads_the_dashboard_settings(): void
    {
        config(['site.google.maps_url' => 'https://maps.example/nexo']);

        // Seeded by the 14 Nov migration: 5.0 from 243.
        $this->get('/')
            ->assertOk()
            ->assertSee('data-google-rating', false)
            ->assertSee('aria-label="5.0 · 243 Google reviews"', false)
            ->assertSee('https://maps.example/nexo', false);

        // Ahmed updates the count; the page follows, with no deploy.
        Setting::where('key', 'google_review_count')->update(['value' => '251']);

        $this->get('/')->assertOk()->assertSee('aria-label="5.0 · 251 Google reviews"', false);
    }

    public function test_with_either_number_cleared_there_is_no_badge(): void
    {
        Setting::where('key', 'google_review_count')->delete();

        $this->get('/')->assertOk()->assertDontSee('data-google-rating', false);
    }

    public function test_a_rating_outside_one_to_five_is_no_rating(): void
    {
        Setting::where('key', 'google_rating')->update(['value' => '7']);

        $this->get('/')->assertOk()->assertDontSee('data-google-rating', false);
    }

    /** The badge sits above the cards, and the cards are the testimonials. */
    public function test_the_badge_comes_before_the_review_cards(): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        $badgeAt = strpos($body, 'data-google-rating');
        $cardsAt = strpos($body, 'data-reviews');

        $this->assertNotFalse($badgeAt);
        $this->assertNotFalse($cardsAt);
        $this->assertLessThan($cardsAt, $badgeAt, 'The rating badge is not above the reviews.');
    }

    public function test_the_five_reviews_show_in_the_order_given(): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        $first = strpos($body, 'Ahmed hooked me up with a clean taper fade');
        $last = strpos($body, 'attentive to my son&#039;s requests');

        $this->assertNotFalse($first);
        $this->assertNotFalse($last);
        $this->assertLessThan($last, $first);
        $this->assertSame(
            5,
            preg_match_all('#<figcaption[^>]*>\s*Google review\s*</figcaption>#', $body),
            'Expected five review cards, each signed "Google review".'
        );
    }

    public function test_the_video_section_waits_for_its_files(): void
    {
        // A clip whose files were never built is left out — and with none
        // left, the whole section.
        config(['site.design.videos' => [['video' => 'video/nope', 'poster' => 'posters/nope']]]);

        $this->get('/')->assertOk()->assertDontSee('Watch the');
    }

    // ---------- booking entry points ----------

    /** No control on the page opens anything; they all go to /book. */
    public function test_every_book_control_is_a_link_to_the_booking_page(): void
    {
        Service::create(['name' => 'Skin Fade', 'price' => 40]);
        Employee::factory()->published()->create(['name' => 'Omar Haddad']);

        $body = $this->get('/')->assertOk()->getContent();

        preg_match_all('/<(a|button)\b[^>]*class="[^"]*\bbook-now-btn\b[^"]*"[^>]*>/', $body, $controls);

        $this->assertNotEmpty($controls[0]);

        foreach ($controls[0] as $i => $tag) {
            $this->assertSame('a', $controls[1][$i], 'A booking control is a <button>, not a link: '.$tag);
            $this->assertMatchesRegularExpression(
                '#href="'.preg_quote(route('book'), '#').'(\?[^"]*)?"#',
                $tag,
                'A booking control does not link to /book: '.$tag
            );
        }
    }
}
