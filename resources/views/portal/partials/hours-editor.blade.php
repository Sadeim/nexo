{{-- One barber's hours, as a barber edits their own and a manager edits
     anybody's.

     Inlined on Profile for yourself and rendered as a screen of its own when
     a manager opens somebody else's, so there is one editor rather than two
     that have to be kept looking alike.

     NO JAVASCRIPT IS REQUIRED. The weekly grid is one form; the fortnight is
     one form whose day buttons are radio inputs dressed up as chips, so
     tapping a day selects it with nothing but CSS. portal.js tidies the grid
     afterwards — hiding the time boxes on the rows that do not use them — and
     the page works the same without it.

     Expects: $subject, $isSelf, $weekly, $strip, $conflicts, $modes --}}

@php
    // A manager editing someone else posts their id; a barber posts nothing
    // and is resolved to themselves. Either way the server decides whose it
    // is — this field is a convenience, never the authority.
    $owner = $isSelf ? null : $subject->getKey();
    $whose = $isSelf ? 'your' : \Illuminate\Support\Str::finish($subject->first_name, "'s");

    /*
     * Only the errors this editor owns.
     *
     * It is inlined on Profile, which also carries the change-password form,
     * and $errors is one bag for the whole request. A wrong current password
     * must not light up the hours grid, and a Tuesday that finishes before it
     * starts must not light up the password box.
     */
    $hoursError = collect($errors->keys())
        ->first(fn ($key) => \Illuminate\Support\Str::startsWith(
            $key,
            ['week', 'date', 'action', 'start_time', 'end_time', 'note', 'employee_id']
        ));
@endphp

{{-- The hours screen's own heading already says this; Profile's does not,
     because Profile is about several things. --}}
@if ($showTitle ?? true)
    <div class="p-section-title">{{ $isSelf ? 'My hours' : $subject->name . ' — hours' }}</div>
@endif

@if ($hoursError)
    <div class="p-error">{{ $errors->first($hoursError) }}</div>
@endif

{{-- Changing hours never moves a booking. It says so, and then it says which
     ones no longer fit, because the only safe thing software can do with a
     promise already made to a customer is point at it. --}}
