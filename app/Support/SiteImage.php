<?php

namespace App\Support;

/**
 * One picture on a public page, wherever it comes from.
 *
 * THE PRECEDENCE. Every slot the Claude Design project draws a photo in has
 * that photo as its default. The CMS replaces it only when the shop has
 * actually uploaded something for that slot — a file under uploads/ that is
 * there on disk. Anything else the CMS holds (a theme's demo path like
 * frontend_assets/images/about-img-2.jpg, an icon, a file that has gone) is
 * treated as empty, and the design's photo shows.
 *
 *   SiteImage::pick($cmsPath, 'photos/p04')   the upload, else the design
 *
 * The view never needs to know which it got: url(), srcset() and the
 * width/height for the <img> tag work the same either way. source() says
 * which, for the tests and for the data-source attribute on the tag.
 */
final class SiteImage
{
    private function __construct(
        private readonly ?string $designId,
        private readonly ?string $uploadPath,
        public readonly int $width,
        public readonly int $height,
    ) {}

    /** The design's photo, or null if it is not in the manifest. */
    public static function design(?string $id): ?self
    {
        $asset = Media::get($id);

        if (($asset['type'] ?? null) !== 'image') {
            return null;
        }

        return new self($id, null, (int) $asset['width'], (int) $asset['height']);
    }

    /**
     * The shop's own upload — or null when the value is not one: blank, a
     * theme file outside uploads/, a remote URL, or a file that is not on
     * disk.
     */
    public static function upload(?string $path, int $width = 1200, int $height = 900): ?self
    {
        $relative = ltrim(trim((string) $path), '/');

        if ($relative === '' || ! str_starts_with($relative, 'uploads/') || str_contains($relative, '..')
            || ! is_file(public_path($relative))) {
            return null;
        }

        return new self(null, $relative, $width, $height);
    }

    /** The upload if there is one, else the design's photo. */
    public static function pick(?string $cmsPath, ?string $designId): ?self
    {
        return self::upload($cmsPath) ?? self::design($designId);
    }

    /**
     * A stored path that may be either — a barber's photo_path is an upload
     * when Ahmed set it from the dashboard and a design file when it was set
     * from the design.
     */
    public static function fromStoredPath(?string $path): ?self
    {
        return self::design(Media::idFromPath($path)) ?? self::upload($path, 640, 800);
    }

    public function source(): string
    {
        return $this->designId !== null ? 'design' : 'cms';
    }

    public function designId(): ?string
    {
        return $this->designId;
    }

    /** The URL at (about) $width pixels wide. */
    public function url(int $width): string
    {
        return $this->designId !== null
            ? (string) Media::imageUrl($this->designId, $width)
            : (string) Picture::url($this->uploadPath, $width);
    }

    /**
     * A srcset. The design's photo offers every width it was built at; an
     * upload offers the widths asked for, made on first request by Picture.
     *
     * @param  list<int>  $uploadWidths
     */
    public function srcset(array $uploadWidths = [320, 640, 960]): ?string
    {
        return $this->designId !== null
            ? Media::srcset($this->designId)
            : Picture::srcset($this->uploadPath, $uploadWidths);
    }
}
