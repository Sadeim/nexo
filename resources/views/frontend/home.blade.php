@extends('frontend.layouts.app')

{{--
    The homepage — Home.dc.html from the Claude Design project, on the
    shop's own data.

    Every list is a CMS table read through App\Services\PublicSite. Every
    image is the shop's upload when there is one and the design's stripe when
    there is not. A section whose table is empty is left out entirely rather
    than drawn with nothing in it.

    The design's ambient-music toggle in "Watch the work" is not here. It
    synthesised chords in the browser and started them on the first tap
    anywhere on the page; that is a decision for the shop to make on purpose,
    not one to ship by default.
--}}

@section('content')

    {{-- ---------- hero ---------- --}}
    <section class="relative isolate flex min-h-[min(88vh,840px)] items-end overflow-hidden px-gutter pb-16 pt-24"
             id="hero" aria-labelledby="hero-title">
        @if ($heroImage)
            {{-- The page's largest image, so it is fetched first and never
                 lazy. An <img> rather than a CSS background so the browser
                 finds it while it is still reading the HTML. --}}
            <img src="{{ $heroImage }}" alt="" fetchpriority="high" decoding="async"
                 width="1600" height="1000"
                 class="absolute inset-0 -z-20 h-full w-full object-cover object-[center_30%]">
        @else
            <div class="bg-stripes absolute inset-0 -z-20"></div>
        @endif
        <div class="absolute inset-0 -z-10 bg-gradient-to-b from-ink/60 via-ink/30 to-ink" aria-hidden="true"></div>

        <div class="wrap flex flex-col gap-6">
            <span class="eyebrow">{{ $site->name() }} · Arlington Heights</span>

            <h1 id="hero-title" class="text-display-xl tracking-[.005em]">
                Timeless cuts.<br>Modern <span class="accent">looks.</span>
            </h1>

            <p class="m-0 max-w-[520px] text-[clamp(17px,1.6vw,20px)] leading-normal">
                Sharp cuts and detailed grooming in downtown Arlington Heights.
            </p>

            @if ($rating)
                <a href="{{ $rating['url'] }}" target="_blank" rel="noopener"
                   class="flex items-center gap-3 text-label font-bold uppercase tracking-tag text-paper no-underline hover:text-paper">
                    <span class="stars text-[18px]" aria-hidden="true">★★★★★</span>
                    <span>{{ $rating['rating'] }} from {{ number_format($rating['count']) }} Google reviews</span>
                </a>
            @endif

            <div class="mt-2 flex flex-wrap gap-4">
                <a href="{{ route('book') }}" class="book-now-btn btn-gold">Book now</a>
                <a href="#services" class="btn-ghost">See services</a>
            </div>
        </div>
    </section>

    {{-- ---------- marquee: the menu, scrolling ---------- --}}
    @if ($services->isNotEmpty())
        @php $marquee = $services->pluck('name')->unique()->take(8)->values(); @endphp
        <div class="overflow-hidden border-y border-line py-4" aria-hidden="true">
            <div class="motion-safe-marquee inline-flex animate-marquee whitespace-nowrap font-display text-[32px] uppercase leading-none tracking-[.06em]">
                @for ($run = 0; $run < 4; $run++)
                    @foreach ($marquee as $word)
                        <span class="inline-flex items-center gap-8 pr-8">
                            <span>{{ $word }}</span><span class="text-[14px] text-gold">◆</span>
                        </span>
                    @endforeach
                @endfor
            </div>
        </div>
    @endif

    {{-- ---------- watch the work ---------- --}}
    @if (count($videos))
        <section class="band bg-ink-deep" id="videos" aria-labelledby="videos-title">
            <div class="wrap">
                <div class="mb-12 flex flex-col gap-4">
                    <span class="eyebrow">In motion</span>
                    <h2 id="videos-title" class="headline">Watch the <span class="accent">work.</span></h2>
                </div>

                <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
                    @foreach ($videos as $clip)
                        <video src="{{ $clip['src'] }}" poster="{{ $clip['poster'] }}"
                               muted loop playsinline preload="none" data-autoplay
                               width="360" height="640"
                               class="block aspect-[9/16] w-full rounded bg-surface object-cover"></video>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ---------- services ---------- --}}
    @if ($services->isNotEmpty())
        <section class="band" id="services" aria-labelledby="services-title">
            <div class="wrap">
                <div class="mb-12 flex flex-col gap-4">
                    <span class="eyebrow">Services</span>
                    <h2 id="services-title" class="headline">Your look. Our <span class="accent">craft.</span></h2>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($services->take(4) as $service)
                        <a href="{{ route('book', ['service' => $service->id]) }}"
                           class="book-now-btn group relative isolate flex aspect-[4/3] flex-col justify-end gap-2 overflow-hidden rounded p-6 text-paper no-underline outline outline-1 outline-transparent hover:text-paper hover:outline-gold md:aspect-[3/4]">
                            @if ($service->image)
                                <img src="{{ asset($service->image) }}" alt="" loading="lazy" decoding="async"
                                     width="600" height="800"
                                     class="absolute inset-0 -z-20 h-full w-full object-cover">
                            @else
                                <div class="bg-stripes absolute inset-0 -z-20"></div>
                            @endif
                            <div class="absolute inset-0 -z-10 bg-gradient-to-b from-transparent from-35% to-ink/90" aria-hidden="true"></div>

                            <span class="font-display text-display-m uppercase leading-[.95]">{{ $service->name }}</span>
                            @if ($service->displayDescription())
                                <span class="line-clamp-3 text-[15px] leading-normal">{{ $service->displayDescription() }}</span>
                            @endif
                            <span class="mt-2 text-label font-bold uppercase tracking-tag text-gold">
                                @if ($service->displayPrice()) From {{ $service->displayPrice() }} · @endif Book →
                            </span>
                        </a>
                    @endforeach
                </div>

                <div class="mt-8 flex flex-wrap items-baseline gap-x-6 gap-y-2">
                    <span class="font-display text-[40px] uppercase leading-none">And more.</span>
                    <a href="#prices" class="border-b border-gold pb-1 text-[14px] font-bold uppercase tracking-label no-underline">
                        See the full price list ↓
                    </a>
                </div>

                {{-- The price list, menu-board style. --}}
                <div class="mt-24" id="prices">
                    <h3 class="mb-8 text-[clamp(40px,5vw,64px)] leading-none">Price <span class="accent">list</span></h3>

                    @include('frontend.partials.price-list', ['items' => $services, 'withDuration' => true])

                    @if ($packages->isNotEmpty())
                        <div class="mt-12 rounded border border-gold px-[clamp(16px,3vw,40px)] py-8">
                            <span class="eyebrow">Packages</span>
                            <div class="mt-4">
                                @include('frontend.partials.price-list', ['items' => $packages, 'withDuration' => false, 'bordered' => false])
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- ---------- barbers ---------- --}}
    @if ($barbers->isNotEmpty())
        <section class="band bg-ink-deep" id="barbers" aria-labelledby="barbers-title">
            <div class="wrap">
                <div class="mb-12 flex flex-col gap-4">
                    <span class="eyebrow">Our barbers</span>
                    <h2 id="barbers-title" class="headline">Pick your <span class="accent">chair.</span></h2>
                </div>

                <div class="grid grid-cols-2 gap-[clamp(8px,2vw,16px)] md:grid-cols-3 xl:grid-cols-4">
                    @foreach ($barbers as $barber)
                        @include('frontend.partials.barber-card', [
                            'barber' => $barber,
                            'off' => in_array((int) $barber->id, $offToday, true),
                        ])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ---------- gallery ---------- --}}
    @if ($gallery->isNotEmpty())
        <section class="band" id="gallery" aria-labelledby="gallery-title">
            <div class="wrap">
                <div class="mb-12 flex flex-wrap items-end justify-between gap-6">
                    <div class="flex flex-col gap-4">
                        <span class="eyebrow">Gallery</span>
                        <h2 id="gallery-title" class="headline">Fresh out the <span class="accent">chair.</span></h2>
                    </div>
                    <a href="{{ route('gallery') }}" class="border-b border-gold pb-1 text-[14px] font-bold uppercase tracking-label no-underline">
                        See the gallery →
                    </a>
                </div>

                @include('frontend.partials.gallery-grid', ['works' => $gallery])
            </div>
        </section>
    @endif

    {{-- ---------- inside the shop ---------- --}}
    @if (count($shopPhotos))
        <section class="band border-t border-line" id="shop" aria-labelledby="shop-title">
            <div class="wrap">
                <div class="mb-12 flex flex-col gap-4">
                    <span class="eyebrow">{{ $site->address() ?: 'Downtown Arlington Heights' }} · Walk-ins welcome</span>
                    <h2 id="shop-title" class="headline">Inside the <span class="accent">shop.</span></h2>
                </div>

                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($shopPhotos as $photo)
                        <img src="{{ $photo }}" alt="Inside Nexo Barbershop" loading="lazy" decoding="async"
                             width="800" height="600" class="aspect-[4/3] w-full rounded bg-surface object-cover">
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ---------- reviews ---------- --}}
    @if ($reviews->isNotEmpty() || $rating)
        <section class="band bg-ink-deep" aria-labelledby="reviews-title">
            <div class="wrap">
                <div class="mb-12 flex flex-wrap items-end justify-between gap-8">
                    <h2 id="reviews-title" class="headline">The word is <span class="accent">out.</span></h2>

                    @if ($rating)
                        {{-- Google's numbers, linked to Google's page, so nobody
                             has to take the shop's word for its own rating. --}}
                        <a href="{{ $rating['url'] }}" target="_blank" rel="noopener"
                           class="flex items-center gap-4 rounded border border-line px-6 py-4 text-paper no-underline hover:border-gold hover:text-paper"
                           data-google-rating>
                            <span class="font-display text-[64px] leading-none">{{ $rating['rating'] }}</span>
                            <span class="flex flex-col gap-1">
                                <span class="stars text-[18px]" aria-hidden="true">★★★★★</span>
                                <span class="text-label text-paper-muted">
                                    {{ number_format($rating['count']) }} Google reviews
                                </span>
                            </span>
                        </a>
                    @endif
                </div>

                @if ($reviews->isNotEmpty())
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($reviews as $review)
                            <figure class="m-0 flex flex-col gap-4 rounded bg-surface p-8">
                                @php $stars = max(1, min(5, (int) ($review->rating ?: 5))); @endphp
                                <span class="stars text-[16px]" aria-label="{{ $stars }} out of 5 stars">{{ str_repeat('★', $stars) }}</span>
                                <blockquote class="m-0 text-body-l text-pretty">“{{ $review->message }}”</blockquote>
                                <figcaption class="mt-auto text-label font-bold uppercase tracking-tag text-paper-muted">
                                    {{ $review->name }}
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- ---------- FAQ ---------- --}}
    @if ($faqs->isNotEmpty())
        <section class="band" aria-labelledby="faq-title">
            <div class="mx-auto max-w-prose">
                <h2 id="faq-title" class="headline mb-12">Good to <span class="accent">know.</span></h2>

                {{-- <details>, so every answer opens without JavaScript and
                     is in the page for search engines either way. --}}
                <div class="border-t border-line">
                    @foreach ($faqs as $faq)
                        <details class="group border-b border-line" @if ($loop->first) open @endif>
                            <summary class="flex min-h-[72px] cursor-pointer list-none items-center justify-between gap-6 py-4 text-[19px] font-semibold leading-snug [&::-webkit-details-marker]:hidden">
                                <span>{{ $faq->question }}</span>
                                <span class="font-display text-[32px] leading-none text-gold group-open:hidden" aria-hidden="true">+</span>
                                <span class="hidden font-display text-[32px] leading-none text-gold group-open:inline" aria-hidden="true">–</span>
                            </summary>
                            <p class="m-0 pb-6 pr-12 text-[16px] leading-relaxed text-paper-muted text-pretty">{{ $faq->answer }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ---------- closing ---------- --}}
    <section class="relative isolate overflow-hidden px-gutter py-[clamp(96px,14vw,192px)] text-center"
             aria-labelledby="closing-title">
        @if ($shopPhotos[1] ?? $heroImage)
            <img src="{{ $shopPhotos[1] ?? $heroImage }}" alt="" loading="lazy" decoding="async"
                 width="1600" height="900" class="absolute inset-0 -z-20 h-full w-full object-cover">
        @else
            <div class="bg-stripes absolute inset-0 -z-20"></div>
        @endif
        <div class="absolute inset-0 -z-10 bg-ink/80" aria-hidden="true"></div>

        <h2 id="closing-title" class="text-[clamp(72px,13vw,200px)] leading-[.86]">
            Look sharp.<br><span class="accent">Book now.</span>
        </h2>
        <a href="{{ route('book') }}" class="book-now-btn btn-gold mt-10 h-16 px-14 text-[15px]">Book your cut</a>
    </section>

@endsection
