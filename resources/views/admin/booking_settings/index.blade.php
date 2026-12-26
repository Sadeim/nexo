@extends('admin.layouts.master', ['is_active_parent' => 'settings', 'is_active' => 'booking_settings'])
@section('title', 'Booking & Hours')
@section('content')
    <div class="d-flex flex-column flex-column-fluid" id="kt_content">
        <div class="post d-flex flex-column-fluid" id="kt_post">
            <div id="kt_content_container" class="container-xxl">

                <div class="page-content-header mb-5">
                    <h2 class="table-title">Booking &amp; Hours</h2>
                </div>

                {{-- The fields are not written out in this file. They come from
                     App\Support\ScheduleForm, which is the same array the portal's
                     Settings screen loops over — so a setting cannot exist on one
                     screen and be missing from the other, and both post the same
                     names into the same validator and the same writer. This view
                     owns the Bootstrap and nothing else. --}}

                @if (session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                @if ($conflicts['count'] > 0)
                    <div class="alert alert-warning d-flex align-items-start">
                        <i class="fa-solid fa-triangle-exclamation me-3 fs-3 mt-1"></i>
                        <div class="fs-7">
                            <strong>{{ $conflicts['count'] }}
                                {{ \Illuminate\Support\Str::plural('booking', $conflicts['count']) }}
                                {{ $conflicts['count'] === 1 ? 'falls' : 'fall' }} outside the hours below.</strong>
                            <div class="mt-1">
                                Changing the hours never cancels or moves anything — these still stand, and
                                somebody has to ring the customer.
                            </div>
                            <ul class="mt-2 mb-0">
                                @foreach ($conflicts['bookings'] as $booking)
                                    <li>
                                        {{ \Carbon\Carbon::parse($booking->date)->format('D j M') }}
                                        at {{ \Carbon\Carbon::parse($booking->time)->format('g:i A') }}
                                        — {{ $booking->name ?: 'Walk-in' }}
                                        @if ($booking->barber)
                                            ({{ $booking->barber->name }})
                                        @endif
                                    </li>
                                @endforeach
                                @if ($conflicts['count'] > $conflicts['bookings']->count())
                                    <li>… and {{ $conflicts['count'] - $conflicts['bookings']->count() }} more.</li>
                                @endif
                            </ul>
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.booking_settings.update') }}">
                    @csrf

                    <div class="card card-flush mb-5">
                        <div class="card-header pt-6">
                            <h3 class="card-title">Opening hours</h3>
                            <div class="card-toolbar">
                                <span class="text-muted fs-8">
                                    The door, not the last appointment — that is set below.
                                </span>
                            </div>
                        </div>
                        <div class="card-body">
                            @foreach ($order as $index)
                                @php $day = $week[$index]; @endphp
                                <div class="row align-items-end g-4 py-3 border-bottom">
                                    <div class="col-md-3">
                                        <label class="fs-6 fw-semibold">
                                            {{ \App\Services\ShopSettings::WEEKDAY_NAMES[$index] }}
                                        </label>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="fs-8 text-muted mb-1" for="shop-from-{{ $index }}">Opens</label>
                                        <input type="time" class="form-control @error("week.$index.from") is-invalid @enderror"
                                               id="shop-from-{{ $index }}" name="week[{{ $index }}][from]"
                                               value="{{ old("week.$index.from", $day['from']) }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="fs-8 text-muted mb-1" for="shop-to-{{ $index }}">Closes</label>
                                        <input type="time" class="form-control @error("week.$index.to") is-invalid @enderror"
                                               id="shop-to-{{ $index }}" name="week[{{ $index }}][to]"
                                               value="{{ old("week.$index.to", $day['to']) }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-check form-switch form-check-custom">
                                            <input class="form-check-input" type="checkbox" value="1"
                                                   name="week[{{ $index }}][closed]"
                                                   @checked(old("week.$index.closed", $day['closed']))>
                                            <span class="form-check-label fs-7">Closed</span>
                                        </label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="card card-flush mb-5">
                        <div class="card-header pt-6">
                            <h3 class="card-title">Booking rules</h3>
                        </div>
                        <div class="card-body">
                            <div class="row g-9">
                                @foreach ($fields as $key => $field)
                                    <div class="{{ $field['type'] === 'textarea' ? 'col-md-12' : 'col-md-6' }}">
                                        @if ($field['type'] === 'toggle')
                                            <label class="form-check form-switch form-check-custom mb-2">
                                                <input class="form-check-input" type="checkbox" value="1"
                                                       name="{{ $key }}" @checked(old($key, $values[$key]))>
                                                <span class="form-check-label fs-6 fw-semibold">{{ $field['label'] }}</span>
                                            </label>
                                        @elseif ($field['type'] === 'pin')
                                            {{-- Write-only: never a value, not even old(). --}}
                                            <label class="fs-6 fw-semibold mb-2" for="set-{{ $key }}">{{ $field['label'] }}</label>
                                            <input type="password" inputmode="numeric" pattern="[0-9]*" autocomplete="new-password"
                                                   class="form-control @error($key) is-invalid @enderror"
                                                   id="set-{{ $key }}" name="{{ $key }}" maxlength="8"
                                                   placeholder="{{ $values[$key.'_set'] ? 'A PIN is set — type a new one to change it' : 'No PIN set yet' }}">
                                            @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                            @if ($values[$key.'_set'])
                                                <label class="form-check form-check-custom mt-3">
                                                    <input class="form-check-input" type="checkbox" value="1" name="{{ $key }}_clear">
                                                    <span class="form-check-label fs-7">Remove the PIN</span>
                                                </label>
                                            @endif
                                        @elseif ($field['type'] === 'textarea')
                                            <label class="fs-6 fw-semibold mb-2" for="set-{{ $key }}">{{ $field['label'] }}</label>
                                            <textarea class="form-control @error($key) is-invalid @enderror"
                                                      id="set-{{ $key }}" name="{{ $key }}" rows="2"
                                                      maxlength="500">{{ old($key, $values[$key]) }}</textarea>
                                        @else
                                            <label class="fs-6 fw-semibold mb-2" for="set-{{ $key }}">{{ $field['label'] }}</label>
                                            <div class="input-group">
                                                <input type="number" class="form-control @error($key) is-invalid @enderror"
                                                       id="set-{{ $key }}" name="{{ $key }}"
                                                       min="{{ $field['min'] }}" max="{{ $field['max'] }}"
                                                       value="{{ old($key, $values[$key]) }}">
                                                <span class="input-group-text">{{ $field['suffix'] ?? '' }}</span>
                                            </div>
                                        @endif
                                        <div class="text-muted fs-8 mt-2">{{ $field['help'] }}</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mb-8">
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>

                <div class="card card-flush mb-5">
                    <div class="card-header pt-6">
                        <h3 class="card-title">Holidays &amp; closed days</h3>
                        <div class="card-toolbar">
                            <span class="text-muted fs-8">A day added here takes every barber off it.</span>
                        </div>
                    </div>
                    <div class="card-body">
                        @if ($closures->isEmpty())
                            <div class="text-muted fs-7 mb-5">Nothing coming up.</div>
                        @else
                            <table class="table align-middle fs-7 mb-5">
                                <tbody>
                                    @foreach ($closures as $closure)
                                        <tr>
                                            <td style="width:160px">
                                                {{ \Carbon\Carbon::parse($closure->date)->format('D j M Y') }}
                                            </td>
                                            <td>{{ $closure->note ?: 'Closed' }}</td>
                                            <td class="text-end" style="width:120px">
                                                <form method="POST"
                                                      action="{{ route('admin.booking_settings.closures.destroy', $closure->id) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-light-danger">Remove</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif

                        <form method="POST" action="{{ route('admin.booking_settings.closures.store') }}">
                            @csrf
                            <div class="row g-4 align-items-end">
                                <div class="col-md-3">
                                    <label class="fs-6 fw-semibold mb-2" for="closure-date">Date</label>
                                    <input type="date" class="form-control @error('date') is-invalid @enderror"
                                           id="closure-date" name="date" value="{{ old('date') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="fs-6 fw-semibold mb-2" for="closure-note">Why (optional)</label>
                                    <input type="text" class="form-control" id="closure-note" name="note"
                                           maxlength="120" value="{{ old('note') }}"
                                           placeholder="Eid, family event">
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-light-primary">Add closed day</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>
@endsection
