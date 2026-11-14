@extends('frontend.layouts.app')
@section('title', 'Services & prices — '.$site->name())
@section('description', 'Haircuts, fades, beard trims, hot towel shaves and packages at Nexo Barbershop, with prices and times.')

{{-- Services.dc.html. The same services table, read the same way, as the
     homepage's price list and the booking page. --}}

@section('content')
    @include('frontend.partials.page-head', [
        'eyebrow' => 'Services & prices', 'before' => 'Your look. Our', 'accent' => 'craft.',
        'id' => 'services-title',
    ])

    @if ($services->isEmpty() && $packages->isEmpty())
        <section class="band">
            <div class="wrap">
                <p class="m-0 text-body-l text-paper-muted">
                    Our price list is being updated.
                    @if ($site->phoneHref())
                        Call <a href="{{ $site->phoneHref() }}">{{ $site->phone() }}</a> and we will tell you.
                    @endif
                </p>
            </div>
        </section>
    @else
        @if ($services->isNotEmpty())
            <section class="px-gutter pt-[clamp(40px,6vw,72px)]" aria-label="Featured services">
                <div class="wrap grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($services->take(4) as $service)
                        @include('frontend.partials.service-card', ['service' => $service, 'image' => $serviceImages[$service->id] ?? null])
                    @endforeach
                </div>
            </section>
        @endif

        <section class="px-gutter pb-section pt-[clamp(64px,9vw,112px)]" aria-labelledby="prices-title">
            <div class="wrap">
                <h2 id="prices-title" class="mb-8 text-[clamp(48px,6vw,80px)] leading-none">Price <span class="accent">list</span></h2>

                @if ($services->isNotEmpty())
                    @include('frontend.partials.price-list', ['items' => $services, 'withDuration' => true])
                @endif

                @if ($packages->isNotEmpty())
                    <div class="mt-12 rounded border border-gold px-[clamp(16px,3vw,40px)] py-8">
                        <span class="eyebrow">Packages</span>
                        <div class="mt-4">
                            @include('frontend.partials.price-list', ['items' => $packages, 'withDuration' => false, 'bordered' => false])
                        </div>
                    </div>
                @endif

                <a href="{{ route('book') }}" class="book-now-btn btn-gold mt-12">Book now</a>
            </div>
        </section>
    @endif
@endsection
