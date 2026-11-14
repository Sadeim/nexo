@extends('frontend.layouts.app')

{{-- One barber — Barber Profile.dc.html, on the barber's own row. --}}

@section('title', $barber->name . ' — Barber at Nexo Barbershop')

{{-- Search results get the opening of the bio, trimmed on a word boundary so
     it does not stop mid-word. --}}
@section('description', $barber->bio
    ? Str::limit(preg_replace('/\s+/', ' ', strip_tags($barber->bio)), 155)
    : $barber->name . ($barber->title ? ', ' . $barber->title : '') . ' at Nexo Barbershop, Arlington Heights.')

@section('book_bar_label', 'Book with ' . $barber->first_name)
@section('book_bar_barber', $barber->slug)

@push('meta')
    @php
        $description = $barber->bio
            ? Str::limit(preg_replace('/\s+/', ' ', strip_tags($barber->bio)), 155)
            : $barber->name . ($barber->title ? ', ' . $barber->title : '') . ' at Nexo Barbershop, Arlington Heights.';

        // A barber with no photo falls back to the site's own icon rather than
        // leaving the tag off, which renders as a bare grey link.
        $ogImage = $barber->photo_path
            ? asset($barber->photo_path)
            : $site->url('browser_icon');
    @endphp
    <meta property="og:type" content="profile">
    <meta property="og:title" content="{{ $barber->name }} — Barber at Nexo Barbershop">
    <meta property="og:description" content="{{ $description }}">
    @if ($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
    @endif
    <meta property="og:url" content="{{ route('barbers.show', $barber->slug) }}">
    <meta name="twitter:card" content="summary_large_image">
@endpush

@section('content')
<div class="wrap grid items-start gap-[clamp(32px,5vw,80px)] px-gutter pb-section pt-[clamp(24px,4vw,64px)] md:grid-cols-2">

    {{-- The photo is this page's largest image, so it is not lazy. --}}
    <div class="aspect-[4/5] overflow-hidden rounded {{ ($today['state'] ?? null) === 'off' ? 'grayscale' : '' }}">
        @include('frontend.partials.barber-photo', [
            'barber'   => $barber,
            'classes'  => '',
            'initials' => 'text-[clamp(96px,14vw,176px)]',
            'eager'    => true,
            'priority' => true,
            'sizes'    => '(min-width: 860px) 50vw, 100vw',
        ])
    </div>

    <div class="flex flex-col gap-8">
        <div class="flex flex-col gap-2">
            <a href="{{ route('barbers.index') }}"
               class="mb-4 self-start text-label font-semibold uppercase tracking-label text-paper-muted no-underline hover:text-paper">
                &larr; All barbers
            </a>
            <span class="eyebrow">{{ $barber->title ?: 'Barber' }}</span>
            <div class="flex flex-wrap items-end gap-4">
                <h1 class="text-[clamp(96px,14vw,176px)] leading-[.84]">{{ $barber->first_name }}</h1>
                @if (($today['state'] ?? null) === 'off')
                    <span class="tag mb-3">Off today</span>
                @endif
            </div>
            @if ($barber->first_name !== $barber->name)
                {{-- The display face shows the first name, as the design
                     does; the full name stays on the page for search and for
                     anybody asking for him by it. --}}
                <span class="text-[15px] text-paper-muted">{{ $barber->name }}</span>
            @endif
        </div>

        {{-- Today, from his own hours and the same slots /book offers. --}}
        @if ($today)
            <div class="flex items-center gap-3 rounded bg-surface p-4 text-[15px]" data-barber-today="{{ $today['state'] }}">
                <span class="h-2 w-2 flex-none rounded-full {{ $today['state'] === 'in' ? 'bg-ok' : 'bg-paper-dim' }}" aria-hidden="true"></span>
                <span>
                    @php
                        // "in again tomorrow", "in again on Thursday".
                        $when = ($today['back'] ?? null) === 'tomorrow' ? 'tomorrow' : 'on '.($today['back'] ?? '');
                    @endphp
                    @if ($today['state'] === 'in')
                        <strong>In today, {{ $today['hours'] }}.</strong>
                        @if ($today['next'])
                            Next opening {{ $today['next'] }}.
                        @elseif ($today['back'])
                            No openings left today — in again {{ $when }}.
                        @else
                            No openings left today.
                        @endif
                    @elseif ($today['state'] === 'off')
                        <strong>Off today.</strong>
                        @if ($today['back'])
                            Back {{ $today['back'] }}.
                        @endif
                    @else
                        <strong>The shop is closed today.</strong>
                        @if ($today['back'])
                            {{ $barber->first_name }} is in {{ $when }}.
                        @endif
                    @endif
                </span>
            </div>
        @endif

        @if ($barber->bio)
            {{-- Escaped first, then newlines become breaks: the bio is free
                 text typed by the owner, not markup. --}}
            <p class="m-0 max-w-[560px] text-[17px] leading-[1.65] text-pretty">{!! nl2br(e($barber->bio)) !!}</p>
        @endif

        <a href="{{ route('book', ['barber' => $barber->slug]) }}" class="book-now-btn btn-gold self-start">
            Book with {{ $barber->first_name }}
        </a>

        @if ($specialties->isNotEmpty())
            <div>
                <h2 class="mb-2 text-display-s tracking-[.02em]">Specialties</h2>
                @include('frontend.partials.price-list', ['items' => $specialties, 'withDuration' => true, 'single' => true])
            </div>
        @endif

        <div class="grid gap-8 sm:grid-cols-2">
            <div class="flex flex-col gap-3 text-[15px]">
                <span class="text-[12px] font-bold uppercase tracking-[.2em] text-gold">Shop hours</span>
                @foreach ($shopHours as $entry)
                    <div class="flex justify-between gap-4">
                        <span>{{ $entry['days'] }}</span>
                        {{-- Shortened the way the footer shortens them
                             ("9 am – 7 pm"), so the two never disagree in
                             form either. --}}
                        <span class="whitespace-nowrap text-paper-muted">
                            @if ($entry['closed'])
                                Closed
                            @else
                                {{ \App\View\Composers\SiteChrome::short($entry['open']) }} &ndash; {{ \App\View\Composers\SiteChrome::short($entry['close']) }}
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>

            @if ($barber->instagram)
                <div class="flex flex-col gap-3 text-[15px]">
                    <span class="text-[12px] font-bold uppercase tracking-[.2em] text-gold">Instagram</span>
                    <a href="https://instagram.com/{{ $barber->instagram }}" target="_blank" rel="noopener noreferrer"
                       class="font-semibold text-paper no-underline hover:text-gold">
                        &#64;{{ $barber->instagram }} <span aria-hidden="true">↗</span>
                    </a>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