@if ($conflicts['count'] > 0)
    <div class="p-warn">
        {{-- "1 of your bookings FALLS", "3 of your bookings FALL": after "one
             of" the noun stays plural and only the verb moves. --}}
        <strong>{{ $conflicts['count'] }} of {{ $isSelf ? 'your' : $whose }} bookings
            fall{{ $conflicts['count'] === 1 ? 's' : '' }} outside these hours.</strong>
        Nothing has been cancelled or moved — these still stand, and somebody has to ring the customer.
        <ul class="p-warn-list">
            @foreach ($conflicts['bookings'] as $booking)
                <li>
                    {{ \Carbon\Carbon::parse($booking->date)->format('D j M') }}
                    at {{ \Carbon\Carbon::parse($booking->time)->format('g:i A') }}
                    — {{ \Illuminate\Support\Str::before(trim((string) $booking->name) . ' ', ' ') ?: 'Walk-in' }}
                </li>
            @endforeach
            @if ($conflicts['count'] > $conflicts['bookings']->count())
                <li>… and {{ $conflicts['count'] - $conflicts['bookings']->count() }} more.</li>
            @endif
        </ul>
    </div>
@endif

{{-- ---------- the ordinary week ---------- --}}

<form method="POST" action="{{ $portalRoute('hours.weekly') }}" class="p-hours" data-hours-grid>
    @csrf
    @if ($owner)
        <input type="hidden" name="employee_id" value="{{ $owner }}">
    @endif

    <p class="p-hint">
        Most barbers follow the shop, which is what every day starts as. Set a day only where
        {{ $isSelf ? 'you are' : $subject->first_name . ' is' }} different from the shop.
    </p>

    @foreach ($weekly as $row)
        <div class="p-hrow" data-mode="{{ $row['mode'] }}">
            <div class="p-hrow-day">
                {{ $row['name'] }}
                <span class="p-hrow-shop">
                    @if ($row['shop']['closed'])
                        shop closed
                    @else
                        shop {{ $row['shop']['from'] }}–{{ $row['shop']['to'] }}
                    @endif
                </span>
            </div>

            <div class="p-hrow-mode">
                <label class="p-label" for="mode-{{ $row['weekday'] }}">Normally</label>
                <select class="p-input" id="mode-{{ $row['weekday'] }}"
                        name="week[{{ $row['weekday'] }}][mode]" data-hours-mode>
                    @foreach ($modes as $value => $label)
                        <option value="{{ $value }}" @selected(old("week.{$row['weekday']}.mode", $row['mode']) === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Always present, so the form posts the same shape whatever the
                 mode is and the server never has to guess at a missing field.
                 Hidden by portal.js on the rows that ignore them. --}}
            <div class="p-hrow-times" data-hours-times>
                <div>
                    <label class="p-label" for="from-{{ $row['weekday'] }}">From</label>
                    <input class="p-input" type="time" id="from-{{ $row['weekday'] }}"
                           name="week[{{ $row['weekday'] }}][from]"
                           value="{{ old("week.{$row['weekday']}.from", $row['from']) }}">
                </div>
                <div>
                    <label class="p-label" for="to-{{ $row['weekday'] }}">To</label>
                    <input class="p-input" type="time" id="to-{{ $row['weekday'] }}"
                           name="week[{{ $row['weekday'] }}][to]"
                           value="{{ old("week.{$row['weekday']}.to", $row['to']) }}">
                </div>
            </div>
        </div>
    @endforeach

    <button class="p-btn" type="submit">Save weekly hours</button>
</form>

{{-- ---------- days off & changes ---------- --}}

<div class="p-section-title">Days off &amp; changes</div>

<form method="POST" action="{{ $portalRoute('hours.day') }}">
    @csrf
    @if ($owner)
        <input type="hidden" name="employee_id" value="{{ $owner }}">
    @endif

    <p class="p-hint">Tap a day, then say what is different about it.</p>

    <div class="p-strip" role="radiogroup" aria-label="The next fortnight">
        @foreach ($strip as $day)
            <label class="p-day is-{{ $day['status'] }}">
                <span class="p-day-dow">{{ $day['day'] }}</span>
                <span class="p-day-num">{{ $day['number'] }}</span>
                <span class="p-day-tag">
                    @switch($day['status'])
                        @case('shut') Shut @break
                        @case('off') Off @break
                        @case('custom') Part @break
                        @default In
                    @endswitch
                </span>
                <input type="radio" name="date" value="{{ $day['date'] }}"
                       aria-label="{{ \Carbon\Carbon::parse($day['date'])->format('l j F') }}"
                       @checked(old('date', $strip[0]['date']) === $day['date'])>
            </label>
        @endforeach
    </div>

    <div class="p-field">
        <label class="p-label" for="day-action">That day is</label>
        <select class="p-input" id="day-action" name="action">
            <option value="{{ \App\Support\ScheduleForm::DAY_OFF }}">A day off</option>
            <option value="{{ \App\Support\ScheduleForm::DAY_CUSTOM }}">Different hours</option>
            <option value="{{ \App\Support\ScheduleForm::DAY_CLEAR }}">Back to normal</option>
        </select>
    </div>

    <div class="p-hrow-times">
        <div>
            <label class="p-label" for="day-from">From</label>
            <input class="p-input" type="time" id="day-from" name="start_time" value="{{ old('start_time') }}">
        </div>
        <div>
            <label class="p-label" for="day-to">To</label>
            <input class="p-input" type="time" id="day-to" name="end_time" value="{{ old('end_time') }}">
        </div>
    </div>

    <div class="p-field">
        <label class="p-label" for="day-note">Note (optional)</label>
        <input class="p-input" type="text" id="day-note" name="note" maxlength="120"
               value="{{ old('note') }}" placeholder="Dentist, flight, family">
    </div>

    <button class="p-btn" type="submit">Save that day</button>
</form>

{{-- What is already set, and who set it. A barber who finds a Tuesday marked
     off that they did not mark needs to be told it was the manager, not a
     bug. --}}
@php
    $marked = collect($strip)->filter(fn ($day) => $day['override'] || $day['shop_closed']);
@endphp

@if ($marked->isNotEmpty())
    <ul class="p-setlist">
        @foreach ($marked as $day)
            <li>
                <span class="p-setlist-when">{{ $day['day'] }} {{ $day['number'] }}</span>
                <span class="p-setlist-what">
                    @if ($day['shop_closed'])
                        Shop closed{{ $day['closure_note'] ? ' — ' . $day['closure_note'] : '' }}
                    @elseif ($day['status'] === 'off')
                        Off
                    @else
                        {{ $day['hours'] }}
                    @endif
                    @if ($day['note'])
                        <span class="p-setlist-note">{{ $day['note'] }}</span>
                    @endif
                </span>
                @if ($day['set_by'])
                    <span class="p-setlist-by">{{ $day['set_by'] }}</span>
                @endif
            </li>
        @endforeach
    </ul>
@endif
