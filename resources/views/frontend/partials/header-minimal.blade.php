{{-- The booking flow's header: the logo, and a way out. --}}
<header class="sticky top-0 z-50 border-b border-line bg-ink/95 backdrop-blur-md">
    <div class="flex h-header items-center justify-between px-gutter">
        <a href="{{ route('home') }}" class="flex items-center text-paper no-underline hover:text-paper"
           aria-label="{{ $site->name() }} — home">
            @if ($site->url('company_logo'))
                <img src="{{ $site->url('company_logo') }}" alt="{{ $site->name() }}"
                     width="120" height="40" class="h-10 w-auto brightness-0 invert-[.94]">
            @else
                <span class="font-display text-[36px] leading-none tracking-[.08em]">NEXO</span>
            @endif
        </a>
        <a href="{{ route('home') }}"
           class="inline-flex min-h-tap items-center text-label font-semibold uppercase tracking-label text-paper-muted no-underline hover:text-paper">
            Close <span aria-hidden="true" class="ml-2">✕</span>
        </a>
    </div>
</header>
