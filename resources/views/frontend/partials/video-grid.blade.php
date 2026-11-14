{{--
    "Watch the work": the design's four portrait clips.

    POSTER FIRST. What is in the HTML is four lazy poster images — no <video>,
    no video URL the browser would fetch. frontend_assets/js/site.js puts a
    muted, looping clip over each poster as it scrolls into view, on phones
    too, and pauses it when it leaves; a clip downloads only once its box is
    on screen. Anybody who asked their system for less motion keeps the
    posters, and so does a phone that refuses autoplay (Low Power Mode) until
    the visitor's first tap.

    Expects: $videos (list<array{src:string, poster:SiteImage}>)
--}}
<div class="grid grid-cols-2 gap-2 md:grid-cols-4" data-video-grid>
    @foreach ($videos as $clip)
        <div class="relative aspect-[9/16] overflow-hidden rounded bg-surface" data-video="{{ $clip['src'] }}">
            @include('frontend.partials.picture', [
                'image' => $clip['poster'], 'width' => 464, 'sizes' => '(min-width: 860px) 25vw, 50vw', 'alt' => '',
                'class' => 'absolute inset-0 h-full w-full object-cover',
            ])
        </div>
    @endforeach
</div>
