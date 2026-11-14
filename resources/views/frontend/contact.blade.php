@extends('frontend.layouts.app')
@section('title', 'Contact — '.$site->name())
@section('description', 'Find Nexo Barbershop in downtown Arlington Heights: address, phone, hours and directions.')

{{--
    Contact.dc.html, on the shop's settings.

    The hours are ShopSettings' — the same rows the booking form reads — not
    the free-text "hours" fields the old page printed, which could and did
    say something different.

    The design has no message form; the old page did, and its endpoint
    (contact.submit) stays, so the form stays, below the details, posting
    exactly the four fields it always posted.
--}}

@section('content')
    @include('frontend.partials.page-head', [
        'eyebrow' => 'Contact', 'before' => 'Come', 'accent' => 'through.', 'id' => 'contact-title',
    ])

    <section class="px-gutter pb-section pt-[clamp(40px,6vw,72px)]" aria-labelledby="contact-title">
        <div class="wrap grid items-start gap-[clamp(32px,5vw,80px)] md:grid-cols-2">
            <div class="flex flex-col">
                @if ($site->address())
                    <div class="flex flex-col gap-2 border-t border-line py-6">
                        <span class="text-[12px] font-bold uppercase tracking-[.2em] text-gold">Address</span>
                        <address class="font-display text-[clamp(36px,4vw,48px)] uppercase not-italic leading-none">{{ $site->address() }}</address>
                        <span class="text-[15px] text-paper-muted">Walk-ins welcome when a chair is free.</span>
                    </div>
                @endif

                @if ($site->phoneHref())
                    <div class="flex flex-col gap-2 border-t border-line py-6">
                        <span class="text-[12px] font-bold uppercase tracking-[.2em] text-gold">Phone</span>
                        <a href="{{ $site->phoneHref() }}" class="font-display text-[clamp(36px,4vw,48px)] leading-none text-paper no-underline hover:text-gold">{{ $site->phone() }}</a>
                    </div>
                @endif

                @if ($site->email())
                    <div class="flex flex-col gap-2 border-t border-line py-6">
                        <span class="text-[12px] font-bold uppercase tracking-[.2em] text-gold">Email</span>
                        <a href="mailto:{{ $site->email() }}" class="text-body-l font-semibold text-paper no-underline [overflow-wrap:anywhere] hover:text-gold">{{ $site->email() }}</a>
                    </div>
                @endif

                <div class="flex flex-col gap-3 border-y border-line py-6 text-[17px]" data-contact-hours>
                    <span class="text-[12px] font-bold uppercase tracking-[.2em] text-gold">Hours</span>
                    @foreach ($hours as $row)
                        <div class="flex justify-between gap-4">
                            <span>{{ $row['days'] }}</span>
                            <span class="whitespace-nowrap text-paper-muted">{{ $row['hours'] }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="mt-8 flex flex-wrap gap-4">
                    <a href="{{ route('book') }}" class="book-now-btn btn-gold flex-[1_1_200px] px-6">Book now</a>
                    @if ($directionsUrl)
                        <a href="{{ $directionsUrl }}" target="_blank" rel="noopener" class="btn-ghost flex-[1_1_200px] px-6">Get directions</a>
                    @endif
                </div>
            </div>

            @if (count($photos))
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($photos as $i => $photo)
                        @include('frontend.partials.picture', [
                            'image' => $photo, 'width' => $i === 0 ? 960 : 640,
                            'sizes' => $i === 0 ? '(min-width: 860px) 50vw, 100vw' : '(min-width: 860px) 25vw, 50vw',
                            'alt' => 'Nexo Barbershop',
                            'class' => 'w-full rounded bg-surface object-cover '.($i === 0 ? 'col-span-2 aspect-[3/2]' : 'aspect-[3/4]'),
                        ])
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- ---------- the message form, kept ---------- --}}
    <section class="band border-t border-line bg-ink-deep" aria-labelledby="message-title">
        <div class="mx-auto max-w-[720px]">
            <h2 id="message-title" class="mb-8 text-[clamp(48px,6vw,80px)] leading-none">Send a <span class="accent">message.</span></h2>

            <form class="flex flex-col gap-6" id="contact-form" action="{{ route('contact.submit') }}" method="POST" novalidate>
                @csrf
                <div class="grid gap-x-4 gap-y-6 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <label for="contact-name" class="label">Name</label>
                        <input type="text" id="contact-name" name="name" class="field" autocomplete="name" required maxlength="255">
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="contact-email" class="label">Email</label>
                        <input type="email" id="contact-email" name="email" class="field" autocomplete="email" required maxlength="255">
                    </div>
                </div>
                <div class="flex flex-col gap-2">
                    <label for="contact-subject" class="label">Subject</label>
                    <input type="text" id="contact-subject" name="subject" class="field" required maxlength="255">
                </div>
                <div class="flex flex-col gap-2">
                    <label for="contact-message" class="label">Message</label>
                    <textarea id="contact-message" name="message" class="field" rows="5" required></textarea>
                </div>

                <p role="status" class="m-0 hidden text-[15px]" data-contact-result></p>

                <button type="submit" class="btn-gold self-start">Send message</button>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('frontend_assets/js/contact.js') }}" defer></script>
@endpush
