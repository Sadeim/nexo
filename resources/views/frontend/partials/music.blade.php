{{--
    The background music: one <audio> for the page, and its script.

    preload="none" and no autoplay attribute: the file (about 380 KB) is not
    downloaded until it starts — on the visitor's first tap anywhere, which is
    the earliest a browser allows sound (music.js) — or never, for a visitor
    who has turned it off.
    The track is the Claude Design project's own synth, rendered to a loop
    (scripts/render-music.mjs).

    Public pages only. The portal and the dashboard have their own layouts
    and never include this; a page in this layout that must stay quiet (the
    booking confirmation) says @section('no_music'), and the booking form
    silences it from step 4 on (music.js).
--}}
@php $musicUrl = \App\Support\Media::fileUrl((string) config('site.design.music')); @endphp
@if ($musicUrl)
    <audio src="{{ $musicUrl }}" preload="none" loop data-site-music></audio>
    <noscript><style>[data-music-toggle] { display: none !important; }</style></noscript>
    <script src="{{ \App\Support\Asset::url('frontend_assets/js/music.js') }}" defer></script>
@endif
