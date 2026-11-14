{{--
    One barber as a card: photo, name, title, and Book with.

    Used by the homepage and the barbers page. "Off today" comes from the
    barber's own hours (EmployeeAvailability), not from anything typed into a
    profile, so it is true on the day it is shown.

    Expects: $barber (Employee), $off (bool), $eager (bool — for the cards a
             page shows above the fold, where a lazy photo is a slow one)
--}}
@php
    $off = $off ?? false;
    $eager = $eager ?? false;
@endphp

<article class="flex flex-col overflow-hidden rounded bg-surface" data-barber-card="{{ $barber->slug }}">
    <a href="{{ route('barbers.show', $barber->slug) }}"
       class="relative block aspect-[4/5] overflow-hidden {{ $off ? 'grayscale brightness-[.7]' : '' }}"
       tabindex="-1" aria-hidden="true">
        @include('frontend.partials.barber-photo', ['barber' => $barber, 'classes' => '', 'initials' => 'text-[72px]', 'eager' => $eager])

        @if ($off)
            <span class="tag absolute left-4 top-4">Off today</span>
        @endif
    </a>

    <div class="flex flex-1 flex-col gap-1 p-[clamp(12px,3.5vw,24px)]">
        <a href="{{ route('barbers.show', $barber->slug) }}"
           class="font-display text-[clamp(32px,8vw,48px)] uppercase leading-none text-paper no-underline hover:text-gold">
            {{ $barber->first_name }}
        </a>
        <span class="mb-4 text-label font-semibold uppercase tracking-tag text-paper-muted">
            {{ $barber->title ?: 'Barber' }}
        </span>

        <a href="{{ route('book', ['barber' => $barber->slug]) }}"
           class="book-now-btn btn-line mt-auto text-[clamp(11px,3vw,13px)]">
            Book with {{ $barber->first_name }}
        </a>
    </div>
</article>
