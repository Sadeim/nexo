<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Intervention\Image\Facades\Image;

/**
 * A CMS image at the size a page actually shows it, as WebP.
 *
 * The dashboard stores uploads byte-for-byte (SaveImageTrait::uploadImage),
 * so the homepage's hero was a 1.7 MB PNG and the about photos were 200 KB
 * JPEGs drawn at a third of their width. This makes the smaller copy the
 * page needs — once, the first time anybody asks — and serves that.
 *
 * WHERE: uploads/derived/<width>/…, beside the uploads themselves, because
 * that is the one place on this host that is both writable by the app and
 * served by the web server (the document root is a sibling of the app, and
 * uploads/ already lives in it).
 *
 * NEVER THROWS, NEVER BLOCKS A PAGE ON A BAD FILE. Anything it cannot do — a
 * remote URL, an SVG, a missing source, a GD failure, a read-only disk — and
 * the page gets the original URL, exactly as it did before this existed.
 *
 * STALENESS: a derivative older than its source is rebuilt, so replacing an
 * upload in place still changes what the page shows. A new upload has a new
 * file name anyway (uniqid), which is a new derivative and a new URL — the
 * seven-day CDN cache never sees a changed file under an old name.
 */
class Picture
{
    private const QUALITY = 72;

    private const RESIZABLE = ['jpg', 'jpeg', 'png', 'webp'];

    public static function url(?string $path, int $width): ?string
    {
        if (blank($path)) {
            return null;
        }

        $relative = self::localPath($path);

        if ($relative === null) {
            // A full URL to somewhere else: nothing to resize.
            return asset($path);
        }

        $derived = self::derive($relative, $width);

        return asset($derived ?? $relative);
    }

    /**
     * "w1, w2" srcset for one image. Widths whose derivative could not be made
     * are left out rather than pointing at the full-size original twice.
     *
     * @param  list<int>  $widths
     */
    public static function srcset(?string $path, array $widths): ?string
    {
        $relative = self::localPath((string) $path);

        if ($relative === null) {
            return null;
        }

        $entries = [];

        foreach ($widths as $width) {
            $derived = self::derive($relative, $width);
            if ($derived) {
                $entries[] = asset($derived).' '.$width.'w';
            }
        }

        return $entries ? implode(', ', $entries) : null;
    }

    /**
     * The derivative's public path, made if need be — or null when it cannot
     * be made, in which case the caller serves the original.
     */
    public static function derive(string $relative, int $width): ?string
    {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

        if (! in_array($extension, self::RESIZABLE, true) || $width < 16) {
            return null;
        }

        $source = public_path($relative);

        if (! is_file($source)) {
            return null;
        }

        $target = 'uploads/derived/'.$width.'/'
            .substr(sha1($relative), 0, 12).'-'.pathinfo($relative, PATHINFO_FILENAME).'.webp';
        $absolute = public_path($target);

        if (is_file($absolute) && filemtime($absolute) >= filemtime($source)) {
            return $target;
        }

        try {
            if (! is_dir(dirname($absolute)) && ! @mkdir(dirname($absolute), 0755, true) && ! is_dir(dirname($absolute))) {
                return null;
            }

            // Encoded in memory and written beside, then moved: two visitors
            // arriving at once must not leave a half-written file that the
            // next one is served.
            $bytes = self::encodeWebp($source, $width);

            $temporary = $absolute.'.'.bin2hex(random_bytes(4)).'.tmp';

            if (@file_put_contents($temporary, $bytes) === false) {
                return null;
            }

            if (! @rename($temporary, $absolute)) {
                @unlink($temporary);

                return is_file($absolute) ? $target : null;
            }

            return $target;
        } catch (\Throwable $e) {
            Log::warning('Could not make a resized copy of an upload; serving the original', [
                'path' => $relative,
                'width' => $width,
                'err' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * One image file as WebP bytes at most $width wide — never enlarged, so a
     * small source stays its own size.
     *
     * The one encoder for every image the public site serves: uploads resized
     * on first request (derive), and the design's photos built ahead of time
     * by `php artisan media:build`. Same quality, same format, either way.
     *
     * Throws on an unreadable source; callers decide what that costs them.
     */
    public static function encodeWebp(string $source, int $width): string
    {
        $image = Image::make($source);

        if ($image->width() > $width) {
            $image->widen($width);
        }

        // Not ->save(): Intervention picks the format from the file's
        // extension and would ignore the WebP encode.
        $bytes = (string) $image->encode('webp', self::QUALITY);
        $image->destroy();

        return $bytes;
    }

    /** "uploads/…" for a local upload path, null for anything else. */
    private static function localPath(string $path): ?string
    {
        $path = trim($path);

        if ($path === '' || preg_match('#^[a-z]+://#i', $path) || str_starts_with($path, '//')) {
            return null;
        }

        $relative = ltrim($path, '/');

        // Only the dashboard's uploads. Nothing here may read, or write next
        // to, an arbitrary file a setting happens to name.
        if (! str_starts_with($relative, 'uploads/') || str_contains($relative, '..')) {
            return null;
        }

        return $relative;
    }
}
