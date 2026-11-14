{{--
    The five steps, as numbered dots with a line between them.

    Server-rendered at $current and kept current by book.js. Labels show from
    960px; on a phone the dots and the line underneath say enough.

    Expects: $current (1–5)
--}}
@php
    $names = ['Service', 'Barber', 'Date & time', 'Your details', 'Confirmed'];
@endphp

<ol class="m-0 mb-2 flex list-none items-center gap-2 p-0" data-progress aria-label="Booking steps">
    @foreach ($names as $i => $label)
        @php
            $n = $i + 1;
            $state = ($n < $current || $current === 5) ? 'done' : ($n === $current ? 'current' : 'todo');
        @endphp
        <li class="flex items-center gap-2 {{ $n < 5 ? 'flex-1' : 'flex-none' }}"
            data-progress-step="{{ $n }}" data-state="{{ $state }}"
            @if ($state === 'current') aria-current="step" @endif>
            <span class="book-dot grid h-8 w-8 flex-none place-items-center rounded-full border text-[13px] font-bold">
                <span data-mark>{{ $state === 'done' ? '✓' : $n }}</span>
            </span>
            <span class="hidden whitespace-nowrap text-[12px] font-bold uppercase tracking-label lg:inline book-step-label">{{ $label }}</span>
            @if ($n < 5)
                <span class="book-line h-px min-w-[8px] flex-1" aria-hidden="true"></span>
            @endif
        </li>
    @endforeach
</ol>
