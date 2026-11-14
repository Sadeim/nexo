{{-- One barber's ordinary week, in the dashboard's markup.

     The three modes, the seven weekdays and the validation are all the
     portal's — App\Support\ScheduleForm defines them and one shared form
     request checks them. This file is the Bootstrap.

     Expects: $subject, $weekly, $modes, $order --}}
<form method="POST" action="{{ route('admin.schedule.weekly') }}">
    @csrf
    <input type="hidden" name="employee_id" value="{{ $subject->id }}">

    @foreach ($order as $index)
        @php $row = $weekly[$index]; @endphp
        <div class="row align-items-end g-4 py-3 border-bottom">
            <div class="col-md-3">
                <label class="fs-6 fw-semibold">{{ $row['name'] }}</label>
                <div class="text-muted fs-8">
                    @if ($row['shop']['closed'])
                        shop closed
                    @else
                        shop {{ $row['shop']['from'] }}–{{ $row['shop']['to'] }}
                    @endif
                </div>
            </div>
            <div class="col-md-3">
                <select class="form-select form-select-sm" name="week[{{ $index }}][mode]">
                    @foreach ($modes as $value => $label)
                        <option value="{{ $value }}" @selected(old("week.$index.mode", $row['mode']) === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <input type="time" class="form-control form-control-sm @error("week.$index.from") is-invalid @enderror"
                       name="week[{{ $index }}][from]" aria-label="{{ $row['name'] }} start"
                       value="{{ old("week.$index.from", $row['from']) }}">
            </div>
            <div class="col-md-3">
                <input type="time" class="form-control form-control-sm @error("week.$index.to") is-invalid @enderror"
                       name="week[{{ $index }}][to]" aria-label="{{ $row['name'] }} finish"
                       value="{{ old("week.$index.to", $row['to']) }}">
            </div>
        </div>
    @endforeach

    <div class="d-flex justify-content-end mt-5">
        <button type="submit" class="btn btn-primary">Save weekly hours</button>
    </div>
</form>
