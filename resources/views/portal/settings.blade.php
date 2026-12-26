@extends($portalLayout)
@section('title', 'Settings')
@section('heading', 'Settings')
@section('meta', 'Opening hours, booking rules and holidays')

@section('content')

    {{-- The fields are not written out here. They come from
         App\Support\ScheduleForm, which is the same array the dashboard's
         "Booking & Hours" screen renders — so a setting cannot exist on one
         screen and not the other, and both post the same names into the same
         validation. This view decides how a row LOOKS and nothing else. --}}

    @if ($errors->any())
        <div class="p-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if ($conflicts['count'] > 0)
        <div class="p-warn">
            <strong>{{ $conflicts['count'] }}
                {{ \Illuminate\Support\Str::plural('booking', $conflicts['count']) }}
                fall{{ $conflicts['count'] === 1 ? 's' : '' }} outside the hours below.</strong>
            Changing the hours never cancels or moves anything, so these still stand.
            <ul class="p-warn-list">
                @foreach ($conflicts['bookings'] as $booking)
                    <li>
                        {{ \Carbon\Carbon::parse($booking->date)->format('D j M') }}
                        at {{ \Carbon\Carbon::parse($booking->time)->format('g:i A') }}
                        — {{ \Illuminate\Support\Str::before(trim((string) $booking->name) . ' ', ' ') ?: 'Walk-in' }}
                        @if ($booking->barber)
                            ({{ $booking->barber->first_name }})
                        @endif
                    </li>
                @endforeach
                @if ($conflicts['count'] > $conflicts['bookings']->count())
                    <li>… and {{ $conflicts['count'] - $conflicts['bookings']->count() }} more.</li>
                @endif
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $portalRoute('settings.save') }}">
        @csrf

        <div class="p-section-title">Opening hours</div>

        @foreach (\App\Support\ScheduleForm::WEEK_ORDER as $index)
            @php $day = $week[$index]; @endphp
            <div class="p-hrow is-shop">
                <div class="p-hrow-day">
                    {{ \App\Services\ShopSettings::WEEKDAY_NAMES[$index] }}
                </div>

                <div class="p-hrow-times">
                    <div>
                        <label class="p-label" for="shop-from-{{ $index }}">Opens</label>
                        <input class="p-input @error("week.$index.from") p-input-invalid @enderror"
                               type="time" id="shop-from-{{ $index }}"
                               name="week[{{ $index }}][from]"
                               value="{{ old("week.$index.from", $day['from']) }}">
                    </div>
                    <div>
                        <label class="p-label" for="shop-to-{{ $index }}">Closes</label>
                        <input class="p-input @error("week.$index.to") p-input-invalid @enderror"
                               type="time" id="shop-to-{{ $index }}"
                               name="week[{{ $index }}][to]"
                               value="{{ old("week.$index.to", $day['to']) }}">
                    </div>
                </div>

                <label class="p-check">
                    <input type="checkbox" name="week[{{ $index }}][closed]" value="1"
                           @checked(old("week.$index.closed", $day['closed']))>
                    Closed
                </label>
            </div>
        @endforeach

        <div class="p-section-title">Booking rules</div>

        @foreach ($fields as $key => $field)
            <div class="p-field">
                @if ($field['type'] === 'toggle')
                    <label class="p-check">
                        <input type="checkbox" name="{{ $key }}" value="1"
                               @checked(old($key, $values[$key]))>
                        {{ $field['label'] }}
                    </label>
                @elseif ($field['type'] === 'pin')
                    {{-- Write-only: never a value, not even old(). --}}
                    <label class="p-label" for="set-{{ $key }}">{{ $field['label'] }}</label>
                    <input class="p-input @error($key) p-input-invalid @enderror"
                           type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="new-password"
                           id="set-{{ $key }}" name="{{ $key }}" maxlength="8"
                           placeholder="{{ $values[$key.'_set'] ? 'A PIN is set — type a new one to change it' : 'No PIN set yet' }}">
                    @if ($values[$key.'_set'])
                        <label class="p-check">
                            <input type="checkbox" name="{{ $key }}_clear" value="1">
                            Remove the PIN
                        </label>
                    @endif
                @elseif ($field['type'] === 'textarea')
                    <label class="p-label" for="set-{{ $key }}">{{ $field['label'] }}</label>
                    <textarea class="p-input @error($key) p-input-invalid @enderror"
                              id="set-{{ $key }}" name="{{ $key }}" rows="3"
                              maxlength="500">{{ old($key, $values[$key]) }}</textarea>
                @else
                    <label class="p-label" for="set-{{ $key }}">
                        {{ $field['label'] }}
                        @isset($field['suffix']) <span class="p-unit">({{ $field['suffix'] }})</span> @endisset
                    </label>
                    <input class="p-input @error($key) p-input-invalid @enderror"
                           type="number" inputmode="numeric" id="set-{{ $key }}" name="{{ $key }}"
                           min="{{ $field['min'] }}" max="{{ $field['max'] }}"
                           value="{{ old($key, $values[$key]) }}">
                @endif

                <div class="p-hint">{{ $field['help'] }}</div>
            </div>
        @endforeach

        <button class="p-btn" type="submit">Save settings</button>
    </form>

    <div class="p-section-title">Holidays &amp; closed days</div>

    @if ($closures->isEmpty())
        <p class="p-hint">Nothing coming up. A day added here takes every barber off it.</p>
    @else
        <ul class="p-setlist">
            @foreach ($closures as $closure)
                <li>
                    <span class="p-setlist-when">
                        {{ \Carbon\Carbon::parse($closure->date)->format('D j M') }}
                    </span>
                    <span class="p-setlist-what">{{ $closure->note ?: 'Closed' }}</span>
                    <form method="POST"
                          action="{{ $portalRoute('closures.destroy', ['closure' => $closure->id]) }}">
                        @csrf
                        @method('DELETE')
                        <button class="p-linkbtn" type="submit">Remove</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ $portalRoute('closures.store') }}">
        @csrf
        <div class="p-hrow-times">
            <div>
                <label class="p-label" for="closure-date">Date</label>
                <input class="p-input @error('date') p-input-invalid @enderror" type="date"
                       id="closure-date" name="date" value="{{ old('date') }}">
            </div>
            <div>
                <label class="p-label" for="closure-note">Why (optional)</label>
                <input class="p-input" type="text" id="closure-note" name="note" maxlength="120"
                       value="{{ old('note') }}" placeholder="Eid, family event">
            </div>
        </div>
        <button class="p-btn p-btn-quiet" type="submit">Add closed day</button>
    </form>
@endsection
