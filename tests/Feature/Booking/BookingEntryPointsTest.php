<?php

namespace Tests\Feature\Booking;

use App\Models\Employee;
use App\Models\Service;
use Database\Seeders\DatabaseSeeder;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The booking funnel's wiring, asserted on rendered HTML.
 *
 * On 9 Nov 2026 every Book Now control on the live site was inert. The page
 * was a clean 200 and the markup was perfect; the script behind the buttons
 * was a 404, because the document root is a sibling of the app and nothing
 * copied it there.
 *
 * The modal is gone. Every booking control is now a LINK to /book, which is a
 * page of its own — so a control works without any script at all, and the
 * funnel's preconditions moved to the page:
 *
 *   1. /book renders the booking app,
 *   2. book.js is requested, fingerprinted, after the app,
 *   3. every control on the site carries .book-now-btn and goes to /book.
 *
 * .book-now-btn no longer binds anything. It is how these tests and the
 * deploy's smoke check find the entry points — a new control without it is
 * one nobody is checking.
 *
 * Whether the file is actually *served* is a deployment property, not a code
 * one — deploy/deploy.sh checks that against the live site.
 */
class BookingEntryPointsTest extends TestCase
{
    use RefreshDatabase;

    private const TRIGGER_CLASS = 'book-now-btn';

    private const SCRIPT_PATH = 'frontend_assets/js/book.js';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    // ---------- the page ----------

    public function test_the_booking_page_renders_the_booking_app(): void
    {
        $this->get(route('book'))
            ->assertOk()
            ->assertSee('id="book-app"', false)
            ->assertSee('Choose your');
    }

    public function test_the_booking_page_requests_its_script(): void
    {
        $this->get(route('book'))
            ->assertOk()
            ->assertSee(self::SCRIPT_PATH, false);
    }

    /**
     * book.js reads getElementById('book-app') at the top level and returns
     * early when it is null. A script tag moved above the app — or into the
     * <head> without `defer` — disables booking without changing a line of JS.
     */
    public function test_the_booking_script_is_requested_after_the_app(): void
    {
        $html = $this->get(route('book'))->assertOk()->getContent();

        $appAt = strpos($html, 'id="book-app"');
        $scriptAt = strpos($html, self::SCRIPT_PATH);

        $this->assertNotFalse($appAt, 'The booking app is not on /book at all.');
        $this->assertNotFalse($scriptAt, 'book.js is not requested by /book at all.');
        $this->assertLessThan($scriptAt, $appAt, 'book.js is requested before the app exists.');
    }

    public function test_the_booking_script_exists_in_the_repository(): void
    {
        $this->assertFileExists(
            public_path(self::SCRIPT_PATH),
            self::SCRIPT_PATH.' is referenced by /book but is not in public/.'
        );
    }

    /**
     * This host serves static files with `Cache-Control: public,
     * max-age=604800` and no revalidation. A visitor holding last week's
     * script would post last week's fields — and be unable to book, for up
     * to seven days, with nothing in any log to say why.
     */
    public function test_the_booking_script_is_requested_with_its_fingerprint(): void
    {
        $body = $this->get(route('book'))->assertOk()->getContent();

        $expected = substr(md5_file(public_path(self::SCRIPT_PATH)), 0, 8);

        $this->assertStringContainsString(
            self::SCRIPT_PATH.'?v='.$expected,
            $body,
            '/book asks for book.js without a fingerprint, so a cached copy will be served instead.'
        );
    }

    /** No page loads the old modal or its script any more. */
    public function test_the_modal_is_gone_from_every_page(): void
    {
        $barber = Employee::factory()->published()->create();

        foreach (['/', route('services'), route('gallery'), route('contact'), route('barbers.index'), route('barbers.show', $barber->slug), route('book')] as $page) {
            $body = $this->get($page)->assertOk()->getContent();

            $this->assertStringNotContainsString('id="booking-modal"', $body, "$page still renders the modal.");
            $this->assertStringNotContainsString('frontend_assets/js/booking.js', $body, "$page still loads booking.js.");
        }

        $this->assertFileDoesNotExist(resource_path('views/frontend/partials/booking-modal.blade.php'));
        $this->assertFileDoesNotExist(public_path('frontend_assets/js/booking.js'));
    }

    // ---------- every control carries the class and goes to /book ----------

    public function test_every_book_control_on_the_homepage_carries_the_class_and_links_to_book(): void
    {
        Employee::factory()->published()->create(['name' => 'Omar Haddad']);
        Service::create(['name' => 'Skin Fade', 'price' => 40]);

        $this->assertControlsLinkToBook($this->get(route('home'))->assertOk()->getContent(), 'the homepage');
    }

