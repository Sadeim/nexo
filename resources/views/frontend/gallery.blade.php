@extends('frontend.layouts.app')
@section('title', 'Gallery — '.$site->name())
@section('description', 'Fades, cuts and shaves fresh out of the chair at Nexo Barbershop in Arlington Heights.')

{{-- Gallery.dc.html. The photos are the works table, as before — every one
     with an image, the featured ones first. --}}

@section('content')
    @include('frontend.partials.page-head', [
        'eyebrow' => 'Gallery', 'before' => 'Fresh out the', 'accent' => 'chair.', 'id' => 'gallery-title',
    ])

    @if (count($videos))
        <section class="px-gutter pt-[clamp(40px,6vw,72px)]" aria-label="Videos">
            <div class="wrap grid grid-cols-2 gap-2 md:grid-cols-4">
                @foreach ($videos as $clip)
                    <video src="{{ $clip['src'] }}" poster="{{ $clip['poster'] }}"
                           muted loop playsinline preload="none" data-autoplay
                           width="360" height="640"
                           class="block aspect-[9/16] w-full rounded bg-surface object-cover"></video>
                @endforeach
            </div>
        </section>
    @endif

    <section class="px-gutter pb-section pt-[clamp(40px,6vw,72px)]" aria-labelledby="gallery-title">
        <div class="wrap">
            @if ($works->isEmpty())
                <p class="m-0 text-body-l text-paper-muted">New photos are on their way.</p>
            @else
                @include('frontend.partials.gallery-grid', ['works' => $works])
            @endif
        </div>
    </section>

    <section class="band border-t border-line bg-ink-deep text-center" aria-labelledby="gallery-cta">
        <h2 id="gallery-cta" class="text-[clamp(56px,9vw,128px)] leading-[.88]">Your turn. <span class="accent">Book now.</span></h2>
        <a href="{{ route('book') }}" class="book-now-btn btn-gold mt-8">Book your cut</a>
    </section>
@endsection
