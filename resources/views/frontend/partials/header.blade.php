{{--
    The site header: logo, five links, the music's switch and Book now.

    Sticky, translucent, 72px. Below 860px the links fold into a menu that
    opens beneath the bar; frontend_assets/js/site.js does the opening, and
    without JavaScript the <noscript> rule leaves the menu simply open.

    Every booking control on the site carries .book-now-btn and links to
    /book. There is no modal: the class is how the tests and the deploy smoke
    check find the booking entry points, nothing more.
--}}
<header class="sticky top-0 z-50 border-b border-line bg-ink/90 backdrop-blur-md" data-site-header>
    <div class="flex h-header items-center justify-between gap-6 px-gutter">

        <a href="{{ route('home') }}" class="flex items-center text-paper no-underline hover:text-paper"
           aria-label="{{ $site->name() }} — home">
            @if ($site->url('company_logo'))
                {{-- The mark as supplied, knocked out to off-white. --}}
                <img src="{{ $site->url('company_logo') }}" alt="{{ $site->name() }}"
                     width="120" height="40" class="h-10 w-auto brightness-0 invert-[.94]">
            @else
                <span class="font-display text-[36px] leading-none tracking-[.08em]">NEXO</span>
            @endif
        </a>

        <nav class="hidden items-center gap-8 md:flex" aria-label="Main">
            @foreach ($siteNav as $link)
                <a href="{{ $link['href'] }}"
                   class="text-label font-semibold uppercase tracking-label no-underline {{ $link['active'] ? 'text-gold' : 'text-paper hover:text-gold' }}"
                   @if ($link['active']) aria-current="page" @endif>
                    {{ $link['label'] }}
                </a>
            @endforeach

            {{-- The music's switch. On a phone it is in the book bar. --}}
            @hasSection('no_music')
            @else
                @include('frontend.partials.music-toggle', ['class' => 'h-12 w-12'])
            @endif

            <a href="{{ route('book') }}"
               class="book-now-btn btn-gold h-btn-sm px-6 text-label">
                Book now
            </a>
        </nav>

        <button type="button"
                class="grid h-12 w-12 place-items-center rounded border border-line text-[12px] font-semibold tracking-[.1em] text-paper md:hidden"
                aria-controls="site-menu" aria-expanded="false" data-menu-toggle>
            <span data-menu-label>MENU</span>
        </button>
    </div>

    {{-- Block, not flex: a display utility would outrank the [hidden]
         attribute (same specificity, later in the file) and the menu would
         never close. The links are block-level and stack on their own. --}}
    <nav id="site-menu" class="border-t border-line bg-ink px-4 pb-6 pt-2 md:hidden" hidden
         aria-label="Main">
        @foreach ($siteNav as $link)
            <a href="{{ $link['href'] }}"
               class="flex min-h-[56px] items-center border-b border-line font-display text-[32px] uppercase leading-none tracking-[.04em] no-underline {{ $link['active'] ? 'text-gold' : 'text-paper' }}"
               @if ($link['active']) aria-current="page" @endif>
                {{ $link['label'] }}
            </a>
        @endforeach

        @if ($site->phoneHref())
            <a href="{{ $site->phoneHref() }}" class="mt-4 block text-[15px] text-paper-muted no-underline">
                {{ $site->phone() }}
            </a>
        @endif
    </nav>

    <noscript>
        <style>#site-menu { display: block !important; } [data-menu-toggle] { display: none !important; }</style>
    </noscript>
</header>
