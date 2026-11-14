@extends('frontend.layouts.app')
@section('title', 'Book an appointment — '.$site->name())
@section('no_book_bar', true)

{{--
    /book while online booking is switched off (ShopSettings::
    onlineBookingEnabled). The shop's own message, then the phone.

    Only this page changes. The rest of the site carries on, and the
    endpoints behind the form stay up — the shop's tablet books through them.
--}}
@section('content')
<section class="band" aria-labelledby="closed-title">
    <div class="mx-auto flex max-w-[640px] flex-col items-start gap-6">
        <span class="eyebrow">Book</span>
        <h1 id="closed-title" class="headline">Call us to <span class="accent">book.</span></h1>
        <p class="m-0 text-body-l text-pretty" data-closed-message>{{ $message }}</p>
        @if ($site->phoneHref())
            <a href="{{ $site->phoneHref() }}" class="btn-gold">Call {{ $site->phone() }}</a>
        @endif
        @if ($site->address())
            <p class="m-0 text-label text-paper-muted">Walk-ins welcome when a chair is free · {{ $site->address() }}</p>
        @endif
    </div>
</section>
@endsection
