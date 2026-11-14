{{--
    "Watch the work": the design's four portrait clips.

    POSTER FIRST. What is in the HTML is four lazy poster images — no <video>,
    no video URL the browser would fetch. On a screen 860px and wider,
    frontend_assets/js/site.js puts a muted, looping clip over each poster as
    it scrolls into view and pauses it when it leaves. On a phone the poster
    is all there is: a still frame, and not a byte of video downloaded. Nor
    for anybody who asked their system for less motion.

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
