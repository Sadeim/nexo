<?php

namespace Tests\Feature\Frontend;

use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Models\EmployeeWeeklyHour;
use App\Models\Faq;
use App\Models\Section;
use App\Models\Service;
use App\Models\Setting;
use App\Models\ShopClosure;
use App\Models\Testimonial;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesUploads;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * Every public page, empty and full.
 *
 * "Renders with no data" is the promise that matters most on a site whose
 * content is edited by hand in a dashboard: a table emptied by mistake must
 * cost a section, never the page.
 */
class PublicPagesTest extends TestCase
{
    use FakesUploads;
    use RefreshDatabase;
    use SeedsShopHours;

    /** Tuesday 17 Nov 2026, 08:00. */
    private const NOW = '2026-11-17 08:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::NOW);
        $this->seedShopHours([
            0 => ['10:00', '16:00'],
            1 => ['09:00', '19:00'], 2 => ['09:00', '19:00'], 3 => ['09:00', '19:00'],
            4 => ['09:00', '19:00'], 5 => ['09:00', '19:00'],
            6 => ['09:00', '19:30'],
        ]);
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return [
            'home' => ['home'],
            'barbers' => ['barbers.index'],
            'services' => ['services'],
            'gallery' => ['gallery'],
            'contact' => ['contact'],
            'book' => ['book'],
        ];
    }

    private function fill(): Employee
    {
        foreach ([
            ['key' => 'phone', 'value' => '(224) 669-8063'],
            ['key' => 'address', 'value' => '15 E Miner St, Arlington Heights, IL 60004'],
            ['key' => 'email', 'value' => 'Nexobarbers@gmail.com'],
            ['key' => 'company_logo', 'value' => 'uploads/store/logo.svg'],
        ] as $row) {
            Setting::create($row);
        }

        Service::create(['name' => 'Skin Fade', 'price' => 40, 'duration_minutes' => 40, 'description' => 'Seamless blends.']);
        Service::create(['name' => 'Haircut & Beard', 'price' => 55, 'is_featured' => 1]);
        Work::create(['title' => 'Mid fade', 'slug' => 'mid-fade', 'image' => 'uploads/works/a.jpg', 'is_featured' => 1]);
        Work::create(['title' => 'Taper', 'slug' => 'taper', 'image' => 'uploads/works/b.jpg', 'is_featured' => 0]);
        Testimonial::create(['name' => 'Marcus R.', 'message' => 'Best fade in years.', 'rating' => 5]);
        Faq::create(['question' => 'Walk-ins?', 'answer' => 'When a chair is free.']);

        return Employee::factory()->published()->create(['name' => 'Omar Haddad', 'slug' => 'omar-haddad']);
    }

    // ---------- every page ----------

    #[DataProvider('pages')]
    public function test_the_page_renders_with_nothing_in_the_database(string $route): void
    {
        $this->get(route($route))->assertOk()->assertSee('</html>', false);
    }

    #[DataProvider('pages')]
    public function test_the_page_renders_with_everything_in_the_database(string $route): void
    {
        $this->fill();

        $this->get(route($route))
            ->assertOk()
            ->assertSee('(224) 669-8063');
    }

    public function test_the_barber_page_renders_with_and_without_a_bio_and_photo(): void
    {
        $bare = Employee::factory()->published()->create(['bio' => null, 'title' => null, 'photo_path' => null]);
        $full = Employee::factory()->published()->create(['photo_path' => 'uploads/barbers/x.webp', 'instagram' => 'cuts']);

        $this->get(route('barbers.show', $bare->slug))->assertOk()->assertSee('Barber');
        $this->get(route('barbers.show', $full->slug))->assertOk()->assertSee('uploads/barbers/x.webp', false);
    }

    // ---------- the 404 ----------

    public function test_an_unknown_address_gets_the_designed_404(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee('Wrong')
            ->assertSee('chair.')
            ->assertSee('href="'.route('book').'"', false)
            ->assertSee('href="'.route('home').'"', false);
    }

    /** An unpublished barber's old link lands on the same page, saying no more. */
    public function test_an_unknown_barber_gets_the_same_404(): void
    {
        $this->get(route('barbers.show', 'nobody'))
            ->assertNotFound()
            ->assertSee('Wrong');
    }

    // ---------- barbers ----------

    public function test_the_barbers_page_counts_its_barbers_in_words(): void
    {
        Employee::factory()->published()->count(6)->create();

        $this->get(route('barbers.index'))->assertOk()->assertSee('Six barbers, one standard.');
    }

    public function test_a_barber_who_is_in_today_shows_the_next_opening(): void
    {
        $omar = $this->fill();

        $this->get(route('barbers.show', $omar->slug))
            ->assertOk()
            ->assertSee('data-barber-today="in"', false)
            ->assertSee('In today, 9 am – 7 pm.')
            // The first time /book would offer him today.
            ->assertSee('Next opening 9:00 AM.');
    }

    public function test_a_barber_who_is_off_today_says_when_he_is_back(): void
    {
        $omar = $this->fill();

        EmployeeDayOverride::create([
            'employee_id' => $omar->id,
            'date' => '2026-11-17',
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $this->get(route('barbers.show', $omar->slug))
            ->assertOk()
            ->assertSee('Off today', false)
            ->assertSee('data-barber-today="off"', false)
            ->assertSee('Back tomorrow.');
    }

    public function test_back_on_skips_his_days_off(): void
    {
        $omar = $this->fill();

        // Off Tuesdays and Wednesdays every week.
        foreach ([2, 3] as $weekday) {
            EmployeeWeeklyHour::create(['employee_id' => $omar->id, 'weekday' => $weekday, 'is_off' => true]);
        }

        $this->get(route('barbers.show', $omar->slug))
            ->assertOk()
            ->assertSee('Back Thursday.');
    }

    public function test_on_a_closed_day_the_shop_is_closed_not_the_barber(): void
    {
        $omar = $this->fill();
        ShopClosure::create(['date' => '2026-11-17', 'note' => 'Staff training']);

        $this->get(route('barbers.show', $omar->slug))
            ->assertOk()
            ->assertSee('The shop is closed today.')
            ->assertSee('Omar is in tomorrow.')
            ->assertDontSee('Off today');
    }

    public function test_a_fully_booked_day_says_so(): void
    {
        $omar = $this->fill();

        // Every time today is past: it is now 7 PM.
        $this->travelTo('2026-11-17 19:30:00');

        $this->get(route('barbers.show', $omar->slug))
            ->assertOk()
            ->assertSee('No openings left today — in again tomorrow.');
    }

    // ---------- services & gallery ----------

    public function test_the_services_page_lists_services_and_packages(): void
    {
        $this->fill();

        $this->get(route('services'))
            ->assertOk()
            ->assertSee('Skin Fade')
            ->assertSee('40 min')
            ->assertSee('Packages')
            ->assertSee('$55');
    }

    /**
     * The old gallery left out the featured works (they were the homepage's).
     * The homepage now shows a handful and links here, so this shows them all.
     */
    public function test_the_gallery_shows_every_work_with_a_photo(): void
    {
        $this->fakeUpload('uploads/works/a.jpg');
        $this->fakeUpload('uploads/works/b.jpg');
        $this->fill();

        $this->get(route('gallery'))
            ->assertOk()
            ->assertSee('-a.webp', false)
            ->assertSee('-b.webp', false)
            // …and the design's photos for the places that are left.
            ->assertSee('frontend_assets/media/photos/', false);
    }

    // ---------- contact ----------

    /**
     * The hours are ShopSettings', not the old free-text fields — which can
     * say whatever somebody once typed into them.
     */
    public function test_contact_reads_the_hours_from_the_shop_settings(): void
    {
        $this->fill();
        Setting::create(['key' => 'hours_part1', 'value' => 'Mon-Sun 6am-midnight']);

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('Monday – Friday')
            ->assertSee('9 am – 7 pm')
            ->assertDontSee('6am-midnight');
    }

    public function test_contact_keeps_the_message_form_and_its_endpoint(): void
    {
        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('action="'.route('contact.submit').'"', false)
            ->assertSee('name="subject"', false)
            ->assertSee('frontend_assets/js/contact.js', false);
    }

    public function test_directions_go_to_the_place_itself(): void
    {
        $this->fill();

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('destination_place_id='.config('site.google.place_id'), false);
    }

    public function test_contact_photos_are_the_designs_until_the_shop_uploads_one(): void
    {
        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('frontend_assets/media/photos/p17-', false)
            ->assertDontSee('data-source="cms"', false);

        Section::create(['key' => 'contact_page', 'image' => $this->fakeUpload('uploads/sections/contact.jpg'), 'is_active' => 1]);

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('-contact.webp', false)
            ->assertSee('data-source="cms"', false);
    }
}
