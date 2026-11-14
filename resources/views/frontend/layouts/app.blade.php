{{--
    The public site's one layout.

    Everything it pulls in goes through App\Support\Asset::url(), which puts
    the file's own fingerprint on the URL. This host caches static files for
    seven days without revalidating, so an unfingerprinted stylesheet is one
    that stays a week out of date after every deploy.

    No CDN scripts. The old layout loaded Tailwind's in-browser compiler from
    a CDN on every page — a 300 KB script that restyled the page after it had
    already painted. The stylesheet is compiled now (npm run build:css).

    Header, footer, nav and the closed banner are filled by
    App\View\Composers\SiteChrome, which is bound to this view only.
--}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $site->name())</title>

    {{-- A page's own description, or the site's. Pages set it with
         @section('description') rather than pushing a second meta tag. --}}
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @elseif ($site->get('site_description'))
        <meta name="description" content="{{ $site->get('site_description') }}">
    @endif

    <meta name="theme-color" content="#111110">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Both faces, before the stylesheet asks for them. The URLs carry the
         same fingerprint as the url() inside app.css (scripts/build-frontend.mjs),
         so each is one request, not two. --}}
    <link rel="preload" href="{{ \App\Support\Asset::url('frontend_assets/fonts/league-gothic-latin.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ \App\Support\Asset::url('frontend_assets/fonts/hanken-grotesk-latin-var.woff2') }}"
          as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('frontend_assets/css/app.css') }}">

    @if ($site->url('browser_icon'))
        <link rel="icon" href="{{ $site->url('browser_icon') }}">
    @endif

    @stack('meta')

    {{-- Google Ads, on the public site only.
         Not in admin.layouts.head and not in portal.layouts.head: those are
         private pages and a marketing tag does not belong on them. Rendered
         only when an id is configured, so local and staging stay clean. --}}
    @if (config('services.google_ads.id'))
        <!-- Google tag (gtag.js) -->
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('services.google_ads.id') }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '{{ config('services.google_ads.id') }}');
        </script>
    @endif

    @stack('head')
</head>

{{-- Room at the bottom for the phone's sticky Book bar, on every page that
     shows it. --}}
<body class="bg-ink text-paper @hasSection('no_book_bar') @else pb-[72px] md:pb-0 @endif">

    <a href="#main"
       class="sr-only z-[70] bg-gold px-4 py-3 font-bold text-ink focus:not-sr-only focus:fixed focus:left-4 focus:top-4">
        Skip to content
    </a>

    {{-- The booking flow is a task, not a page to browse: it gets the logo
         and a way out, and none of the rest. --}}
    @hasSection('minimal_chrome')
        @include('frontend.partials.header-minimal')
    @else
        @include('frontend.partials.closed-banner')
        @include('frontend.partials.header')
    @endif

    <main id="main">
        @yield('content')
    </main>

    @hasSection('minimal_chrome')
    @else
        @include('frontend.partials.footer')
    @endif

    {{-- A page may give the bar its own words and destination — the
         barber's page says "Book with Eddie" and goes to /book?barber=eddie.
         Sections are stored escaped, so they are printed raw here. --}}
    @hasSection('no_book_bar')
    @else
        @include('frontend.partials.book-bar', [
            'bookBarLabel' => View::hasSection('book_bar_label') ? View::yieldContent('book_bar_label') : null,
            'bookBarBarber' => View::hasSection('book_bar_barber') ? View::yieldContent('book_bar_barber') : null,
        ])
    @endif

    @hasSection('no_music')
    @else
        @include('frontend.partials.music')
    @endif

    <script src="{{ \App\Support\Asset::url('frontend_assets/js/site.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
