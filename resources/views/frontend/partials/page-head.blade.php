{{--
    The opening of every inner page: an eyebrow and a display headline with
    one gold word, as the design sets them.

    Expects: $eyebrow, $before (the plain words), $accent (the gold word),
             optional $intro (a sentence under it), optional $id.
--}}
<section class="px-gutter pt-[clamp(48px,8vw,112px)]">
    <div class="wrap flex flex-col gap-4">
        <span class="eyebrow">{{ $eyebrow }}</span>
        <h1 @isset($id) id="{{ $id }}" @endisset class="text-[clamp(60px,12vw,160px)] leading-[.86]">
            {{ $before }} <span class="accent">{{ $accent }}</span>
        </h1>
        @if (! empty($intro))
            <p class="m-0 mt-2 max-w-[520px] text-[clamp(17px,1.6vw,20px)] leading-normal">{{ $intro }}</p>
        @endif
    </div>
</section>
