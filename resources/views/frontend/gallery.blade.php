@extends('frontend.layouts.app')
@section('title', 'Gallery — '.$site->name())
@section('description', 'Fades, cuts and shaves fresh out of the chair at Nexo Barbershop in Arlington Heights.')

{{-- Gallery.dc.html. The shop's own works first — every one with a real
     upload, the featured ones first — then the design's photos for the
     places the design draws that are still empty. --}}

@section('content')
    @include('frontend.partials.page-head', [
        'eyebrow' => 'Gallery', 'before' => 'Fresh out the', 'accent' => 'chair.', 'id' => 'gallery-title',
    ])

    @if (count($videos))
        <section class="px-gutter pt-[clamp(40px,6vw,72px)]" aria-label="Videos">
            <div class="wrap">
                @include('frontend.partials.video-grid', ['videos' => $videos])
            </div>
        </section>
    @endif

    <section class="px-gutter pb-section pt-[clamp(40px,6vw,72px)]" aria-labelledby="gallery-title">
        <div class="wrap">
            @if (! count($gallery))
                <p class="m-0 text-body-l text-paper-muted">New photos are on their way.</p>
            @else
                @include('frontend.partials.gallery-grid', ['items' => $gallery])
            @endif
        </div>
    </section>

    <section class="band border-t border-line bg-ink-deep text-center" aria-labelledby="gallery-cta">
        <h2 id="gallery-cta" class="text-[clamp(56px,9vw,128px)] leading-[.88]">Your turn. <span class="accent">Book now.</span></h2>
        <a href="{{ route('book') }}" class="book-now-btn btn-gold mt-8">Book your cut</a>
    </section>
@endsection