    public function test_every_book_control_on_a_barber_page_carries_the_class_and_links_to_book(): void
    {
        $barber = Employee::factory()->published()->create(['name' => 'Omar Haddad']);

        $this->assertControlsLinkToBook(
            $this->get(route('barbers.show', $barber->slug))->assertOk()->getContent(),
            'the barber page'
        );
    }

    /**
     * A barber's button names the barber in the link, so /book opens with
     * them chosen. Without it the customer silently books "any barber" from a
     * page about one person.
     */
    public function test_a_barber_control_carries_the_barber_it_books(): void
    {
        $barber = Employee::factory()->published()->create(['name' => 'Omar Haddad']);

        $this->get(route('barbers.show', $barber->slug))
            ->assertOk()
            ->assertSee(route('book', ['barber' => $barber->slug]), false)
            ->assertSee('Book with '.$barber->first_name);
    }

    // ---------- the source, not just what rendered ----------

    /**
     * Some controls only render under conditions a seeded test does not meet —
     * the closed banner, an empty barbers page. Those are exactly the ones a
     * rendered assertion cannot see, so check the templates themselves too.
     *
     * The booking page's own buttons ("Continue", "Confirm booking", "Book
     * another") are the funnel itself, not ways into it, and do not read
     * "Book now" or "Book with".
     */
    public function test_every_book_control_in_the_templates_carries_the_class(): void
    {
        $offenders = [];
        $checked = 0;

        foreach ($this->frontendTemplates() as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES);

            foreach ($lines as $i => $line) {
                if (! preg_match('/\bBook now\b|\bBook with\b|\bBook ahead\b|\bBook your\b/i', $line)) {
                    continue;
                }

                // Walk back to the element that opens this control.
                $openTag = null;
                for ($j = $i; $j >= max(0, $i - 15); $j--) {
                    if (preg_match('/<(button|a)\b/i', $lines[$j])) {
                        $openTag = implode(' ', array_slice($lines, $j, $i - $j + 1));
                        break;
                    }
                }

                if ($openTag === null) {
                    continue;
                }

                $checked++;

                if (! str_contains($openTag, self::TRIGGER_CLASS)) {
                    $offenders[] = sprintf('%s:%d', str_replace(base_path().'/', '', $file), $i + 1);
                }
            }
        }

        $this->assertGreaterThanOrEqual(
            6,
            $checked,
            'Expected to find at least six Book controls in the templates; found '.$checked.'. The matcher has probably gone stale.'
        );

