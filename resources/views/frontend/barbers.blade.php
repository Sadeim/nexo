@extends('frontend.layouts.app')
@section('title', 'Our barbers — Nexo Barbershop')
@section('description', 'Meet the barbers at Nexo Barbershop in downtown Arlington Heights, and book a chair with the one you want.')

@section('content')
    <section class="band" aria-labelledby="barbers-title">
        <div class="wrap">
            <div class="mb-12 flex flex-col gap-4">
                <span class="eyebrow">Our barbers</span>
                <h1 id="barbers-title" class="headline">Pick your <span class="accent">chair.</span></h1>
            </div>

            @if ($barbers->isEmpty())
                <p class="text-body-l text-paper-muted">
                    Our team page is being updated. Any barber can take you —
                    <a href="{{ route('book') }}" class="book-now-btn">book a time</a> and we will fit you in.
                </p>
            @else
                <div class="grid grid-cols-2 gap-[clamp(8px,2vw,16px)] md:grid-cols-3 xl:grid-cols-4">
                    @foreach ($barbers as $barber)
                        @include('frontend.partials.barber-card', [
                            'barber' => $barber,
                            'off' => in_array((int) $barber->id, $offToday, true),
                        ])
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
