{{--
    The background music's on/off switch: a small gold speaker.

    The music starts by itself on the visitor's first tap anywhere (a browser
    will not play sound before that); this is how they turn it off, and off
    is remembered. The button does nothing without JavaScript, so without it
    the button is not shown (the <noscript> rule in partials/music).
    frontend_assets/js/music.js owns the state: aria-pressed, the label
    ("Play music" / "Pause music") and which icon shows.

    Every copy on a page (header, the phone's book bar) is the same switch.

    Expects: $class (sizing and placement)
--}}
<button type="button" class="group inline-grid shrink-0 place-items-center rounded border border-gold text-gold hover:bg-gold hover:text-ink aria-pressed:bg-gold aria-pressed:text-ink {{ $class ?? 'h-12 w-12' }}"
        aria-pressed="false" aria-label="Play music" title="Music" data-music-toggle>
    {{-- Off: the speaker, silent. --}}
    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" class="group-aria-pressed:hidden">
        <path fill="currentColor" d="M3 9v6h4l5 4V5L7 9H3z"/>
        <path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M16 9l5 6M21 9l-5 6"/>
    </svg>
    {{-- On: the speaker, sounding. --}}
    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" class="hidden group-aria-pressed:block">
        <path fill="currentColor" d="M3 9v6h4l5 4V5L7 9H3z"/>
        <path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M15.5 8.5a5 5 0 010 7M18.5 5.5a9 9 0 010 13"/>
    </svg>
</button>