        $this->assertSame(
            [],
            $offenders,
            'These booking controls have no '.self::TRIGGER_CLASS." class:\n  ".implode("\n  ", $offenders)
        );
    }

    /**
     * The inventory: how many booking controls each template is meant to
     * hold. Deleting the class from any one of them moves a count and fails
     * here with the file named.
     *
     * Adding or removing a control is a legitimate reason to edit this map.
     * Doing so is the moment to check the new control carries the class and
     * links to /book.
     */
    public function test_the_templates_contain_the_expected_booking_triggers(): void
    {
        $expected = [
            'home.blade.php'                   => 2,  // hero, closing call
            'services.blade.php'               => 1,  // Book now under the price list
            'gallery.blade.php'                => 1,  // "Book your cut"
            'contact.blade.php'                => 1,  // Book now beside directions
            'barbers.blade.php'                => 1,  // the empty state's "book a time"
            'barber.blade.php'                 => 1,  // the profile page's own button
            'book-confirmed.blade.php'         => 1,  // "Book another"
            'partials/service-card.blade.php'  => 1,  // each featured service, with ?service=
            'partials/header.blade.php'        => 1,  // Book now in the bar
            'partials/footer.blade.php'        => 1,  // Book now under Explore
            'partials/book-bar.blade.php'      => 1,  // the phone's sticky bar
            'partials/closed-banner.blade.php' => 1,  // "Book ahead" on a closed day
            'partials/barber-card.blade.php'   => 1,  // Book with <name>
        ];

        $actual = [];

        foreach (array_keys($expected) as $relative) {
            $contents = file_get_contents(resource_path('views/frontend/'.$relative));

            // Counted in class attributes only, so a comment that mentions
            // the class is not mistaken for a button that carries it.
            $actual[$relative] = preg_match_all(
                '/class="[^"]*\b'.preg_quote(self::TRIGGER_CLASS, '/').'\b/',
                $contents
            );
        }

        $this->assertSame(
            $expected,
            $actual,
            'The number of '.self::TRIGGER_CLASS." controls per template changed.\n"
            ."If a control was added or removed, update the map in this test.\n"
            ."If it was not, a booking control has lost the class."
        );
    }

    // ---------- the phone field, inherited from the modal ----------

    /**
     * The phone field carries a fixed country code the customer never types.
     *
     * It is an adornment, not a value: the input holds the ten national
     * digits and nothing else, which is why autocomplete asks for
     * tel-national and the length allows for "(224) 669-8063" rather than
     * for an international number.
     */
    public function test_the_phone_field_shows_a_fixed_country_code(): void
    {
        $body = $this->get(route('book'))->assertOk()->getContent();

        $this->assertStringContainsString('&#127482;&#127480; +1', $body);

        // Hidden from assistive tech: the helper text says "US mobile
        // number" in words, which a flag emoji does not.
        $this->assertMatchesRegularExpression('/aria-hidden="true">\s*&#127482;&#127480; \+1/', $body);

        foreach (['autocomplete="tel-national"', 'maxlength="14"', 'inputmode="tel"', 'aria-describedby="book-phone-help"'] as $attribute) {
            $this->assertStringContainsString($attribute, $body, 'The phone field is missing '.$attribute);
        }
    }

    /**
     * The script keeps the value to ten national digits, whatever is pasted.
     *
     * The behaviour itself is exercised in a browser; this is the guard that
     * the rules it rests on cannot quietly disappear in the move from
     * booking.js.
     */
    public function test_the_script_strips_a_pasted_country_code(): void
    {
        $source = file_get_contents(public_path(self::SCRIPT_PATH));

        $this->assertMatchesRegularExpression(
            "/digits\.length === 11 && digits\.charAt\(0\) === '1'/",
            $source,
            'A pasted +1 is no longer stripped.'
        );

        $this->assertStringContainsString('digits.slice(0, 10)', $source,
            'The value is no longer capped at ten national digits.');

        // Formatting is applied as they type, not only on submit.
        $this->assertMatchesRegularExpression(
            "/phoneInput\.addEventListener\('input', function \(\) \{\s*reformatPhone\(\);/",
            $source,
            'The phone is no longer formatted as it is typed.'
        );

        // And what is sent is the digits, not the formatting.
        $this->assertStringContainsString('phone: digits,', $source);
    }

    /** A slower slot reply can never overwrite a newer one. */
    public function test_the_script_ignores_a_stale_slot_reply(): void
    {
        $source = file_get_contents(public_path(self::SCRIPT_PATH));

        $this->assertStringContainsString('const ticket = ++slotsRequest;', $source);
        $this->assertGreaterThanOrEqual(2, substr_count($source, 'if (ticket !== slotsRequest) return;'));
    }

    /** The modal's two 422s kept their two remedies. */
    public function test_the_script_tells_the_two_refusals_apart(): void
    {
        $source = file_get_contents(public_path(self::SCRIPT_PATH));

        $this->assertStringContainsString('/barber is already booked/i', $source);
        $this->assertStringContainsString('status === 429', $source);
        $this->assertStringContainsString('refreshSlots(true)', $source,
            'A refusal no longer reloads the times.');
    }

    // ---------- helpers ----------

    private function assertControlsLinkToBook(string $html, string $where): void
    {
        $controls = $this->bookingControls($html);

        $this->assertNotEmpty($controls, "Found no Book control on $where to check.");

        foreach ($controls as $control) {
            $this->assertStringContainsString(
                self::TRIGGER_CLASS,
                $control['class'],
                sprintf('The <%s> reading "%s" on %s has no %s class.', $control['tag'], $control['text'], $where, self::TRIGGER_CLASS)
            );

            $this->assertSame('a', $control['tag'], sprintf('"%s" on %s is a <%s>, not a link to /book.', $control['text'], $where, $control['tag']));

            $this->assertStringStartsWith(
                route('book'),
                $control['href'],
                sprintf('"%s" on %s does not link to /book.', $control['text'], $where)
            );
        }
    }

    /**
     * Every frontend template.
     *
     * @return list<string>
     */
    private function frontendTemplates(): array
    {
        $dir = resource_path('views/frontend');

        $files = iterator_to_array(new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        ));

        $paths = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getPathname(), '.blade.php')) {
                $paths[] = $file->getPathname();
            }
        }

        sort($paths);

        return $paths;
    }

    /**
     * Every <button> or <a> whose own text reads like a booking call to
     * action, with its class and href.
     *
     * Deliberately found by TEXT, not by class: looking them up by the class
     * we are asserting on would only ever find the controls that already pass.
     *
     * @return list<array{tag: string, text: string, class: string, href: string}>
     */
    private function bookingControls(string $html): array
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $found = [];

        foreach ((new DOMXPath($dom))->query('//button | //a') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $text = trim(preg_replace('/\s+/', ' ', $node->textContent));

            if (! preg_match('/\bbook (now|with|ahead|your)\b/i', $text)) {
                continue;
            }

            $found[] = [
                'tag' => $node->tagName,
                'text' => $text,
                'class' => $node->getAttribute('class'),
                'href' => $node->getAttribute('href'),
            ];
        }

        return $found;
    }
}
