{{--
    A barber's photo, or a stand-in when there isn't one.

    Shared by every card and the barber page so the fallback can never
    differ between them — a barber with no photo should look deliberate
    everywhere, not broken in one place.

    The stand-in is the design's own placeholder: the diagonal stripe, with
    the barber's initials over it in the headline face.

    Expects:
      $barber   Employee
      $classes  extra classes for the wrapper (aspect ratio, filters)
      $initials font size class for the fallback text
      $eager    true for a photo above the fold — not lazy. Only the barber
                page's own photo also asks for high priority (pass
                'priority' => true); a row of four high-priority images
                is no priority at all.
--}}
@php
    $classes  = $classes  ?? 'aspect-[4/5]';
    $initials = $initials ?? 'text-[96px]';
    $eager    = $eager    ?? false;

    $letters = collect(preg_split('/\s+/', trim($barber->name)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp

@php
    // The design's portrait (photo_path set from the design) or the shop's
    // own upload; a path to a file that is not there gets the stand-in.
    $photo = \App\Support\SiteImage::fromStoredPath($barber->photo_path);
@endphp

@if ($photo)
    @include('frontend.partials.picture', [
        'image' => $photo, 'width' => 640, 'sizes' => $sizes ?? '(min-width: 860px) 25vw, 50vw',
        'uploadWidths' => [320, 640], 'alt' => $barber->name, 'eager' => $eager, 'priority' => $priority ?? false,
        'class' => 'h-full w-full object-cover '.$classes,
    ])
@else
    <div class="flex h-full w-full items-center justify-center bg-stripes {{ $classes }}"
         role="img" aria-label="{{ $barber->name }}">
        <span class="select-none font-display tracking-[.08em] text-paper-dim {{ $initials }}">
            {{ $letters ?: 'N' }}
        </span>
    </div>
@endif
