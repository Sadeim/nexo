@extends('frontend.layouts.app')
@section('title', 'Book an appointment — '.$site->name())
@section('description', 'Book a cut at '.$site->name().': pick a service, a barber and a time. It takes about a minute.')
@section('minimal_chrome', true)
@section('no_book_bar', true)

{{--
    The booking flow — Booking.dc.html, on the shop's data, posting to the
    same three endpoints the modal used. Nothing about how a booking is
    validated, locked or stored changed; this is a page, not a backend.

    Four steps here, a fifth (the confirmation) at its own signed URL.

    Every choice is a real radio input, so the keyboard, the screen reader
    and the browser's own form behaviour all work without being rebuilt in
    script — and the selected styling is CSS (peer-checked), not JavaScript.
    book.js decides which step is showing, fetches the times, and posts.

    The behaviour book.js inherits from the modal's booking.js, unchanged:
    the +1 formatter that keeps the caret still, the number remembered on
    this device, a slow slot reply never overwriting a newer one, the two
    different 422s with two different remedies, 429, digits-only submission,
    and the Google Ads conversion reported before anything is reset.
--}}

@section('content')
{{-- 96px at the bottom on a phone: the summary bar is fixed there, and the
     last row of times must not sit underneath it. --}}
<div class="wrap px-gutter pb-[96px] pt-[clamp(24px,4vw,48px)] lg:pb-16"
     id="book-app"
     data-ads-id="{{ config('services.google_ads.id') }}"
     data-ads-label="{{ config('services.google_ads.booking_label') }}">

    @include('frontend.partials.book-progress', ['current' => 1])
    <p class="m-0 mb-8 text-label text-paper-muted" data-step-line aria-live="polite">Step 1 of 5 · Service</p>

    <noscript>
        <div class="mb-8 rounded border border-line-strong bg-surface p-6 text-[15px]">
            Booking online needs JavaScript.
            @if ($site->phoneHref())
                Call us on <a href="{{ $site->phoneHref() }}">{{ $site->phone() }}</a> and we will book you in.
            @endif
        </div>
    </noscript>

    <div class="grid items-start gap-12 lg:grid-cols-[minmax(0,1fr)_360px]">
        <div class="min-w-0">

            <button type="button" data-back hidden
                    class="mb-2 min-h-tap bg-transparent p-0 text-label font-semibold uppercase tracking-label text-paper-muted hover:text-paper">
                ← Back
            </button>

            {{-- ---------- 1 · service ---------- --}}
            <section data-step="1" aria-labelledby="step-1-title">
                <h1 id="step-1-title" class="mb-8 text-[clamp(56px,7vw,96px)] leading-[.9]">
                    Choose your <span class="accent">service.</span>
                </h1>

                @foreach ([['Services', $services], ['Packages', $packages]] as [$groupTitle, $group])
                    @if ($group->isNotEmpty())
                        <fieldset class="mb-10 border-0 p-0">
                            <legend class="mb-4 text-[12px] font-bold uppercase tracking-[.2em] text-gold">{{ $groupTitle }}</legend>
                            <div class="flex flex-col gap-2">
                                @foreach ($group as $service)
                                    <label class="block cursor-pointer">
                                        <input type="radio" name="service" value="{{ $service->id }}" class="peer sr-only"
                                               data-name="{{ $service->name }}"
                                               data-price="{{ $service->price }}"
                                               data-price-label="{{ $service->displayPrice() }}"
                                               data-duration="{{ $service->displayDuration() }}"
                                               @checked($preselectedService && $preselectedService->id === $service->id)>
                                        <span class="book-option flex min-h-[64px] items-center gap-4">
                                            <span class="book-radio"><span></span></span>
                                            <span class="flex flex-1 flex-col gap-0.5">
                                                <span class="text-[17px] font-semibold">{{ $service->name }}</span>
                                                @if ($service->displayDuration())
                                                    <span class="text-label text-paper-muted">{{ $service->displayDuration() }}</span>
                                                @endif
                                            </span>
                                            <span class="font-display text-price text-gold">{{ $service->displayPrice() }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                @endforeach
            </section>

            {{-- ---------- 2 · barber ---------- --}}
            <section data-step="2" hidden aria-labelledby="step-2-title">
                <h1 id="step-2-title" class="mb-8 text-[clamp(56px,7vw,96px)] leading-[.9]">
                    Pick your <span class="accent">barber.</span>
                </h1>

                {{-- Arrived from "Book with Omar": the choice is made, and
                     shown as made, with a way to change it. --}}
                <div class="mb-4 hidden items-center justify-between gap-4 rounded border border-gold bg-surface-2 p-4" data-barber-lock>
                    <span class="text-[17px]">Booking with <strong data-barber-lock-name></strong></span>
                    <button type="button" class="bg-transparent p-0 text-label font-semibold text-gold underline" data-barber-change>
                        Change
                    </button>
                </div>

                <fieldset class="m-0 border-0 p-0" data-barber-grid>
                    <legend class="sr-only">Barber</legend>

                    <label class="mb-4 block cursor-pointer">
                        {{-- Empty value: "any available barber", which the store
                             endpoint reads as null, exactly as the modal sent it. --}}
                        <input type="radio" name="barber" value="" class="peer sr-only" data-name="Any available barber">
                        <span class="book-option flex min-h-[80px] items-center gap-4">
                            <span class="grid h-12 w-12 flex-none place-items-center rounded-full border border-gold font-display text-[24px] leading-none text-gold">ANY</span>
                            <span class="flex flex-col gap-0.5">
                                <span class="text-[17px] font-semibold">Any available barber</span>
                                <span class="text-label text-paper-muted">Most times to choose from</span>
                            </span>
                        </span>
                    </label>

                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                        @foreach ($barbers as $barber)
                            <label class="block cursor-pointer" data-barber-option="{{ $barber->id }}">
                                <input type="radio" name="barber" value="{{ $barber->id }}" class="peer sr-only"
                                       data-name="{{ $barber->first_name }}" data-full-name="{{ $barber->name }}"
                                       @checked($preselectedBarber && $preselectedBarber->id === $barber->id)>
                                <span class="book-option book-barber flex flex-col overflow-hidden p-0">
                                    <span class="relative block aspect-square w-full book-barber-photo">
                                        @include('frontend.partials.barber-photo', ['barber' => $barber, 'classes' => '', 'initials' => 'text-[56px]'])
                                        <span class="tag absolute left-2 top-2 hidden px-2 py-1 book-off-tag">Off</span>
                                    </span>
                                    <span class="flex flex-col gap-0.5 p-4">
                                        <span class="font-display text-display-s uppercase">{{ $barber->first_name }}</span>
                                        <span class="text-label text-paper-muted" data-barber-sub data-title="{{ $barber->title ?: 'Barber' }}">
                                            {{ $barber->title ?: 'Barber' }}
                                        </span>
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </section>

            {{-- ---------- 3 · date & time ---------- --}}
            <section data-step="3" hidden aria-labelledby="step-3-title">
                <h1 id="step-3-title" class="mb-8 text-[clamp(56px,7vw,96px)] leading-[.9]">
                    Date &amp; <span class="accent">time.</span>
                </h1>

                <fieldset class="m-0 border-0 p-0">
                    <legend class="sr-only">Date</legend>
                    <div class="-mx-1 mb-6 flex gap-2 overflow-x-auto px-1 pb-4" data-day-strip>
                        @foreach ($days as $day)
                            <label class="block flex-none cursor-pointer" data-day-option="{{ $day['date'] }}"
                                   data-off="{{ json_encode($day['off']) }}">
                                <input type="radio" name="date" value="{{ $day['date'] }}" class="peer sr-only"
                                       data-long="{{ $day['long'] }}" data-short="{{ $day['short'] }}"
                                       data-shop-open="{{ $day['open'] ? '1' : '0' }}"
                                       @disabled(! $day['open'])
                                       aria-label="{{ $day['long'] }}{{ $day['open'] ? '' : ' — closed' }}">
                                <span class="book-day flex h-[88px] w-16 flex-col items-center justify-center gap-1">
                                    <span class="text-[11px] font-bold uppercase tracking-label">{{ $day['dow'] }}</span>
                                    <span class="font-display text-[32px] leading-none">{{ $day['num'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- The two refusals the store endpoint can give, each with its
                     own remedy. Filled in by book.js. --}}
                <div role="alert" hidden data-error-taken
                     class="mb-6 flex items-start gap-3 rounded border border-danger bg-danger-bg p-4 text-[15px] leading-normal">
                    <span class="font-extrabold text-danger" aria-hidden="true">!</span>
                    <span><strong>That time was just taken.</strong> <span data-error-taken-text>Pick another time below.</span></span>
                </div>

                <div role="alert" hidden data-error-busy
                     class="mb-6 flex flex-col items-start gap-4 rounded border border-line-strong bg-surface p-6 text-[15px] leading-normal">
                    <span data-error-busy-text></span>
                    <button type="button" class="btn-line h-12" data-switch-any>Show any available barber</button>
                </div>

                <p class="m-0 text-[15px] text-paper-muted" data-slots-hint>Select a date to see open times.</p>
                <div data-slots aria-live="polite"></div>
            </section>

            {{-- ---------- 4 · your details ---------- --}}
            <section data-step="4" hidden aria-labelledby="step-4-title" class="max-w-[560px]">
                <h1 id="step-4-title" class="mb-8 text-[clamp(56px,7vw,96px)] leading-[.9]">
                    Your <span class="accent">details.</span>
                </h1>

                <form class="flex flex-col gap-6" id="book-details" novalidate>
                    <div class="flex flex-col gap-2">
                        <label for="book-phone" class="label">Mobile number</label>
                        <div class="flex gap-2">
                            {{-- The country code is fixed and not typed; the
                                 helper text says "US mobile number", so a screen
                                 reader does not need to hear a flag. --}}
                            <span class="flex h-14 flex-none items-center gap-2 whitespace-nowrap rounded border border-line bg-surface px-4 text-[17px]" aria-hidden="true">
                                &#127482;&#127480; +1
                            </span>
                            <input type="tel" id="book-phone" name="phone" class="field min-w-0 flex-1"
                                   placeholder="(224) 669-8063" inputmode="tel" autocomplete="tel-national"
                                   {{-- Ten digits as "(224) 669-8063": the
                                        formatting is part of the value, so 14. --}}
                                   maxlength="14" aria-describedby="book-phone-help">
                        </div>
                        <span id="book-phone-help" class="text-label leading-normal text-paper-muted">
                            US mobile number. We use it to confirm your appointment and to reach you if anything changes.
                        </span>
                    </div>

                    <div hidden data-welcome
                         class="flex items-center gap-3 rounded bg-surface px-4 py-3 text-[15px]">
                        <span class="font-extrabold text-ok" aria-hidden="true">✓</span>
                        <span data-welcome-text></span>
                    </div>

                    <div class="grid gap-x-4 gap-y-6 sm:grid-cols-2">
                        <div class="flex flex-col gap-2">
                            <label for="book-first-name" class="label">First name</label>
                            <input type="text" id="book-first-name" name="first_name" class="field" autocomplete="given-name" maxlength="120">
                        </div>
                        <div class="flex flex-col gap-2">
                            <label for="book-last-name" class="label">Last name</label>
                            <input type="text" id="book-last-name" name="last_name" class="field" autocomplete="family-name" maxlength="120">
                        </div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="book-email" class="label">
                            Email <span class="font-medium normal-case tracking-normal text-paper-muted">(optional)</span>
                        </label>
                        <input type="email" id="book-email" name="email" class="field" autocomplete="email">
                    </div>

                    {{-- Unticked, always. The wording is the consent record:
                         what somebody agreed to has to be what they were shown,
                         so it is the modal's sentence, word for word. --}}
                    <label class="flex min-h-tap cursor-pointer items-start gap-4" for="book-consent">
                        <input type="checkbox" id="book-consent" name="sms_marketing_consent" value="1"
                               class="m-0 h-6 w-6 flex-none accent-gold">
                        <span class="text-[14px] leading-[1.55]">
                            Yes, text me appointment updates and offers from Nexo Barbershop.
                            Msg &amp; data rates may apply. Reply STOP to opt out.
                        </span>
                    </label>

                    <div hidden role="alert" data-details-error
                         class="flex items-start gap-3 rounded border border-danger bg-danger-bg p-4 text-[15px]">
                        <span class="font-extrabold text-danger" aria-hidden="true">!</span>
                        <span data-details-error-text></span>
                    </div>
                </form>
            </section>
        </div>

        {{-- ---------- the summary, at a desk ---------- --}}
        <aside class="sticky top-[104px] hidden flex-col rounded border border-line bg-surface p-6 lg:flex" data-summary
               aria-label="Your appointment">
            <span class="mb-2 font-display text-display-s uppercase">Your appointment</span>
            @include('frontend.partials.book-summary-rows', ['editable' => true])
            <div class="flex items-baseline justify-between pb-6 pt-4">
                <span class="text-[12px] font-bold uppercase tracking-tag text-paper-muted">Total</span>
                <span class="font-display text-[40px] leading-none text-gold" data-total>—</span>
            </div>
            <button type="button" class="btn-gold w-full px-6" data-next disabled>Continue</button>
            @if ($site->address())
                <span class="mt-4 text-label leading-normal text-paper-muted">Pay at the shop. {{ $site->address() }}.</span>
            @endif
        </aside>
    </div>
</div>

{{-- ---------- the summary, on a phone ---------- --}}
<div class="fixed inset-x-0 bottom-0 z-[60] border-t border-line bg-surface lg:hidden" data-summary-bar>
    <div class="px-4 pt-2" hidden data-summary-sheet>
        @include('frontend.partials.book-summary-rows', ['editable' => false])
    </div>
    <div class="flex items-center gap-3 px-4 py-2">
        <button type="button" class="flex min-h-[56px] min-w-0 flex-1 flex-col justify-center gap-0.5 bg-transparent p-0 text-left text-paper"
                aria-expanded="false" data-summary-toggle>
            <span class="text-[12px] font-bold uppercase tracking-label text-paper-muted">Summary <span data-chevron>▴</span></span>
            <span class="max-w-full truncate text-[15px] font-semibold" data-bar-main>Nothing selected yet</span>
        </button>
        <button type="button" class="btn-gold flex-none px-6" data-next disabled>Continue</button>
    </div>
</div>

<div role="status" hidden data-toast
     class="fixed left-1/2 top-[88px] z-[80] flex -translate-x-1/2 items-center gap-3 whitespace-nowrap rounded bg-paper px-6 py-4 text-[15px] font-semibold text-ink shadow-[0_16px_48px_rgba(0,0,0,.5)]">
    <span class="font-extrabold" aria-hidden="true">✓</span><span data-toast-text></span>
</div>
@endsection

@push('scripts')
    <script>
        // Endpoints, and what came in on the URL. The script is a static file
        // and cannot call route() itself; nothing here is a secret.
        window.NexoBook = {
            slotsUrl: @json(route('bookings.booked-slots')),
            storeUrl: @json(route('bookings.store')),
            identifyUrl: @json(route('bookings.identify')),
            confirmedUrl: @json(route('book.confirmed')),
            lockedBarberId: {{ $preselectedBarber?->id ?? 'null' }},
            lockedBarberName: @json($preselectedBarber?->first_name),
            presetServiceId: {{ $preselectedService?->id ?? 'null' }}
        };
    </script>
    <script src="{{ \App\Support\Asset::url('frontend_assets/js/book.js') }}" defer></script>
@endpush
