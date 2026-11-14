{{-- Service, barber and time, as chosen so far. Filled by book.js.
     Expects: $editable (bool) — the desk's summary links back to each step. --}}
@foreach ([1 => 'Service', 2 => 'Barber', 3 => 'Date & time'] as $step => $label)
    <div class="flex flex-col gap-1 border-b border-line py-4" data-summary-row="{{ $step }}">
        <div class="flex items-center justify-between">
            <span class="text-[12px] font-bold uppercase tracking-tag text-paper-muted">{{ $label }}</span>
            @if ($editable)
                <button type="button" hidden data-edit="{{ $step }}"
                        class="bg-transparent p-0 text-label font-semibold text-gold underline">Edit</button>
            @endif
        </div>
        <span class="text-[16px] font-semibold text-paper-dim" data-summary-value>Not selected</span>
    </div>
@endforeach
