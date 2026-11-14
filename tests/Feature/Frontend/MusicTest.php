<?php

namespace Tests\Feature\Frontend;

use App\Models\Booking;
use App\Models\Employee;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsOnBothPortals;
use Tests\Concerns\SeedsShopHours;
use Tests\TestCase;

/**
 * The design's background music.
 *
 * What the server can promise, it is tested on here: a switch in the header
 * and in the phone's book bar; one <audio> that downloads nothing until it
 * starts (preload="none", no autoplay attribute — the start is music.js's,
 * on the visitor's first tap); and none of it on the portal, the dashboard
 * or the booking confirmation. The rest — starting, on across pages, the
 * saved position, quiet from step 4 — is music.js.
 */
class MusicTest extends TestCase
{
    use RefreshDatabase;
    use RunsOnBothPortals;
    use SeedsShopHours;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-18 08:00:00');
        $this->seedShopHours([3 => ['09:00', '19:00']]);
    }

    public function test_the_track_is_built_and_small_enough_to_tap_for(): void
    {
        $music = Media::get(config('site.design.music'));

        $this->assertNotNull($music, 'the music is not in the manifest');
        $this->assertSame('audio', $music['type']);
        $this->assertStringEndsWith('.mp3', $music['path']);
        $this->assertLessThanOrEqual(1024 * 1024, $music['bytes'], 'the music must stay under 1 MB');
    }

    public function test_the_header_and_the_book_bar_carry_the_switch(): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        preg_match('#<header[^>]*data-site-header.*?</header>#s', $body, $header);
        preg_match('#<div[^>]*data-book-bar.*?</div>#s', $body, $bar);

        foreach (['header' => $header[0] ?? '', 'book bar' => $bar[0] ?? ''] as $where => $html) {
            $this->assertStringContainsString('data-music-toggle', $html, "No music switch in the $where.");
            $this->assertStringContainsString('aria-label="Play music"', $html);
            $this->assertStringContainsString('aria-pressed="false"', $html);
        }
    }

    public function test_the_audio_downloads_nothing_and_plays_nothing_by_itself(): void
    {
        $body = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($body, '<audio'), 'One <audio> per page.');
        preg_match('#<audio[^>]*>#', $body, $audio);

        $this->assertStringContainsString('preload="none"', $audio[0]);
        $this->assertStringContainsString('loop', $audio[0]);
        $this->assertStringNotContainsString('autoplay', $audio[0]);
        $this->assertStringContainsString(Media::DIR.'/audio/shop-loop.mp3?v=', $audio[0]);
        $this->assertStringContainsString('frontend_assets/js/music.js', $body);
    }

    /** @return array<string, array{string}> */
    public static function publicPages(): array
    {
        return [
            'services' => ['services'], 'gallery' => ['gallery'], 'contact' => ['contact'],
            'barbers' => ['barbers.index'], 'booking form' => ['book'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_every_public_page_has_it(string $route): void
    {
        $this->get(route($route))
            ->assertOk()
            ->assertSee('data-site-music', false)
            ->assertSee('data-music-toggle', false);
    }

    public function test_the_404_page_has_it(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('data-music-toggle', false);
    }

    public function test_the_booking_confirmation_does_not(): void
    {
        $booking = Booking::factory()->create();
        $signed = URL::temporarySignedRoute('book.receipt', now()->addDay(), ['booking' => $booking->id]);

        $this->get($signed)
            ->assertOk()
            ->assertDontSee('data-site-music', false)
            ->assertDontSee('data-music-toggle', false);
    }

    // ---------- never on the portal or the dashboard ----------

    #[DataProvider('portals')]
    public function test_not_on_the_portal_login(string $p): void
    {
        $this->get(route($p.'login'))
            ->assertOk()
            ->assertDontSee('data-site-music', false)
            ->assertDontSee('data-music-toggle', false)
            ->assertDontSee('shop-loop.mp3', false);
    }

    #[DataProvider('portals')]
    public function test_not_on_the_portal(string $p): void
    {
        $barber = Employee::factory()->withPortal()->create();

        $this->actingAs($barber, 'employee')
            ->get(route($p.'today'))
            ->assertOk()
            ->assertDontSee('data-site-music', false)
            ->assertDontSee('shop-loop.mp3', false);
    }

    public function test_not_on_the_dashboard_login(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertDontSee('data-site-music', false)
            ->assertDontSee('shop-loop.mp3', false);
    }
}
