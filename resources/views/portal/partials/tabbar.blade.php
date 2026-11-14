{{-- Bottom tab bar, phones only.

     The same four destinations for every barber, so the portal never changes
     shape under them depending on their data. A manager gets two more — the
     shop's day, and the shop's settings — and that is the only thing that
     differs. The desktop sidebar carries the same list.

     The manager's fifth tab is labelled "Shop" here and "All Bookings" in the
     sidebar, on purpose. Six tabs across a phone leave about sixty pixels
     each, and "ALL BOOKINGS" does not fit in sixty pixels at a size anyone
     can read; the screen's own heading still says All Bookings, so nothing is
     renamed, only abbreviated where the room runs out. --}}
<nav class="p-tabbar {{ $portalIsManager ? 'is-six' : '' }}">
    <a href="{{ $portalRoute('today') }}" class="{{ $portalScreen === 'today' ? 'on' : '' }}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2v2h10V2h2v2h2v18H3V4h2V2h2zm12 8H5v10h14V10z"/></svg>
        Today
    </a>
    <a href="{{ $portalRoute('bookings') }}" class="{{ $portalScreen === 'bookings' ? 'on' : '' }}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v3H3V4zm0 6h18v3H3v-3zm0 6h12v3H3v-3z"/></svg>
        Bookings
    </a>
    <a href="{{ $portalRoute('earnings') }}" class="{{ $portalScreen === 'earnings' ? 'on' : '' }}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 1a11 11 0 100 22 11 11 0 000-22zm1 17h-2v-1.6a4 4 0 01-3-2.4l1.8-.8A2.2 2.2 0 0012 14.4c1 0 1.8-.5 1.8-1.3 0-.8-.7-1.1-2.2-1.6-1.5-.5-3.1-1.1-3.1-3 0-1.5 1.1-2.6 2.5-3V4h2v1.5a3.8 3.8 0 012.7 2.2l-1.8.8A2 2 0 0012 7.4c-1 0-1.6.5-1.6 1.1 0 .8.8 1 2.2 1.5 1.7.6 3.1 1.3 3.1 3.1 0 1.7-1.2 2.8-2.7 3.2V18z"/></svg>
        Earnings
    </a>
    @if ($portalIsManager)
        <a href="{{ $portalRoute('team') }}" class="{{ $portalScreen === 'team' ? 'on' : '' }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a3 3 0 100-6 3 3 0 000 6zm-8 0a3 3 0 100-6 3 3 0 000 6zm0 2c-2.7 0-6 1.3-6 4v2h12v-2c0-2.7-3.3-4-6-4zm8 0c-.6 0-1.3.1-1.9.2 1.2.9 1.9 2 1.9 3.8v2h6v-2c0-2.7-3.3-4-6-4z"/></svg>
            Shop
        </a>
        <a href="{{ $portalRoute('settings') }}" class="{{ $portalScreen === 'settings' ? 'on' : '' }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8a4 4 0 100 8 4 4 0 000-8zm0 6a2 2 0 110-4 2 2 0 010 4zm9.4-2.8l-1.9-.3a7.6 7.6 0 00-.6-1.5l1.2-1.5a.6.6 0 000-.8l-1.7-1.7a.6.6 0 00-.8 0l-1.5 1.2c-.5-.3-1-.5-1.5-.6l-.3-1.9a.6.6 0 00-.6-.5h-2.4a.6.6 0 00-.6.5l-.3 1.9c-.5.1-1 .3-1.5.6L6.4 5.4a.6.6 0 00-.8 0L3.9 7.1a.6.6 0 000 .8l1.2 1.5c-.3.5-.5 1-.6 1.5l-1.9.3a.6.6 0 00-.5.6v2.4a.6.6 0 00.5.6l1.9.3c.1.5.3 1 .6 1.5l-1.2 1.5a.6.6 0 000 .8l1.7 1.7a.6.6 0 00.8 0l1.5-1.2c.5.3 1 .5 1.5.6l.3 1.9a.6.6 0 00.6.5h2.4a.6.6 0 00.6-.5l.3-1.9c.5-.1 1-.3 1.5-.6l1.5 1.2a.6.6 0 00.8 0l1.7-1.7a.6.6 0 000-.8l-1.2-1.5c.3-.5.5-1 .6-1.5l1.9-.3a.6.6 0 00.5-.6v-2.4a.6.6 0 00-.5-.6z"/></svg>
            Settings
        </a>
    @endif
    <a href="{{ $portalRoute('profile') }}" class="{{ $portalScreen === 'profile' ? 'on' : '' }}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a5 5 0 100-10 5 5 0 000 10zm0 2c-4.4 0-8 2.2-8 5v3h16v-3c0-2.8-3.6-5-8-5z"/></svg>
        Profile
    </a>
</nav>
