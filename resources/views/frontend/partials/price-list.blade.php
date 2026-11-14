{{--
    Services as a menu board: name, duration, a dotted leader, the price.

    Two columns from 860px. Shared by the homepage's price list, its packages
    box and the services page, so the three cannot format a price three ways.

    Expects: $items (Collection<Service>), $withDuration (bool),
             $bordered (bool, default true), $single (bool: one column always)
--}}
@php
    $bordered = $bordered ?? true;
    $single = $single ?? false;
@endphp

<div class="grid gap-x-16 {{ $single ? '' : 'md:grid-cols-2' }} {{ $bordered ? 'border-t border-line' : '' }}" data-price-list>
    @foreach ($items as $item)
        <div class="flex items-baseline gap-3 border-b border-line py-4">
            <span class="text-[17px] font-semibold">{{ $item->name }}</span>
            @if ($withDuration && $item->displayDuration())
                <span class="whitespace-nowrap text-label text-paper-muted">{{ $item->displayDuration() }}</span>
            @endif
            <span class="leader" aria-hidden="true"></span>
            <span class="font-display text-price text-gold">{{ $item->displayPrice() ?? '—' }}</span>
        </div>
    @endforeach
</div>
