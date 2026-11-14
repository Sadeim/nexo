@extends('frontend.layouts.app')
@section('title', 'You\'re booked — '.$site->name())
@section('minimal_chrome', true)
@section('no_book_bar', true)
@section('no_music', true)

{{--
    Step five: the confirmation, at a signed URL (BookingPageController).

    Built from the booking row, not from what the browser remembers, so a
    customer who opens the link again tomorrow sees what the shop has — a
    reassigned barber, a cancellation — rather than what they picked.

    It does not claim a text was sent. The shop sends a confirmation EMAIL
    when there is an address, and the wording here is the store endpoint's
    own, so the page and the response cannot promise different things.

    The page is the customer's own record and may be forwarded, so it shows
    the first name and the last four digits of the phone, not the whole of
    either.
--}}

@php
    $when = \Carbon\Carbon::parse($booking->date)->format('l, F j')
        .' · '.\Carbon\Carbon::parse($booking->time)->format('g:i A');
    $digits = preg_replace('/\D+/', '', (string) $booking->phone);
    $firstName = \Illuminate\Support\Str::before(trim((string) $booking->name).' ', ' ');
    $cancelled = $booking->status === \App\Models\Booking::STATUS_CANCELLED;
    $rows = array_filter([
        'Service' => $booking->service
            ? $booking->service->name.($booking->service->displayPrice() ? ' · '.$booking->service->displayPrice() : '')
            : null,
        'Barber' => $booking->barber?->name ?? 'Any available barber',
        'When' => $when,
        'Where' => $site->address(),
    ]);
@endphp

@section('content')
<div class="wrap px-gutter pb-16 pt-[clamp(24px,4vw,48px)]">
    @include('frontend.partials.book-progress', ['current' => 5])
    <p class="m-0 mb-8 text-label text-paper-muted">Step 5 of 5 · Confirmed</p>

    <section class="mx-auto flex max-w-[560px] flex-col items-center gap-6 pt-4 text-center" aria-labelledby="confirmed-title">
        @if ($cancelled)
            <h1 id="confirmed-title" class="text-[clamp(64px,9vw,112px)] leading-[.88]">
                This booking was <span class="accent">cancelled.</span>
            </h1>
            <p class="m-0 text-[16px] leading-normal text-paper-muted">
                @if ($site->phoneHref())
                    If that is a surprise, call us on <a href="{{ $site->phoneHref() }}">{{ $site->phone() }}</a>.
                @endif
            </p>
        @else
            <div class="grid h-24 w-24 place-items-center rounded-full bg-gold text-[48px] font-extrabold text-ink" aria-hidden="true">✓</div>

            <h1 id="confirmed-title" class="text-[clamp(64px,9vw,112px)] leading-[.88]">
                You're <span class="accent">booked{{ $firstName !== '' ? ', '.$firstName : '' }}.</span>
            </h1>

            <p class="m-0 text-[16px] leading-normal text-paper-muted" data-confirmation-note>
                @if (filled($booking->email))
                    A confirmation email is on its way.
                @else
                    We have your number
                    @if (strlen($digits) >= 4) (ending {{ substr($digits, -4) }}) @endif
                    if anything changes.
                @endif
            </p>
        @endif

        <div class="w-full rounded border border-line bg-surface px-6 py-2 text-left">
            @foreach ($rows as $label => $value)
                <div class="flex justify-between gap-6 py-4 {{ $loop->last ? '' : 'border-b border-line' }}">
                    <span class="pt-[3px] text-[12px] font-bold uppercase tracking-tag text-paper-muted">{{ $label }}</span>
                    <span class="text-right text-[16px] font-semibold">{{ $value }}</span>
                </div>
            @endforeach
        </div>

        <div class="flex w-full flex-wrap justify-center gap-4">
            @unless ($cancelled)
                <a href="{{ $calendarUrl }}" class="btn-gold min-w-[200px] flex-1" download>Add to calendar</a>
            @endunless
            <a href="{{ route('book') }}" class="book-now-btn btn-ghost min-w-[200px] flex-1">Book another</a>
        </div>

        @if (! $cancelled && $site->phoneHref())
            <p class="m-0 text-label text-paper-muted">
                Need to change or cancel? Call <a href="{{ $site->phoneHref() }}">{{ $site->phone() }}</a>.
            </p>
        @endif
    </section>
</div>

@if ($justBooked && ! $cancelled)
    <div role="status" data-toast
         class="fixed left-1/2 top-[88px] z-[80] flex -translate-x-1/2 items-center gap-3 whitespace-nowrap rounded bg-paper px-6 py-4 text-[15px] font-semibold text-ink opacity-0 shadow-[0_16px_48px_rgba(0,0,0,.5)] motion-safe:animate-[toast_2.6s_ease-in-out_forwards] motion-reduce:hidden">
        <span class="font-extrabold" aria-hidden="true">✓</span>Appointment confirmed
    </div>
@endif
@endsection
