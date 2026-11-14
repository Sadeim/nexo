{{--
    The site footer.

    Contact details are the shop's settings (Site), and the hours are
    ShopSettings::displayHours() by way of the SiteChrome composer — the same
    source the booking form, the contact page and the barber page read, so
    the footer can never say the shop is open when the form says it is shut.
--}}
<footer class="border-t border-line bg-ink-deep px-gutter pb-8 pt-16 text-paper" id="contact-footer">
    <div class="wrap grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-4">

        <div class="flex flex-col gap-4">
            @if ($site->url('company_logo'))
                <img src="{{ $site->url('company_logo') }}" alt="{{ $site->name() }}" loading="lazy"
                     width="168" height="56" class="h-14 w-auto self-start brightness-0 invert-[.94]">
            @else
                <span class="font-display text-[48px] leading-none tracking-[.08em]">NEXO</span>
            @endif

            @if ($site->get('site_description'))
                <p class="m-0 max-w-[280px] text-[15px] leading-relaxed text-paper-muted">
                    {{ $site->get('site_description') }}
                </p>
            @endif
        </div>

        <nav class="flex flex-col gap-3 text-[15px]" aria-label="Footer">
            <span class="mb-1 text-[12px] font-bold uppercase tracking-[.2em] text-gold">Explore</span>
            @foreach ($siteNav as $link)
                <a href="{{ $link['href'] }}" class="text-paper no-underline hover:text-gold">{{ $link['label'] }}</a>
            @endforeach
            <a href="{{ route('book') }}" class="book-now-btn text-paper no-underline hover:text-gold">Book now</a>
        </nav>

        <div class="flex flex-col gap-3 text-[15px] leading-normal">
            <span class="mb-1 text-[12px] font-bold uppercase tracking-[.2em] text-gold">Visit</span>
            @if ($site->address())
                <address class="not-italic">{{ $site->address() }}</address>
            @endif
            @if ($site->phoneHref())
                <a href="{{ $site->phoneHref() }}" class="text-paper no-underline hover:text-gold">{{ $site->phone() }}</a>
            @endif
            @if ($site->email())
                <a href="mailto:{{ $site->email() }}" class="break-all text-paper no-underline hover:text-gold">{{ $site->email() }}</a>
            @endif
        </div>

        <div class="flex flex-col gap-3 text-[15px]" data-footer-hours>
            <span class="mb-1 text-[12px] font-bold uppercase tracking-[.2em] text-gold">Hours</span>
            @foreach ($footerHours as $row)
                <div class="flex justify-between gap-4">
                    <span>{{ $row['days'] }}</span>
                    <span class="whitespace-nowrap text-paper-muted">{{ $row['hours'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="wrap mt-12 flex flex-wrap justify-between gap-4 border-t border-line pt-6 text-label text-paper-muted">
        <span>
            &copy; {{ now()->year }} {{ $site->name() }} · Build by
            <a href="https://www.sadeim.com" target="_blank" rel="noopener"
               class="font-semibold text-paper no-underline hover:text-gold">Sadeim</a>
        </span>

        <div class="flex gap-6">
            @foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook'] as $network => $label)
                @if ($site->social($network))
                    <a href="{{ $site->social($network) }}" target="_blank" rel="noopener"
                       class="text-[12px] font-semibold uppercase tracking-label text-paper-muted no-underline hover:text-gold">
                        {{ $label }}
                    </a>
                @endif
            @endforeach
        </div>
    </div>
</footer>

{{-- The booking modal, for one more commit. It is replaced by the /book page
     in the next step and deleted with its script; until then booking.js still
     answers a click on .book-now-btn by opening it. --}}
@include('frontend.partials.booking-modal')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script src="{{ \App\Support\Asset::url('frontend_assets/js/booking.js') }}" defer></script>
