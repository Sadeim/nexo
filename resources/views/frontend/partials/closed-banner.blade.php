{{--
    The strip above the header, on a day the shop is shut.

    $shopBanner comes from App\View\Composers\SiteChrome, which reads the
    closures and the weekly hours through ShopSettings. Null on an ordinary
    day, so nothing renders at all.

    With online booking switched off there is nothing to book ahead, so the
    strip offers the phone instead.
--}}
@if ($shopBanner)
    <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-gold px-4 py-2 text-center text-[14px] font-semibold leading-snug text-ink"
         role="status" data-shop-banner>
        <span>
            {{ $shopBanner['message'] }}
            @if ($shopBanner['bookable'])
                Online booking is open for the days ahead.
            @endif
        </span>

        @if ($shopBanner['bookable'])
            <a href="{{ route('book') }}"
               class="book-now-btn text-[12px] font-extrabold uppercase tracking-[.1em] text-ink underline hover:text-ink">
                Book ahead
            </a>
        @elseif ($site->phoneHref())
            <a href="{{ $site->phoneHref() }}"
               class="text-[12px] font-extrabold uppercase tracking-[.1em] text-ink underline hover:text-ink">
                Call {{ $site->phone() }}
            </a>
        @endif
    </div>
@endif
