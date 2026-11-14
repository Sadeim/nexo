<?php

namespace Tests\Feature\Frontend;

use App\Models\Employee;
use App\Models\Slider;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesUploads;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * The Claude Design project's photos, video and music, used for real.
 *
 * Three promises. Every file a page can ask for was built and is in the
 * manifest, with the fingerprint its URL carries. A slot shows the design's
 * photo until the shop uploads its own, and then the upload. And the video
 * section is posters first — no video in the HTML at all.
 */
class DesignMediaTest extends TestCase
{
    use FakesUploads;
    use RefreshDatabase;
    use SeedsShopHours;

    protected function setUp(): void
    {
        parent::setUp();

        Media::flush();
        $this->travelTo('2026-11-18 08:00:00');
        $this->seedShopHours([3 => ['09:00', '19:00']]);
    }

    protected function tearDown(): void
    {
        Media::flush();

        parent::tearDown();
    }

    // ---------- the manifest ----------

    /** @return list<string> every id config/site.php's design map names */
    private static function referencedIds(array $node): array
    {
        $ids = [];

        foreach ($node as $value) {
            if (is_array($value)) {
                $ids = array_merge($ids, self::referencedIds($value));
            } elseif (is_string($value) && preg_match('#^[a-z]+/[\w-]+$#', $value)) {
                $ids[] = $value;
            }
        }

        return $ids;
    }

    public function test_every_asset_the_pages_reference_is_in_the_manifest(): void
    {
        $ids = array_unique(self::referencedIds(config('site.design')));

        $this->assertNotEmpty($ids);

        foreach ($ids as $id) {
            $this->assertTrue(Media::has($id), "config/site.php names $id, which is not in resources/media/manifest.json");
        }
    }

    public function test_every_file_in_the_manifest_exists_with_the_fingerprint_it_is_served_with(): void
    {
        $assets = Media::assets();
        $this->assertNotEmpty($assets, 'resources/media/manifest.json is missing or empty — run php artisan media:build');

        foreach ($assets as $id => $asset) {
            $files = $asset['type'] === 'image' ? array_values($asset['files']) : [$asset];

            foreach ($files as $file) {
                $path = public_path(Media::DIR.'/'.$file['path']);
                $this->assertFileExists($path, "$id: {$file['path']}");
                $this->assertSame(substr(md5_file($path), 0, 8), $file['v'], "$id: {$file['path']} changed since media:build");
            }
        }
    }

    public function test_every_design_original_was_built(): void
    {
        foreach (glob(resource_path('media/design/*/*.jpg')) as $original) {
            $id = basename(dirname($original)).'/'.pathinfo($original, PATHINFO_FILENAME);
            $this->assertTrue(Media::has($id), "$id is in resources/media/design but not built — run php artisan media:build");
        }
    }

    public function test_design_images_are_webp_and_never_wider_than_their_original(): void
    {
        foreach (Media::assets() as $id => $asset) {
            if ($asset['type'] !== 'image') {
                continue;
            }

            foreach ($asset['files'] as $width => $file) {
                $this->assertStringEndsWith('.webp', $file['path']);
                $this->assertLessThanOrEqual($asset['width'], (int) $width, "$id is built wider than it is");
            }
        }
    }

    // ---------- the precedence, on the hero ----------

    public function test_the_hero_is_the_designs_photo_until_the_shop_uploads_one(): void
    {
        // No slider at all: the design's.
        $this->assertHeroFrom('design', 'frontend_assets/media/photos/p04-');

        // A theme's demo path, and an upload whose file is gone: still empty.
        $slider = Slider::create(['title' => 'Hero', 'image' => 'frontend_assets/images/slider-demo.png']);
        $this->assertHeroFrom('design', 'frontend_assets/media/photos/p04-');

        $slider->update(['image' => '/uploads/store/sliders/gone.png']);
        $this->assertHeroFrom('design', 'frontend_assets/media/photos/p04-');

        // A real upload replaces it.
        $slider->update(['image' => $this->fakeUpload('uploads/store/sliders/ours.jpg', 1600, 1000)]);
        $this->assertHeroFrom('cms', '-ours.webp');
    }

    private function assertHeroFrom(string $source, string $needle): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<img[^>]*fetchpriority="high"[^>]*>#s', $body);
        preg_match('#<img[^>]*fetchpriority="high"[^>]*>#s', $body, $hero);

        $this->assertStringContainsString('data-source="'.$source.'"', $hero[0]);
        $this->assertStringContainsString($needle, $hero[0]);
    }

    // ---------- barbers ----------

    public function test_a_barber_photo_set_from_the_design_is_served_at_its_sizes(): void
    {
        Employee::factory()->published()->create([
            'name' => 'Kate', 'slug' => 'kate',
            'photo_path' => 'frontend_assets/media/barbers/kate-960.webp',
        ]);

        $this->get(route('barbers.index'))
            ->assertOk()
            ->assertSee('data-source="design"', false)
            ->assertSee('frontend_assets/media/barbers/kate-320.webp?v=', false)
            ->assertSee('alt="Kate"', false);
    }

    // ---------- videos ----------

    public function test_the_video_section_is_posters_with_no_video_in_the_html(): void
    {
        $clips = config('site.design.videos');
        $this->assertCount(4, $clips, 'The design draws four clips.');

        $body = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('id="videos"', $body);
        $this->assertSame(4, substr_count($body, 'data-video="'));

        foreach ($clips as $clip) {
            // The clip's URL, fingerprinted, waiting in data-video…
            $this->assertStringContainsString('data-video="'.Media::fileUrl($clip['video']).'"', $body);
            // …over its poster.
            $this->assertStringContainsString(Media::DIR.'/'.$clip['poster'].'-464.webp', $body);
        }

        // No <video> until site.js decides there should be one, and every
        // poster lazy: on a phone this section costs four small images.
        $this->assertStringNotContainsString('<video', $body);
        preg_match_all('#data-video="[^"]+">\s*<img[^>]*>#s', $body, $posters);
        $this->assertCount(4, $posters[0]);
        foreach ($posters[0] as $poster) {
            $this->assertStringContainsString('loading="lazy"', $poster);
        }

        // The gallery page draws the same clips.
        $this->assertSame(4, substr_count($this->get(route('gallery'))->getContent(), 'data-video="'));
    }

    public function test_a_clip_whose_files_were_never_built_is_left_out(): void
    {
        config(['site.design.videos' => [
            ['video' => 'video/v1', 'poster' => 'posters/v1'],
            ['video' => 'video/nope', 'poster' => 'posters/v2'],
        ]]);

        $this->assertSame(1, substr_count($this->get('/')->getContent(), 'data-video="'));
    }
}
