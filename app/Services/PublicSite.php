<?php

namespace App\Services;

use App\Models\About;
use App\Models\Employee;
use App\Models\Faq;
use App\Models\Service;
use App\Models\Slider;
use App\Models\Testimonial;
use App\Models\Work;
use App\Support\Media;
use App\Support\SiteImage;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * What the public pages show, read from the CMS in one place.
 *
 * The redesign changed how the site looks, not where its content comes from.
 * Every list here is the table it was before — services, works, testimonials,
 * FAQs, the slider, the about block — so Ahmed edits the same rows in the
 * same dashboard screens and the new pages show them.
 *
 * The rule for images: THE DESIGN IS THE DEFAULT. Every slot the Claude
 * Design project draws a photo in shows that photo (config/site.php,
 * 'design'), and the shop's own upload replaces it only when there really is
 * one — App\Support\SiteImage::pick. A theme's demo path in a CMS field
 * counts as empty.
 *
 * Sections are dropped, not faked, when their table is empty: no FAQ heading
 * over no questions, no reviews band with no reviews in it.
 */
class PublicSite
{
    public function __construct(
        private readonly ShopSettings $shop,
        private readonly EmployeeAvailability $availability,
    ) {}

    /** @return Collection<int, Employee> published, in the owner's order */
    public function barbers(): Collection
    {
        return Employee::publicBarbers()->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * Which of these barbers are not in on a date.
     *
     * Empty when the SHOP is shut that day: "Off today" on every card on a
     * Sunday the door is locked would be true and useless — the banner
     * already says the shop is closed.
     *
     * @param  Collection<int, Employee>  $barbers
     * @return list<int>
     */
    public function offBarberIds(Collection $barbers, ?string $date = null): array
    {
        $date ??= Carbon::today()->toDateString();

        if (! $this->shop->isOpenOn($date)) {
            return [];
        }

        return $barbers
            ->filter(fn (Employee $barber) => $this->availability->windowFor($barber, $date) === null)
            ->map(fn (Employee $barber) => (int) $barber->id)
            ->values()
            ->all();
    }

    /**
     * The menu: single services. `is_featured` is how the dashboard has always
     * marked a package, and the old homepage split them the same way.
     *
     * @return Collection<int, Service>
     */
    public function services(): Collection
    {
        return Service::where('is_featured', 0)->orderBy('id')->get();
    }

    /** @return Collection<int, Service> */
    public function packages(): Collection
    {
        return Service::where('is_featured', 1)->orderBy('id')->get();
    }

    /**
     * The gallery: the shop's own works first, then the design's photos for
     * whatever places are left.
     *
     * Each place is a slot like any other — a real upload takes it, and the
     * design's photo holds it until one does. The homepage has as many places
     * as the design draws (gallery_home); the gallery page as many as its
     * design draws, or every work the shop has uploaded if that is more.
     *
     * @param  string  $set  'gallery_home' or 'gallery_page'
     * @return list<array{image:\App\Support\SiteImage, alt:string}>
     */
    public function gallery(string $set = 'gallery_page'): array
    {
        $design = (array) config('site.design.'.$set, []);

        $uploads = Work::query()
            ->whereNotNull('image')
            ->where('image', '!=', '')
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Work $work) => ($image = SiteImage::upload($work->image, 600, 750))
                ? ['image' => $image, 'alt' => $work->title ?: 'A cut at Nexo Barbershop']
                : null)
            ->filter()
            ->values()
            ->all();

        if ($set === 'gallery_home') {
            $uploads = array_slice($uploads, 0, count($design));
        }

        $fill = collect(array_slice($design, count($uploads)))
            ->map(fn (string $id) => ($image = SiteImage::design($id))
                ? ['image' => $image, 'alt' => 'Nexo Barbershop']
                : null)
            ->filter()
            ->values()
            ->all();

