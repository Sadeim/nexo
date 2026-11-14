{{--
    One picture on a public page, from the design or from the CMS — the view
    does not care which (App\Support\SiteImage). data-source says which, for
    the tests.

    Expects:
      $image     SiteImage
      $width     the width to put in src (the srcset carries the rest)
      $sizes     the sizes attribute, for the srcset
      $alt       '' for decoration
      $class     classes for the <img>
      $eager     true above the fold — not lazy
      $priority  true for the page's one largest image (fetchpriority=high)
--}}
@php
    $srcset = $image->srcset($uploadWidths ?? [320, 640, 960]);
@endphp
<img src="{{ $image->url($width ?? 960) }}"
     @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes ?? '100vw' }}" @endif
     alt="{{ $alt ?? '' }}"
     width="{{ $image->width }}" height="{{ $image->height }}"
     @if (! empty($priority)) fetchpriority="high" @elseif (empty($eager)) loading="lazy" @endif
     decoding="async"
     data-source="{{ $image->source() }}"
     class="{{ $class ?? '' }}">
