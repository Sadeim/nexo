<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\File;

/**
 * Real files under uploads/, in a throwaway public directory.
 *
 * A CMS image only counts as the shop's upload when the file is actually
 * there (App\Support\SiteImage::upload), so a test of "the upload replaces
 * the design's photo" needs a real one. It is written to a temporary public/
 * — never the working tree — with the real frontend_assets linked in, so
 * stylesheet and script fingerprints are exactly what they are in the app.
 */
trait FakesUploads
{
    private ?string $scratchPublic = null;

    /** A real JPEG at public/<relative>; returns the stored-path form, "/uploads/…". */
    protected function fakeUpload(string $relative, int $width = 800, int $height = 600): string
    {
        $relative = ltrim($relative, '/');

        if ($this->scratchPublic === null) {
            $this->scratchPublic = sys_get_temp_dir().'/nexo-public-'.bin2hex(random_bytes(4));
            File::makeDirectory($this->scratchPublic, 0755, true);
            symlink(base_path('public/frontend_assets'), $this->scratchPublic.'/frontend_assets');
            $this->app->usePublicPath($this->scratchPublic);

            $dir = $this->scratchPublic;
            $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dir));
        }

        $file = $this->scratchPublic.'/'.$relative;
        File::ensureDirectoryExists(dirname($file));

        $image = imagecreatetruecolor($width, $height);
        for ($x = 0; $x < $width; $x += 8) {
            imagefilledrectangle($image, $x, 0, $x + 7, $height, imagecolorallocate($image, ($x * 5) % 255, ($x * 3) % 255, 90));
        }
        imagejpeg($image, $file, 80);
        imagedestroy($image);

        return '/'.$relative;
    }
}
