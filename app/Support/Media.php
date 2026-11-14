<?php

namespace App\Support;

/**
 * The site's own media — the Claude Design project's photos, portraits,
 * video and music — read through resources/media/manifest.json.
 *
 * `php artisan media:build` writes the files and the manifest; this only
 * reads. Ids are "<group>/<name>": photos/p04, barbers/kate, posters/v1,
 * video/v1, audio/shop-loop.
 *
 * Every URL carries the file's fingerprint (?v=), the same scheme as
 * App\Support\Asset: the CDN here caches static files for a week without
 * asking, so a replaced photo must be a new URL.
 *
 * A missing manifest or an unknown id is "not there" — null, never an
 * exception. A page draws its fallback; the tests are what catch a
 * reference to a file that was never built.
 */
class Media
{
    public const DIR = 'frontend_assets/media';

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $assets = null;

    /** @return array<string, array<string, mixed>> */
    public static function assets(): array
    {
        if (self::$assets === null) {
            $file = resource_path('media/manifest.json');
            $decoded = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$assets = is_array($decoded['assets'] ?? null) ? $decoded['assets'] : [];
        }

        return self::$assets;
    }

    public static function has(?string $id): bool
    {
        return $id !== null && isset(self::assets()[$id]);
    }

    /** @return array<string, mixed>|null */
    public static function get(?string $id): ?array
    {
        return $id !== null ? (self::assets()[$id] ?? null) : null;
    }

    /**
     * An image at the smallest built width that is at least $width — or its
     * largest, when the page asks for more than the original has.
     */
    public static function imageUrl(string $id, int $width): ?string
    {
        $asset = self::get($id);

        if (($asset['type'] ?? null) !== 'image' || empty($asset['files'])) {
            return null;
        }

        $files = $asset['files'];
        ksort($files, SORT_NUMERIC);

        $chosen = end($files);
        foreach ($files as $w => $file) {
            if ((int) $w >= $width) {
                $chosen = $file;
                break;
            }
        }

        return self::url($chosen);
    }

    /** "url 320w, url 640w, …" over every width the image was built at. */
    public static function srcset(string $id): ?string
    {
        $asset = self::get($id);

        if (($asset['type'] ?? null) !== 'image' || empty($asset['files'])) {
            return null;
        }

        $files = $asset['files'];
        ksort($files, SORT_NUMERIC);

        return collect($files)
            ->map(fn (array $file, $w) => self::url($file).' '.$w.'w')
            ->implode(', ');
    }

    /** A video's or the music's URL. */
    public static function fileUrl(string $id): ?string
    {
        $asset = self::get($id);

        return isset($asset['path']) ? self::url($asset) : null;
    }

    /**
     * The design id behind a stored path, for a value that points at one of
     * these files — a barber's photo_path set from the design, say:
     * "frontend_assets/media/barbers/kate-960.webp" → "barbers/kate".
     */
    public static function idFromPath(?string $path): ?string
    {
        $path = ltrim(trim((string) $path), '/');
        $prefix = self::DIR.'/';

        if (! str_starts_with($path, $prefix)) {
            return null;
        }

        $id = preg_replace('/-\d+\.webp$/', '', substr($path, strlen($prefix)));

        return self::has($id) ? $id : null;
    }

    /** The path of an image's largest build, relative to public/. */
    public static function largestPath(string $id): ?string
    {
        $files = self::get($id)['files'] ?? null;

        if (! $files) {
            return null;
        }

        ksort($files, SORT_NUMERIC);

        return self::DIR.'/'.end($files)['path'];
    }

    /** Forget the loaded manifest (tests, and media:build in the same process). */
    public static function flush(): void
    {
        self::$assets = null;
    }

    /**
     * Tests only: read these entries in place of the manifest, until flush().
     *
     * @param  array<string, array<string, mixed>>  $assets
     */
    public static function fake(array $assets): void
    {
        self::$assets = $assets;
    }

    /** @param array{path:string, v:string} $file */
    private static function url(array $file): string
    {
        return asset(self::DIR.'/'.$file['path']).'?v='.$file['v'];
    }
}
