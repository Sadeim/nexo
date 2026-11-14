<?php

namespace Tests\Feature\Frontend;

use App\Support\Picture;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Resized WebP copies of dashboard uploads.
 *
 * Run against a throwaway public directory, so the suite never writes into
 * the working tree's uploads.
 */
class PictureTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();

        $this->public = sys_get_temp_dir().'/nexo-picture-'.bin2hex(random_bytes(4));
        File::makeDirectory($this->public.'/uploads/store/sliders', 0755, true);
        $this->app->usePublicPath($this->public);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->public);

        parent::tearDown();
    }

    /** A real PNG of the given size, with enough detail not to compress to nothing. */
    private function png(string $relative, int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        for ($x = 0; $x < $width; $x += 4) {
            imagefilledrectangle($image, $x, 0, $x + 3, $height, imagecolorallocate($image, ($x * 7) % 255, ($x * 3) % 255, ($x * 11) % 255));
        }
        imagepng($image, $this->public.'/'.$relative);
        imagedestroy($image);

        return $relative;
    }

    public function test_a_large_upload_becomes_a_smaller_webp(): void
    {
        $this->png('uploads/store/sliders/hero.png', 2000, 1200);

        $url = Picture::url('/uploads/store/sliders/hero.png', 800);

        $this->assertStringContainsString('/uploads/derived/800/', $url);
        $this->assertStringEndsWith('-hero.webp', $url);

        $file = $this->public.'/'.ltrim(parse_url($url, PHP_URL_PATH), '/');
        $this->assertFileExists($file);

        [$width, , $type] = getimagesize($file);
        $this->assertSame(800, $width);
        $this->assertSame(IMAGETYPE_WEBP, $type);
    }

    public function test_a_small_upload_is_never_enlarged(): void
    {
        $this->png('uploads/store/sliders/tiny.png', 300, 200);

        $url = Picture::url('uploads/store/sliders/tiny.png', 1600);
        [$width] = getimagesize($this->public.'/'.ltrim(parse_url($url, PHP_URL_PATH), '/'));

        $this->assertSame(300, $width);
    }

    public function test_it_is_made_once_and_rebuilt_when_the_source_changes(): void
    {
        $this->png('uploads/store/sliders/hero.png', 1200, 800);

        $first = Picture::derive('uploads/store/sliders/hero.png', 640);
        $made = filemtime($this->public.'/'.$first);

        // Asked again: the same file, untouched.
        clearstatcache();
        $this->assertSame($first, Picture::derive('uploads/store/sliders/hero.png', 640));
        $this->assertSame($made, filemtime($this->public.'/'.$first));

        // The upload replaced in place since the copy was made — simulated by
        // backdating the copy, since a rebuild is stamped with the real time.
        touch($this->public.'/'.$first, $made - 60);
        clearstatcache();
        Picture::derive('uploads/store/sliders/hero.png', 640);
        clearstatcache();

        $this->assertGreaterThanOrEqual(
            filemtime($this->public.'/uploads/store/sliders/hero.png'),
            filemtime($this->public.'/'.$first),
            'A copy older than its upload was served instead of rebuilt.'
        );
    }

    /** Anything it cannot resize is served exactly as before. */
    public function test_what_it_cannot_resize_falls_back_to_the_original(): void
    {
        File::put($this->public.'/uploads/store/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $this->assertSame(asset('uploads/store/logo.svg'), Picture::url('uploads/store/logo.svg', 400));
        $this->assertSame(asset('uploads/store/missing.jpg'), Picture::url('uploads/store/missing.jpg', 400));
        $this->assertSame('https://cdn.example/x.jpg', Picture::url('https://cdn.example/x.jpg', 400));
        $this->assertNull(Picture::url(null, 400));
    }

    /** Only the dashboard's uploads — never a path a setting happens to name. */
    public function test_it_only_reads_uploads(): void
    {
        $this->assertNull(Picture::derive('../.env', 400));
        $this->assertSame(asset('frontend_assets/img.png'), Picture::url('frontend_assets/img.png', 400));
        $this->assertSame(asset('uploads/../../.env'), Picture::url('uploads/../../.env', 400));
        $this->assertDirectoryDoesNotExist($this->public.'/uploads/derived');
    }

    /** A corrupt file costs nothing but the resize. */
    public function test_a_file_it_cannot_read_falls_back_quietly(): void
    {
        File::put($this->public.'/uploads/store/sliders/broken.jpg', 'not a jpeg at all');

        $this->assertSame(asset('uploads/store/sliders/broken.jpg'), Picture::url('uploads/store/sliders/broken.jpg', 400));
    }

    public function test_srcset_lists_only_the_widths_it_could_make(): void
    {
        $this->png('uploads/store/sliders/hero.png', 1000, 600);

        $set = Picture::srcset('uploads/store/sliders/hero.png', [320, 640]);

        $this->assertMatchesRegularExpression('#/uploads/derived/320/[^ ]+ 320w, .*/uploads/derived/640/[^ ]+ 640w#', $set);
        $this->assertNull(Picture::srcset('uploads/store/sliders/missing.png', [320, 640]));
    }
}
