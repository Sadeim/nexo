{{--
    A featured service as a tall photo card, linking to /book with the
    service chosen. The shop's own photo when it has uploaded one, else the
    design's (PublicSite::serviceImages); the stripe only if neither exists.

    Expects: $service (Service), $image (?SiteImage)
--}}
<a href="{{ route('book', ['service' => $service->id]) }}"
   class="book-now-btn group relative isolate flex aspect-[4/3] flex-col justify-end gap-2 overflow-hidden rounded p-6 text-paper no-underline outline outline-1 outline-transparent hover:text-paper hover:outline-gold md:aspect-[3/4]">
    @if (! empty($image))
        @include('frontend.partials.picture', [
            'image' => $image, 'width' => 640, 'sizes' => '(min-width: 960px) 25vw, (min-width: 560px) 50vw, 100vw',
            'alt' => '', 'class' => 'absolute inset-0 -z-20 h-full w-full object-cover',
        ])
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
