<?php

namespace Tests\Feature\Frontend;

use App\Models\Admin;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Testimonial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\SeedsAccessControl;
use Tests\TestCase;

/**
 * The five Google reviews and the rating they sit under — plain rows, put
 * there by a migration, edited from the dashboard. No Google integration.
 */
class GoogleReviewsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsAccessControl;

    private const MIGRATION = 'database/migrations/2026_11_14_110000_add_google_reviews_and_rating_settings.php';

    private function migration(): object
    {
        return require base_path(self::MIGRATION);
    }

    // ---------- what the migration puts in ----------

    public function test_the_five_reviews_are_ordinary_testimonials(): void
    {
        $reviews = Testimonial::orderBy('id')->get();

        $this->assertCount(5, $reviews);

        foreach ($reviews as $review) {
            $this->assertSame('Google review', $review->name);
            $this->assertSame(5, (int) $review->rating);
            $this->assertNull($review->photo);
            $this->assertNull($review->position);
        }

        $this->assertStringStartsWith('Great experience at this barbershop. Ahmed hooked me up', $reviews->first()->message);
        $this->assertStringEndsWith('will be coming back!', $reviews->last()->message);
    }

    public function test_the_rating_and_count_are_settings(): void
    {
        $this->assertSame('5.0', Setting::where('key', 'google_rating')->value('value'));
        $this->assertSame('243', Setting::where('key', 'google_review_count')->value('value'));
    }

    /** Run twice — a re-run, a restored backup — and nothing is doubled. */
    public function test_running_it_again_adds_nothing(): void
    {
        $this->migration()->up();

        $this->assertSame(5, Testimonial::count());
        $this->assertSame(1, Setting::where('key', 'google_rating')->count());
        $this->assertSame(1, Setting::where('key', 'google_review_count')->count());
    }

    /** A count Ahmed has since updated is his, and stays. */
    public function test_it_never_puts_back_a_number_he_changed(): void
    {
        Setting::where('key', 'google_review_count')->update(['value' => '260']);

        $this->migration()->up();

        $this->assertSame('260', Setting::where('key', 'google_review_count')->value('value'));
    }

    /** Down takes back only what is still exactly as it went in. */
    public function test_rolling_back_keeps_what_he_edited(): void
    {
        $edited = Testimonial::orderBy('id')->first();
        $edited->update(['message' => 'Ahmed is the best, edited by hand.']);
        Setting::where('key', 'google_review_count')->update(['value' => '260']);
        Testimonial::create(['name' => 'Walk-in', 'message' => 'Typed in the dashboard.', 'rating' => 5]);

        $this->migration()->down();

        $this->assertEqualsCanonicalizing(
            ['Ahmed is the best, edited by hand.', 'Typed in the dashboard.'],
            Testimonial::pluck('message')->all()
        );
        $this->assertNull(Setting::where('key', 'google_rating')->value('value'));
        $this->assertSame('260', Setting::where('key', 'google_review_count')->value('value'));
    }

    // ---------- the dashboard ----------

    private function owner(): Admin
    {
        $this->seedAccessControl();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Admin::create([
            'name' => 'Owner',
            'email' => 'owner_'.uniqid().'@nexo.local',
            'password' => Hash::make('Password123'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::where('name', 'admin')->where('guard_name', 'admin')->firstOrFail());

        return $admin;
    }

    public function test_the_settings_page_offers_both_numbers(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('name="google_rating"', false)
            ->assertSee('name="google_review_count"', false)
            ->assertSee('value="243"', false);
    }

    public function test_ahmed_can_update_the_count_from_settings(): void
    {
        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.settings.update'), ['google_rating' => '4.9', 'google_review_count' => '251'])
            ->assertOk();

        $this->assertSame('4.9', Setting::where('key', 'google_rating')->value('value'));
        $this->assertSame('251', Setting::where('key', 'google_review_count')->value('value'));

        $this->get('/')->assertOk()->assertSee('aria-label="4.9 · 251 Google reviews"', false);
    }

    public function test_the_settings_page_refuses_a_rating_google_could_not_give(): void
    {
        // The dashboard's own convention for a refusal: 200, status false,
        // and the first message (BaseRequest::failedValidation).
        $this->actingAs($this->owner(), 'admin')
            ->postJson(route('admin.settings.update'), ['google_rating' => '6'])
            ->assertOk()
            ->assertJson(['status' => false]);

        $this->assertSame('5.0', Setting::where('key', 'google_rating')->value('value'));
    }

    /** "Editable from the existing dashboard CRUD like any other." */
    public function test_the_reviews_are_listed_in_the_dashboards_testimonials(): void
    {
        $owner = $this->owner();

        // The Testimonials screens sit behind their own permissions, as every
        // CMS screen does; the owner's role carries them on production.
        foreach (['view', 'edit'] as $type) {
            $permission = \App\Models\Permission::firstOrCreate(
                ['name' => $type.'_testimonials', 'guard_name' => 'admin'],
                ['name_key' => $type, 'parent' => 'testimonials']
            );
            $owner->roles->first()->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $review = Testimonial::orderBy('id')->firstOrFail();

        $this->actingAs($owner, 'admin')
            ->getJson(route('admin.testimonials.datatable').'?draw=1&start=0&length=10')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Google review']);

        $this->actingAs($owner, 'admin')
            ->get(route('admin.testimonials.edit', $review->id))
            ->assertOk()
            ->assertSee('Ahmed hooked me up');
    }
}
