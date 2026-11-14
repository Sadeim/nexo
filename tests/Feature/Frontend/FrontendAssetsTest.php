<?php

namespace Tests\Feature\Frontend;

use App\Support\Asset;
use Tests\TestCase;

/**
 * The public site's compiled stylesheet and its fonts.
 *
 * The CSS is built locally and committed, because the host has no Node. That
 * makes "is the committed file the one the source would produce?" a question
 * nobody's build server is asking — so the cheap, important halves of it are
 * asked here.
 */
class FrontendAssetsTest extends TestCase
{
    private const CSS = 'frontend_assets/css/app.css';
    private const FONTS = 'frontend_assets/fonts';

    private function css(): string
    {
        $path = public_path(self::CSS);

        $this->assertFileExists($path, 'Run `npm run build:css` and commit the result.');

        return (string) file_get_contents($path);
    }

    public function test_the_stylesheet_is_built_and_minified(): void
    {
        $css = $this->css();

        $this->assertGreaterThan(5000, strlen($css));
        // Minified: a hand-edited or unminified file would have line breaks
        // all the way through it.
        $this->assertLessThan(5, substr_count($css, "\n"), 'app.css looks hand-edited or unminified.');
    }

    public function test_the_stylesheet_carries_the_design_tokens(): void
    {
        $css = $this->css();

        // The page, the gold and the text colour — as Tailwind writes them,
        // space-separated rgb so the opacity utilities can thread through.
        // If these are missing the build ran against some other config.
        foreach ([
            'page #111110' => 'rgb(17 17 16',
            'gold #C8A25A' => 'rgb(200 162 90',
            'text #F2EEE6' => 'rgb(242 238 230',
        ] as $token => $written) {
            $this->assertStringContainsString($written, $css, "The $token token is not in the built CSS.");
        }

        $this->assertStringContainsString('font-family:League Gothic', $css);
        $this->assertStringContainsString('font-family:Hanken Grotesk', $css);
    }

    /**
     * Every font URL in the CSS names the font's CURRENT contents.
     *
     * This is what stops a seven-day CDN cache serving last month's font: the
     * URL only stays the same while the bytes do. It is also what makes the
     * <link rel=preload> the layout builds with Asset::url() resolve to the
     * same request as the url() in this file — both are the first eight
     * characters of the file's md5.
     */
    public function test_every_font_url_carries_its_own_fingerprint(): void
    {
        preg_match_all('#url\(\.\./fonts/([^?)]+)\?v=([0-9a-f]{8})\)#', $this->css(), $matches, PREG_SET_ORDER);

        $this->assertNotEmpty($matches, 'The CSS references no fonts.');

        foreach ($matches as [, $file, $hash]) {
            $path = public_path(self::FONTS.'/'.$file);

            $this->assertFileExists($path);
            $this->assertSame(
                substr(md5_file($path), 0, 8),
                $hash,
                "$file changed without the CSS being rebuilt — run `npm run build:css`."
            );

            // And the preload URL the layout will build agrees.
            $this->assertStringEndsWith('?v='.$hash, Asset::url(self::FONTS.'/'.$file));
        }
    }

    public function test_every_font_on_disk_is_used(): void
    {
        $css = $this->css();

        foreach (glob(public_path(self::FONTS.'/*.woff2')) as $font) {
            $this->assertStringContainsString(
                basename($font),
                $css,
                basename($font).' is shipped but nothing loads it.'
            );
        }
    }

    public function test_the_fonts_are_real_woff2_files_with_their_licences(): void
    {
        foreach (glob(public_path(self::FONTS.'/*.woff2')) as $font) {
            $this->assertSame('wOF2', file_get_contents($font, false, null, 0, 4), basename($font).' is not a woff2 file.');
        }

        // Both families are SIL OFL 1.1, which requires the licence to travel
        // with the font files.
        $this->assertFileExists(public_path(self::FONTS.'/LICENSE-league-gothic.txt'));
        $this->assertFileExists(public_path(self::FONTS.'/LICENSE-hanken-grotesk.txt'));
    }
}
