@extends('frontend.layouts.app')
@section('title', 'Book an appointment — Nexo Barbershop')
@section('no_book_bar', true)

{{-- Placeholder for one commit; the booking flow replaces it in the next. --}}
@section('content')
    <section class="band">
        <div class="wrap flex flex-col gap-6">
            <span class="eyebrow">Book</span>
            <h1 class="headline">Book your <span class="accent">cut.</span></h1>
            @if ($site->phoneHref())
                <a href="{{ $site->phoneHref() }}" class="btn-gold self-start">Call {{ $site->phone() }}</a>
            @endif
        </div>
    </section>
@endsection