        return array_merge($uploads, $fill);
    }

    /**
     * The homepage's hero: the slider's image if the shop uploaded one, else
     * the design's.
     */
    public function heroImage(): ?SiteImage
    {
        return SiteImage::pick(
            self::safely(fn () => Slider::query()->orderBy('id')->value('image'), null),
            config('site.design.hero')
        );
    }

    /**
     * "Inside the shop": three places, the first two the about block's
     * photos when they are real uploads.
     *
     * @return list<SiteImage>
     */
    public function shopPhotos(): array
    {
        $about = self::safely(fn () => About::query()->orderBy('id')->first(), null);
        $cms = [$about?->image1, $about?->image2];

        return $this->slots((array) config('site.design.shop', []), $cms);
    }

    /** "Look sharp. Book now." — the design's; there is no CMS field for it. */
    public function closingImage(): ?SiteImage
    {
        return SiteImage::design(config('site.design.closing'));
    }

    /**
     * The contact page's three photos; the first is the contact page
     * section's image when the shop uploaded one.
     *
     * @return list<SiteImage>
     */
    public function contactPhotos(): array
    {
        $cms = [self::safely(fn () => \App\Models\Section::where('key', 'contact_page')->value('image'), null)];

        return $this->slots((array) config('site.design.contact', []), $cms);
    }

    /**
     * The photo for each featured service card, keyed by service id: the
     * service's own upload, else a design photo matched by its name.
     *
     * @param  Collection<int, Service>  $services
     * @return array<int, SiteImage>
     */
    public function serviceImages(Collection $services): array
    {
        $match = (array) config('site.design.services.match', []);
        $spare = (array) config('site.design.services.spare', []);
        $used = [];
        $images = [];

        // Uploads first, so a design photo is never spent on a card that
        // will not show it.
        foreach ($services as $service) {
            if ($upload = SiteImage::upload($service->image, 600, 800)) {
                $images[$service->id] = $upload;
            }
        }

        foreach ($services as $service) {
            if (isset($images[$service->id])) {
                continue;
            }

            $chosen = null;
            foreach ($match as $pattern => $id) {
                if (! in_array($id, $used, true) && preg_match('/\b('.$pattern.')/i', (string) $service->name)) {
                    $chosen = $id;
                    break;
                }
            }

            $chosen ??= collect($spare)->first(fn ($id) => ! in_array($id, $used, true));

            if ($chosen && ($image = SiteImage::design($chosen))) {
                $used[] = $chosen;
                $images[$service->id] = $image;
            }
        }

        return $images;
    }

    /**
     * Design slots, each replaced by the CMS value at the same position when
     * that is a real upload.
     *
     * @param  list<string>  $design
     * @param  list<?string>  $cms
     * @return list<SiteImage>
     */
    private function slots(array $design, array $cms): array
    {
        $images = [];

        foreach ($design as $i => $id) {
            if ($image = SiteImage::pick($cms[$i] ?? null, $id)) {
                $images[] = $image;
            }
        }

        return $images;
    }

    /**
     * The review cards — the testimonials table, in the order they were
     * entered, which is the order Ahmed reads them in the dashboard.
     *
     * @return Collection<int, Testimonial>
     */
    public function reviews(int $limit = 6): Collection
    {
        return Testimonial::query()
            ->whereNotNull('message')
            ->where('message', '!=', '')
            ->orderBy('id')
            ->take($limit)
            ->get();
    }

    /**
     * The Google rating badge, or null when it is not set.
     *
     * From the dashboard's Settings (google_rating, google_review_count) —
     * numbers Ahmed copies from Google and updates himself; there is no
     * integration.
     *
     * Both numbers or neither. A rating with no count, or a count with no
     * rating, is half a claim; better to show nothing.
     *
     * @return array{rating:string, count:int, url:string}|null
     */
    public function rating(): ?array
    {
        $site = \App\Support\Site::current();
        $rating = $site->get('google_rating');
        $count = $site->get('google_review_count');

        if (! is_numeric($rating) || ! is_numeric($count) || (int) $count <= 0
            || (float) $rating < 1 || (float) $rating > 5) {
            return null;
        }

        return [
            'rating' => number_format((float) $rating, 1),
            'count' => (int) $count,
            'url' => (string) config('site.google.maps_url'),
        ];
    }

    /** @return Collection<int, Faq> */
    public function faqs(): Collection
    {
        return Faq::query()
            ->whereNotNull('question')
            ->where('question', '!=', '')
            ->orderBy('id')
            ->get();
    }

    /**
     * The "Watch the work" clips: each a video and its poster, both from the
     * design. A clip missing either is left out, and the section with it when
     * none are left — never an empty black box where a video was meant to be.
     *
     * @return list<array{src:string, poster:SiteImage}>
     */
    public function videos(): array
    {
        $clips = [];

        foreach ((array) config('site.design.videos', []) as $clip) {
            $src = Media::fileUrl($clip['video'] ?? '');
            $poster = SiteImage::design($clip['poster'] ?? null);

            if ($src && $poster) {
                $clips[] = ['src' => $src, 'poster' => $poster];
            }
        }

        return $clips;
    }

    /**
     * The booking page's date strip: every date the diary is open for, each
     * with who is NOT in that day.
     *
     * Whether a date can be booked at all is BookingSlotService's answer, not
     * a second opinion worked out here — it is the same check the server makes
     * before it accepts a booking, so a date the strip offers is a date the
     * form can submit. A day on which every published barber is off is not
     * bookable either: there is nobody to give the customer to.
     *
     * The off-list per date is what lets the barber step mute a card ("Off")
     * for the chosen date, and the date step disable the days a chosen barber
     * is not in — both from EmployeeAvailability, the barbers' own hours.
     *
     * @param  Collection<int, Employee>  $barbers
     * @return list<array{date:string, dow:string, num:string, long:string, short:string, open:bool, off:list<int>}>
     */
    public function bookingDays(Collection $barbers): array
    {
        $slots = app(BookingSlotService::class);
        $today = Carbon::today();
        $days = [];

        for ($i = 0; $i <= $this->shop->maxAdvanceDays(); $i++) {
            $date = $today->copy()->addDays($i);
            $key = $date->toDateString();

            $open = $slots->isBookableDate($key);

            $off = $open
                ? $barbers
                    ->filter(fn (Employee $barber) => $this->availability->windowFor($barber, $key) === null)
                    ->map(fn (Employee $barber) => (int) $barber->id)
                    ->values()
                    ->all()
                : [];

            if ($open && $barbers->isNotEmpty() && count($off) === $barbers->count()) {
                $open = false;
            }

            $days[] = [
                'date' => $key,
                'dow' => $i === 0 ? 'Today' : $date->format('D'),
                'num' => $date->format('j'),
                'long' => $date->format('l, F j'),
                'short' => $date->format('D, M j'),
                'open' => $open,
                'off' => $off,
            ];
        }

        return $days;
    }

    /**
     * One barber's day, for the card on their page.
     *
     * Every part of it is an answer the booking page would also give: their
     * hours from EmployeeAvailability, the next free time from the same slot
     * service the form fetches. So "Next opening 2:30 PM" here is a time the
     * form will actually offer.
     *
     *   shut   the shop is closed today
     *   off    the shop is open and this barber is not in
     *   in     in today — with the next free time, or none left
     *
     * @return array{state:string, hours:?string, next:?string, back:?string}
     */
    public function barberToday(Employee $barber): array
    {
        $today = Carbon::today()->toDateString();
        $window = $this->availability->windowFor($barber, $today);

        if (! $this->shop->isOpenOn($today)) {
            return ['state' => 'shut', 'hours' => null, 'next' => null, 'back' => $this->nextDayIn($barber)];
        }

        if ($window === null) {
            return ['state' => 'off', 'hours' => null, 'next' => null, 'back' => $this->nextDayIn($barber)];
        }

        $next = null;

        // Only when the form is taking bookings: with it switched off there is
        // no "next opening" to offer, only the hours.
        if ($this->shop->onlineBookingEnabled()) {
            $open = collect(app(BookingSlotService::class)->getAvailableSlots($today, (int) $barber->id))
                ->first(fn (array $slot) => empty($slot['disabled']));

            $next = $open['label'] ?? null;
        }

        return [
            'state' => 'in',
            'hours' => $this->clock($window[0]).' – '.$this->clock($window[1]),
            'next' => $next,
            'back' => $next === null ? $this->nextDayIn($barber) : null,
        ];
    }

    /** "Thursday", or "Thu, Dec 3" further out; null if not within the diary. */
    private function nextDayIn(Employee $barber): ?string
    {
        $today = Carbon::today();

        for ($i = 1; $i <= $this->shop->maxAdvanceDays(); $i++) {
            $day = $today->copy()->addDays($i);

            if ($this->availability->windowFor($barber, $day->toDateString()) !== null) {
                if ($i === 1) {
                    return 'tomorrow';
                }

                return $i < 7 ? $day->format('l') : $day->format('D, M j');
            }
        }

        return null;
    }

    private function clock(int $minutes): string
    {
        return strtolower(str_replace(':00', '', Carbon::createFromTime(intdiv($minutes, 60), $minutes % 60)->format('g:i A')));
    }

    /**
     * Run a read and fall back to an empty answer.
     *
     * The homepage is the site. A CMS table that cannot be read — a migration
     * half-run, a column renamed — should cost one section, not the page.
     */
    public static function safely(callable $read, mixed $fallback): mixed
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            Log::warning('Public page section skipped', ['err' => $e->getMessage()]);

            return $fallback;
        }
    }
}
