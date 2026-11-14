{{--
    Photos in columns, each at its own height — the design's masonry, done
    with CSS columns so it needs no script and no fixed aspect ratios.

    Every image is lazy: the gallery is never the first thing on a page.

    Expects: $works (Collection<Work>)
--}}
<div class="columns-2 gap-2 md:columns-4" data-gallery>
    @foreach ($works as $work)
        <figure class="m-0 mb-2 break-inside-avoid">
            <img src="{{ asset($work->image) }}" alt="{{ $work->title ?: 'A cut at Nexo Barbershop' }}"
                 loading="lazy" decoding="async" width="600" height="750"
                 class="h-auto w-full rounded bg-surface">
        </figure>
    @endforeach
</div>
