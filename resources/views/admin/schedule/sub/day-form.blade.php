{{-- Off / Custom / Clear, for one date.

     The same three actions the barber taps on their phone, posting to the
     same shared form request and the same writer — which is also what
     records who made the change.

     Expects: $employees (a collection to choose from, or one already fixed as
     $subject), and optionally $subject. --}}
<form method="POST" action="{{ route('admin.schedule.day') }}">
    @csrf

    <div class="row g-4 align-items-end">
        @isset($subject)
            <input type="hidden" name="employee_id" value="{{ $subject->id }}">
        @else
            <div class="col-md-3">
                <label class="fs-6 fw-semibold mb-2" for="day-employee">Barber</label>
                <select class="form-select" id="day-employee" name="employee_id">
                    @foreach ($employees as $barber)
                        <option value="{{ $barber->id }}" @selected(old('employee_id') == $barber->id)>
                            {{ $barber->name }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endisset

        <div class="col-md-3">
            <label class="fs-6 fw-semibold mb-2" for="day-date">Date</label>
            <input type="date" class="form-control @error('date') is-invalid @enderror"
                   id="day-date" name="date" value="{{ old('date', now()->toDateString()) }}">
        </div>

        <div class="col-md-3">
            <label class="fs-6 fw-semibold mb-2" for="day-action">That day is</label>
            <select class="form-select" id="day-action" name="action">
                <option value="{{ \App\Support\ScheduleForm::DAY_OFF }}">A day off</option>
                <option value="{{ \App\Support\ScheduleForm::DAY_CUSTOM }}">Different hours</option>
                <option value="{{ \App\Support\ScheduleForm::DAY_CLEAR }}">Back to normal</option>
            </select>
        </div>

        <div class="col-md-3">
            <label class="fs-8 text-muted mb-1" for="day-from">From</label>
            <input type="time" class="form-control @error('start_time') is-invalid @enderror"
                   id="day-from" name="start_time" value="{{ old('start_time') }}">
        </div>

        <div class="col-md-3">
            <label class="fs-8 text-muted mb-1" for="day-to">To</label>
            <input type="time" class="form-control @error('end_time') is-invalid @enderror"
                   id="day-to" name="end_time" value="{{ old('end_time') }}">
        </div>

        <div class="col-md-6">
            <label class="fs-8 text-muted mb-1" for="day-note">Note</label>
            <input type="text" class="form-control" id="day-note" name="note" maxlength="120"
                   value="{{ old('note') }}" placeholder="Dentist, flight">
        </div>

        {{-- A time input with a picker icon needs about 180px; at col-md-1
             it rendered as a dash, and the Save button wrapped to "Sa / ve". --}}
        <div class="col-md-3">
            <button type="submit" class="btn btn-light-primary w-100">Save</button>
        </div>
    </div>
</form>
