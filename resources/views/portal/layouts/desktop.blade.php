{{-- Desk chrome: a fixed sidebar carrying the barber's identity and the same
     four destinations as the phone's tab bar, with the page beside it. --}}
<!doctype html>
<html lang="en">
<head>
    @include('portal.layouts.head')
</head>
<body class="v-desktop">

    <div class="d-shell">

        <aside class="d-sidebar">
            <div class="d-mark">Nexo</div>

            @if ($portalUser)
                <div class="d-who">
                    @if ($portalUser->photo_path)
                        <img class="d-avatar" src="{{ asset($portalUser->photo_path) }}" alt="">
                    @else
                        {{-- No photo on file: initials rather than a broken frame. --}}
                        <div class="d-avatar d-avatar-blank">{{ Str::substr($portalUser->name, 0, 1) }}</div>
                    @endif
                    <div class="d-who-text">
                        <div class="d-who-name">{{ $portalUser->name }}</div>
                        <div class="d-who-title">{{ $portalUser->title ?: 'Barber' }}</div>
                    </div>
                </div>
            @endif

            <nav class="d-nav">
                {{-- All Bookings and Settings only for a manager: they read
                     and write beyond the signed-in barber's own work, and
                     their routes refuse anyone else anyway.

                     My hours is not a nav entry in either chrome: it is a
                     section of Profile, reached from there and from the hours
                     line at the top of Today. Two ways in, no third tab. --}}
                @foreach (array_filter([
                    'today' => 'Today',
                    'bookings' => 'Bookings',
                    'team' => $portalIsManager ? 'All Bookings' : null,
                    'earnings' => 'Earnings',
                    'settings' => $portalIsManager ? 'Settings' : null,
                    'profile' => 'Profile',
                ]) as $screen => $label)
                    <a href="{{ $portalRoute($screen) }}"
                       class="{{ $portalScreen === $screen ? 'on' : '' }}">{{ $label }}</a>
                @endforeach
            </nav>

            <form class="d-logout" method="POST" action="{{ $portalRoute('logout') }}">
                @csrf
                <button type="submit">Log out</button>
            </form>
        </aside>

        <div class="d-content">
            <header class="d-header">
                <div>
                    <div class="p-heading">
                        <h1>@yield('heading')</h1>
                        {{-- Who the portal thinks you are. The one piece of chrome
                             that differs between a barber and the owner, and the
                             reason the screens below look different. --}}
                        @if ($portalIsManager)
                            <span class="p-badge p-badge-manager">Manager</span>
                        @endif
                    </div>
                    @hasSection('meta')
                        <div class="d-sub">@yield('meta')</div>
                    @endif
                </div>
                <div class="d-header-actions">@yield('desktop_actions')</div>
            </header>

            <main class="d-main">
                @include('portal.partials.flash')
                @yield('content')
            </main>
        </div>
    </div>

    <script src="{{ \App\Support\Portal::asset('portal_assets/js/portal.js') }}" defer></script>
</body>
</html>
