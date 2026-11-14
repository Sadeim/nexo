{{--
    The phone's sticky Book now, along the bottom edge.

    Phones only: at 860px and up the header carries the same button. A page
    that IS the booking flow opts out with @section('no_book_bar'); a page
    about one barber sets book_bar_label and book_bar_barber.

    $bookBarLabel arrives already escaped (it is a Blade section), hence {!! !!}.
--}}
<div class="fixed inset-x-0 bottom-0 z-[60] flex gap-2 border-t border-line bg-ink/95 px-4 py-2 backdrop-blur-md md:hidden"
     data-book-bar>
    {{-- The music's switch, on a phone (the header carries it at 860px+). --}}
    @hasSection('no_music')
    @else
        @include('frontend.partials.music-toggle', ['class' => 'h-14 w-14'])
    @endif

    <a href="{{ ! empty($bookBarBarber) ? route('book', ['barber' => html_entity_decode($bookBarBarber)]) : route('book') }}"
       class="book-now-btn btn-gold flex min-w-0 flex-1 text-[15px] tracking-tag">
        {!! ! empty($bookBarLabel) ? $bookBarLabel : 'Book now' !!}
    </a>
</div>
