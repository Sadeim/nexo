{{--
    Photos in columns, each at its own height — the design's masonry, done
    with CSS columns so it needs no script and no fixed aspect ratios.

    Every image is lazy: the gallery is never the first thing on a page.

    Expects: $works (Collection<Work>)
--}}
<div class="columns-2 gap-2 md:columns-4" data-gallery>
    @foreach ($works as $work)
        <figure class="m-0 mb-2 break-inside-avoid">
            {{-- Four columns on a desk, two on a phone: never wider than
                 about 320px drawn, so 640 covers a 2x screen. --}}
            <img src="{{ \App\Support\Picture::url($work->image, 640) }}"
                 @if ($set = \App\Support\Picture::srcset($work->image, [320, 640]))
                     srcset="{{ $set }}" sizes="(min-width: 860px) 25vw, 50vw"
                 @endif
                 alt="{{ $work->title ?: 'A cut at Nexo Barbershop' }}"
                 loading="lazy" decoding="async" width="600" height="750"
                 class="h-auto w-full rounded bg-surface">
        </figure>
    @endforeach
</div>
