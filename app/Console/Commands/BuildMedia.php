<?php

namespace App\Console\Commands;

use App\Support\Media;
use App\Support\Picture;
use Illuminate\Console\Command;

/**
 * Build the public site's own media: the Claude Design project's photos,
 * portraits and video posters as WebP at the widths the pages draw them,
 * plus the manifest the pages read them through.
 *
 *   resources/media/design/<group>/<name>.jpg     originals, committed
 *   public/frontend_assets/media/<group>/<name>-<w>.webp
 *   public/frontend_assets/media/{video,audio}/…  committed as-is
 *   resources/media/manifest.json                 what exists, its size, its fingerprint
 *
 * Run on a laptop after adding or replacing a design file; the output is
 * committed. deploy.sh never runs this — it only copies public/ — so the
 * server needs neither GD time nor a writable public/ for it.
 *
 * The fingerprint in the manifest is the same eight characters of md5 that
 * App\Support\Asset puts on every other static file, worked out once here
 * instead of on every page view.
 */
class BuildMedia extends Command
{
    protected $signature = 'media:build';

    protected $description = 'Build the design media (WebP sizes, video, audio) and its manifest';

    /** The widths a design photo is made at, capped at its own width. */
    private const WIDTHS = [320, 640, 960, 1280, 1600];

    public function handle(): int
    {
        $source = resource_path('media/design');
        $public = public_path(Media::DIR);
        $assets = [];

        foreach (glob($source.'/*/*.{jpg,jpeg,png}', GLOB_BRACE) as $file) {
            $group = basename(dirname($file));
            $name = pathinfo($file, PATHINFO_FILENAME);
            $id = $group.'/'.$name;

            [$width, $height] = getimagesize($file);
            $widths = array_values(array_filter(self::WIDTHS, fn ($w) => $w < $width));
            $widths[] = min($width, max(self::WIDTHS));

            $files = [];
            foreach (array_unique($widths) as $w) {
                $relative = $group.'/'.$name.'-'.$w.'.webp';
                $target = $public.'/'.$relative;

                if (! is_dir(dirname($target))) {
                    mkdir(dirname($target), 0755, true);
                }

                file_put_contents($target, Picture::encodeWebp($file, $w));
                $files[(string) $w] = ['path' => $relative, 'v' => $this->fingerprint($target), 'bytes' => filesize($target)];
            }

            $assets[$id] = [
                'type' => 'image',
                'width' => $width,
                'height' => $height,
                'files' => $files,
            ];

            $this->line(sprintf('  %-18s %4dx%-4d  %s', $id, $width, $height, implode(', ', array_keys($files))));
        }

        // Video and audio are served exactly as supplied.
        foreach (['video' => 'mp4', 'audio' => 'mp3'] as $group => $extension) {
            foreach (glob($public.'/'.$group.'/*.'.$extension) as $file) {
                $id = $group.'/'.pathinfo($file, PATHINFO_FILENAME);
                $assets[$id] = [
                    'type' => $group,
                    'path' => $group.'/'.basename($file),
                    'v' => $this->fingerprint($file),
                    'bytes' => filesize($file),
                ];
                $this->line(sprintf('  %-18s %s  %d KB', $id, $group, filesize($file) / 1024));
            }
        }

        ksort($assets);

        file_put_contents(
            resource_path('media/manifest.json'),
            json_encode(['assets' => $assets], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"
        );

        $this->info(count($assets).' assets in resources/media/manifest.json');

        return self::SUCCESS;
    }

    private function fingerprint(string $file): string
    {
        return substr(md5_file($file), 0, 8);
    }
}
