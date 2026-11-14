{{--
    The phone's sticky Book now, along the bottom edge.

    Phones only: at 860px and up the header carries the same button. A page
    that IS the booking flow opts out with @section('no_book_bar').
--}}
<div class="fixed inset-x-0 bottom-0 z-[60] border-t border-line bg-ink/95 px-4 py-2 backdrop-blur-md md:hidden"
     data-book-bar>
    <a href="{{ route('book') }}" class="book-now-btn btn-gold flex w-full text-[15px] tracking-tag">
        Book now
    </a>
</div>
