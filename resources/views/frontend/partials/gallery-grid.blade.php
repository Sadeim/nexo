{{--
    Photos in columns, each at its own height — the design's masonry, done
    with CSS columns so it needs no script and no fixed aspect ratios.

    The shop's own works and the design's photos arrive as one list
    (PublicSite::gallery); this draws them the same way.

    Every image is lazy: the gallery is never the first thing on a page.

    Expects: $items (list<array{image:SiteImage, alt:string}>)
--}}
<div class="columns-2 gap-2 md:columns-4" data-gallery>
    @foreach ($items as $item)
        <figure class="m-0 mb-2 break-inside-avoid">
            {{-- Four columns on a desk, two on a phone: never wider than
                 about 320px drawn, so 640 covers a 2x screen. --}}
            @include('frontend.partials.picture', [
                'image' => $item['image'], 'width' => 640, 'sizes' => '(min-width: 860px) 25vw, 50vw',
                'uploadWidths' => [320, 640], 'alt' => $item['alt'], 'class' => 'h-auto w-full rounded bg-surface',
            ])
        </figure>
    @endforeach
</div>
