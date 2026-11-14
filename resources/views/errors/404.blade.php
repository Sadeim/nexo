@extends('frontend.layouts.app')
@section('title', 'Page not found — '.($site ?? \App\Support\Site::current())->name())

{{--
    404.dc.html. Every 404 on the site lands here — a mistyped address, an
    unpublished barber's old link, an unsigned booking confirmation — so it
    says nothing about why, and offers the two places worth going.
--}}

@section('content')
<div class="flex min-h-[calc(100vh-72px)] flex-col items-center justify-center gap-6 px-4 py-24 text-center">
    <span class="font-display text-[clamp(160px,30vw,320px)] leading-[.8] text-surface [-webkit-text-stroke:1px_theme(colors.gold.DEFAULT)]"
          aria-hidden="true">404</span>
    <h1 class="text-[clamp(48px,7vw,88px)] leading-[.9]">Wrong <span class="accent">chair.</span></h1>
    <p class="m-0 max-w-[400px] text-[17px] leading-normal text-paper-muted">
        This page does not exist. Head back home or book your next cut.
    </p>
    <div class="mt-2 flex flex-wrap justify-center gap-4">
        <a href="{{ route('book') }}" class="book-now-btn btn-gold">Book now</a>
        <a href="{{ route('home') }}" class="btn-ghost">Back home</a>
    </div>
</div>
@endsection
