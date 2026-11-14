{{-- One barber's share of the day, for a manager's All Bookings.

     Cards on a phone, a compact table at a desk: one file branching on the
     layout, because it is the same block of information either way.

     The header now carries that day's hours and a way into them, so a manager
     looking at a thin afternoon can see whether it is a quiet day or a short
     one — and fix the short one from where they noticed it. --}}
@php
    $isUnassigned = $group['key'] === 'unassigned';
    $employee = $group['employee'] ?? null;
    // false means "not on the published roster at all" — a deactivated barber
    // still holding work. Null means on the roster and not in that day. The
    // two read differently and must not be collapsed.
    $hours = $group['hours'] ?? false;
@endphp

<section class="p-group" data-barber="{{ $group['key'] }}">
    <header class="p-group-head">
        <div class="p-group-ident">
            <h2 class="p-group-name">{{ $group['label'] }}</h2>
            @unless ($isUnassigned)
                <span class="p-group-hours">
                    @if ($hours === false)
                        not on the roster
                    @elseif ($hours === null)
                        off today
                    @else
                        {{ $hours }}
                    @endif
                </span>
            @endunless
        </div>

        <div class="p-group-meta">
            <span class="p-group-count">
                {{ $group['bookings']->count() }} {{ Str::plural('booking', $group['bookings']->count()) }}
            </span>
            @if ($employee)
                <a class="p-linkbtn" href="{{ $portalRoute('hours', ['employee' => $employee->id]) }}">Set hours</a>
            @endif
        </div>
    </header>

    @if ($group['bookings']->isEmpty())

        {{-- Only reachable with a chip selected: on All, an empty block is
             left out rather than shown. --}}
        <div class="p-group-empty">Nothing today.</div>

    @elseif ($isUnassigned)

        {{-- Nobody is holding these yet, so each one gets a way to hand it
             out. The list offered is whoever is actually free AT THAT TIME,
             not the roster: a barber who finishes at noon must not be
             offered for a four o'clock. --}}
        @foreach ($group['bookings'] as $booking)
            @php $free = $group['assignable'][$booking->id] ?? collect(); @endphp

            <article class="p-card">
                <div class="p-card-row">
                    <div>
                        <div class="p-name">
                            {{ Str::before(trim((string) $booking->name) . ' ', ' ') ?: 'Walk-in' }}
                        </div>
                        <div class="p-service">{{ $booking->service->name ?? 'Service not set' }}</div>
                    </div>
                    <div style="text-align:right">
                        <div class="p-time">{{ \Carbon\Carbon::parse($booking->time)->format('g:i A') }}</div>
                    </div>
                </div>

                @if ($free->isEmpty())
                    <div class="p-group-empty">Nobody is working at that time.</div>
                @else
                    <form class="p-assign" method="POST"
                          action="{{ $portalRoute('bookings.assign', ['booking' => $booking->id]) }}">
                        @csrf
                        <label class="p-label" for="assign-{{ $booking->id }}">Assign to</label>
                        <div class="p-assign-row">
                            <select class="p-input" id="assign-{{ $booking->id }}" name="barber_id">
                                @foreach ($free as $barber)
                                    <option value="{{ $barber->id }}">{{ $barber->name }}</option>
                                @endforeach
                            </select>
                            <button class="p-btn p-btn-inline" type="submit">Assign</button>
                        </div>
                    </form>
                @endif
            </article>
        @endforeach

    @elseif ($portalIsDesktop)

        {{-- No header row. Five barbers would mean five of them down one
             page, and the columns label themselves: a time in the display
             face, a name, a service, a badge. The widths are pinned in CSS so
             the blocks still line up with each other.

             No Barber column either: the block heading above already names
             them, so a column of it would repeat the same value on every
             row — and read "Unassigned" all the way down the last block. --}}
        <table class="d-table">
            <tbody>
                @foreach ($group['bookings'] as $booking)
                    @include('portal.partials.booking-row', [
                        'booking' => $booking,
                        'showDate' => false,
                        'showBarber' => false,
                    ])
                @endforeach
            </tbody>
        </table>

    @else

        @foreach ($group['bookings'] as $booking)
            @include('portal.partials.booking-card', ['booking' => $booking, 'showDate' => false, 'showBarber' => false])
        @endforeach

    @endif
</section>
