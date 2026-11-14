@extends('frontend.layouts.app')
@section('title', 'Our barbers — '.$site->name())
@section('description', 'Meet the barbers at Nexo Barbershop in downtown Arlington Heights, and book a chair with the one you want.')

{{-- Barbers.dc.html. "Off today" on a card is that barber's own hours. --}}

@php
    // "Six barbers, one standard." — counted, not typed, so it stays true.
    $words = [2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six', 7 => 'Seven',
              8 => 'Eight', 9 => 'Nine', 10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve'];
    $count = $barbers->count();
    $intro = $count >= 2
        ? ($words[$count] ?? $count).' barbers, one standard. Choose who you want and book a time that works.'
        : 'Choose who you want and book a time that works.';
@endphp

@section('content')
    @include('frontend.partials.page-head', [
        'eyebrow' => 'Our barbers', 'before' => 'Pick your', 'accent' => 'chair.',
        'intro' => $intro, 'id' => 'barbers-title',
    ])

    <section class="px-gutter pb-section pt-[clamp(40px,6vw,72px)]" aria-labelledby="barbers-title">
        <div class="wrap">
            @if ($barbers->isEmpty())
                <p class="m-0 text-body-l text-paper-muted">
                    Our team page is being updated. Any barber can take you —
                    <a href="{{ route('book') }}" class="book-now-btn">book a time</a> and we will fit you in.
                </p>
            @else
                <div class="grid grid-cols-2 gap-[clamp(8px,2vw,16px)] md:grid-cols-3 xl:grid-cols-4">
                    @foreach ($barbers as $barber)
                        {{-- The first row is above the fold on a desk, and
                             a lazy photo there is the page's slowest paint. --}}
                        @include('frontend.partials.barber-card', [
                            'barber' => $barber,
                            'off' => in_array((int) $barber->id, $offToday, true),
                            'eager' => $loop->index < 4,
                        ])
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
