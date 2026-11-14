<?php

namespace Tests\Feature\Data;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The two data migrations that came with the design's media: the theme's
 * demo images out of the CMS, and the design's barber profiles in.
 *
 * Both run on production data by exact value, so each is tested the same
 * way: on a copy of the rows as production had them, it changes exactly
 * those; it is safe to run twice; it never touches a row somebody has
 * edited since; and down() puts everything back.
 */
class DesignDataMigrationsTest extends TestCase
{
    use RefreshDatabase;

    private function migration(string $name): object
    {
        return require database_path('migrations/'.$name.'.php');
    }

    // ---------- the theme's demo images ----------

    private function seedTheTheme(): void
    {
        $now = '2026-01-31 13:38:10';

        DB::table('sliders')->insert(['id' => 1, 'title' => '- NEXO BARBERSHOP -', 'image' => '/uploads/store/sliders/6986fe6802d24.png', 'order' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('abouts')->insert(['id' => 1, 'title' => 'About', 'image1' => '/uploads/store/about/697f266a2c72d.jpg', 'image2' => 'frontend_assets/images/about-img-2.jpg', 'tab1_title' => 'a', 'tab1_content' => 'a', 'tab2_title' => 'b', 'tab2_content' => 'b', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sections')->insert(['id' => 18, 'key' => 'contact_page', 'image' => '/uploads/store/sections/697f36129c2aa.jpg', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sections')->insert(['id' => 16, 'key' => 'about_page', 'image' => 'about.jpg', 'created_at' => $now, 'updated_at' => $now]);

        foreach ([1 => 'Haircut', 2 => 'Beard Trim & Lineup', 3 => 'Senior 65+ Haircut', 4 => 'Kids under 13 Haircut'] as $id => $name) {
            DB::table('services')->insert(['id' => $id, 'name' => $name, 'price' => 30, 'image' => "frontend_assets/images/icon-service-$id.svg", 'created_at' => $now, 'updated_at' => $now]);
        }

        // Two of the theme's works, and the shop's own.
        DB::table('works')->insert(['id' => 8, 'title' => 'Fire Up Your Motivation', 'slug' => 'fire-up-your-motivation-3992', 'image' => '/uploads/store/works/697f2c14204f2.jpg', 'is_featured' => 1, 'created_at' => '2026-02-01 10:28:40', 'updated_at' => '2026-02-01 10:33:56']);
        DB::table('works')->insert(['id' => 12, 'title' => 'gallery 1', 'slug' => 'gallery-1-6711', 'image' => '/uploads/store/works/697f2e8a31c0d.jpg', 'is_featured' => 0, 'created_at' => '2026-02-01 10:44:26', 'updated_at' => '2026-02-01 10:44:26']);
        DB::table('works')->insert(['id' => 19, 'title' => 'Low taper fade', 'slug' => 'low-taper-fade', 'image' => '/uploads/store/works/69aed82950706.jpeg', 'is_featured' => 0, 'created_at' => '2026-03-09 14:24:41', 'updated_at' => '2026-03-09 14:24:41']);
    }

    public function test_the_themes_images_are_emptied_and_the_shops_own_kept(): void
    {
        $this->seedTheTheme();
        $migration = $this->migration('2026_11_15_090000_clear_theme_seed_images');

        $migration->up();
        $migration->up(); // twice: nothing more happens

        $this->assertSame('', DB::table('sliders')->value('image'));
        $this->assertSame('', DB::table('abouts')->value('image1'));
        $this->assertNull(DB::table('abouts')->value('image2'));
        $this->assertNull(DB::table('sections')->where('id', 18)->value('image'));
        $this->assertSame(0, DB::table('services')->whereNotNull('image')->count());
        $this->assertSame([19], DB::table('works')->pluck('id')->all(), 'Only the shop\'s own work is left.');

        // Not one of the slots: left as it was.
        $this->assertSame('about.jpg', DB::table('sections')->where('id', 16)->value('image'));
    }

    public function test_a_slot_the_shop_has_changed_since_is_left_alone(): void
    {
        $this->seedTheTheme();
        DB::table('sliders')->where('id', 1)->update(['image' => '/uploads/store/sliders/our-own.jpg']);
        DB::table('services')->where('id', 2)->update(['image' => '/uploads/store/services/beard.jpg']);
        DB::table('works')->where('id', 8)->update(['image' => '/uploads/store/works/replaced.jpg']);

        $this->migration('2026_11_15_090000_clear_theme_seed_images')->up();

        $this->assertSame('/uploads/store/sliders/our-own.jpg', DB::table('sliders')->value('image'));
        $this->assertSame('/uploads/store/services/beard.jpg', DB::table('services')->where('id', 2)->value('image'));
        $this->assertTrue(DB::table('works')->where('id', 8)->exists());
    }

    public function test_down_puts_the_theme_back(): void
    {
        $this->seedTheTheme();
        $before = $this->snapshot();
        $migration = $this->migration('2026_11_15_090000_clear_theme_seed_images');

        $migration->up();
        $migration->down();

        // Every work the migration knows comes back; the two seeded here are
        // exactly as they were.
        $after = $this->snapshot();
        $this->assertSame($before['fields'], $after['fields']);
        foreach ($before['works'] as $id => $row) {
            $this->assertSame($row, $after['works'][$id] ?? null, "work $id");
        }
    }

    private function snapshot(): array
    {
        return [
            'fields' => [
                DB::table('sliders')->value('image'),
                DB::table('abouts')->value('image1'),
                DB::table('abouts')->value('image2'),
                DB::table('sections')->where('id', 18)->value('image'),
                DB::table('services')->orderBy('id')->pluck('image')->all(),
            ],
            'works' => DB::table('works')->orderBy('id')->get()
                ->mapWithKeys(fn ($row) => [$row->id => (array) $row])->all(),
        ];
    }

    // ---------- the design's barber profiles ----------

    public function test_the_designs_profiles_land_on_the_matching_barbers_only(): void
    {
        $kate = Employee::factory()->create(['name' => 'Kate', 'slug' => 'kate', 'title' => null, 'photo_path' => null]);
        $eddie = Employee::factory()->create(['name' => 'EDDIE', 'slug' => 'eddie', 'title' => 'Master barber', 'bio' => null, 'photo_path' => '/uploads/store/barbers/6af1d675b64d0.webp']);
        $ali = Employee::factory()->create(['name' => 'ALI', 'slug' => 'ali', 'title' => 'Barber', 'photo_path' => null]);
        $medhi = Employee::factory()->create(['name' => 'MEDHI', 'slug' => 'medhi', 'title' => null, 'photo_path' => null, 'public_profile' => false]);
        $count = Employee::count();

        $migration = $this->migration('2026_11_15_090100_apply_design_barber_profiles');
        $migration->up();
        $migration->up();

        $this->assertSame('frontend_assets/media/barbers/kate-960.webp', $kate->fresh()->photo_path);
        $this->assertSame('Barber', $kate->fresh()->title);
        $this->assertSame('Owner & Master Barber', $eddie->fresh()->title);
        $this->assertStringStartsWith('Eddie is the master barber at Nexo.', $eddie->fresh()->bio);
        $this->assertSame('/uploads/store/barbers/6af1d675b64d0.webp', $eddie->fresh()->photo_path, 'Eddie keeps his own photo.');

        // No design portrait: initials, untouched.
        $this->assertNull($ali->fresh()->photo_path);

        // MEDHI is the design's Mehdi: spelled its way, portrait, title — and
        // still hidden.
        $mehdi = $medhi->fresh();
        $this->assertSame('Mehdi', $mehdi->name);
        $this->assertSame('medhi', $mehdi->slug);
        $this->assertSame('frontend_assets/media/barbers/mehdi-820.webp', $mehdi->photo_path);
        $this->assertSame('Barber', $mehdi->title);
        $this->assertFalse((bool) $mehdi->public_profile);
        $this->assertFileExists(public_path('frontend_assets/media/barbers/mehdi-820.webp'));

        // Nobody created (no Muse).
        $this->assertSame($count, Employee::count());

        // The portrait it points at is a file the site actually has.
        $this->assertFileExists(public_path('frontend_assets/media/barbers/kate-960.webp'));
    }

    public function test_down_puts_medhi_back_as_he_was(): void
    {
        $medhi = Employee::factory()->create(['name' => 'MEDHI', 'slug' => 'medhi', 'title' => null, 'photo_path' => null]);
        $migration = $this->migration('2026_11_15_090100_apply_design_barber_profiles');

        $migration->up();
        $migration->down();

        $back = $medhi->fresh();
        $this->assertSame('MEDHI', $back->name);
        $this->assertNull($back->photo_path);
        $this->assertNull($back->title);
    }

    public function test_a_profile_the_shop_has_edited_is_left_alone_and_down_undoes_only_its_own(): void
    {
        $kate = Employee::factory()->create(['name' => 'Kate', 'slug' => 'kate', 'title' => 'Senior barber', 'photo_path' => null]);
        $eddie = Employee::factory()->create(['name' => 'EDDIE', 'slug' => 'eddie', 'title' => 'Master barber', 'bio' => 'Written by Eddie.']);

        $migration = $this->migration('2026_11_15_090100_apply_design_barber_profiles');
        $migration->up();

        $this->assertSame('Senior barber', $kate->fresh()->title);
        $this->assertSame('Written by Eddie.', $eddie->fresh()->bio);

        $migration->down();

        $this->assertNull($kate->fresh()->photo_path);
        $this->assertSame('Senior barber', $kate->fresh()->title);
        $this->assertSame('Master barber', $eddie->fresh()->title);
        $this->assertSame('Written by Eddie.', $eddie->fresh()->bio);
    }
}
