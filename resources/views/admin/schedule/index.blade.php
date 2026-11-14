@extends('admin.layouts.master', ['is_active_parent' => 'pos', 'is_active' => 'schedule'])
@section('title', 'Schedule')
@section('content')
    <div class="d-flex flex-column flex-column-fluid" id="kt_content">
        <div class="post d-flex flex-column-fluid" id="kt_post">
            <div id="kt_content_container" class="container-xxl">

                <div class="page-content-header mb-5">
                    <h2 class="table-title">Schedule</h2>
                </div>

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

                @if ($barbers->isEmpty())
                    <div class="card card-flush">
                        <div class="card-body">
                            <div class="text-muted fs-6">
                                No barbers are published yet. Publish one under
                                <a href="{{ route('admin.employees.index') }}">Employees</a> and their
                                fortnight appears here.
                            </div>
                        </div>
                    </div>
                @else

                    {{-- The next fortnight, every barber at once.

                         Built from the same ScheduleBoard::stripFor() that draws the
                         14-day strip on a barber's phone, so a cell here and a chip
                         there cannot disagree about a day. --}}
                    <div class="card card-flush mb-5">
                        <div class="card-header pt-6">
                            <h3 class="card-title">The next fortnight</h3>
                            <div class="card-toolbar">
                                <span class="text-muted fs-8">
                                    Hover a cell for the hours. Grey is the shop being shut.
                                </span>
                            </div>
                        </div>
                        <div class="card-body pt-0">
                            <div class="table-responsive">
                                <table class="table table-row-bordered align-middle fs-8 sched-grid">
                                    <thead>
                                        <tr class="text-gray-400 fw-bold text-uppercase">
                                            <th style="min-width:160px">Barber</th>
                                            @foreach ($grid['dates'] as $date)
                                                <th class="text-center">
                                                    {{ $date['day'] }}<br>{{ $date['number'] }}
                                                </th>
                                            @endforeach
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($grid['rows'] as $row)
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold fs-7">{{ $row['employee']->name }}</div>
                                                    <div class="text-muted fs-8">
                                                        {{-- Their ordinary week, as a sentence. Only the days
                                                             that differ from the shop are worth saying; every
                                                             barber starts with none of them. --}}
                                                        @php
                                                            $set = collect($row['weekly'])
                                                                ->filter(fn ($day) => $day['mode'] !== \App\Support\ScheduleForm::MODE_FOLLOW)
                                                                ->map(fn ($day) => $day['mode'] === \App\Support\ScheduleForm::MODE_OFF
                                                                    ? substr($day['name'], 0, 3) . ' off'
                                                                    : substr($day['name'], 0, 3) . ' ' . $day['from'] . '–' . $day['to']);
                                                        @endphp
                                                        {{ $set->isEmpty() ? 'Follows the shop every day' : $set->implode(' · ') }}
                                                    </div>
                                                </td>

                                                @foreach ($row['days'] as $day)
                                                    <td class="text-center sched-cell is-{{ $day['status'] }}"
                                                        title="{{ $day['hours'] ?: ($day['status'] === 'shut' ? 'Shop closed' : 'Off') }}{{ $day['note'] ? ' — ' . $day['note'] : '' }}{{ $day['set_by'] ? ' (' . $day['set_by'] . ')' : '' }}">
                                                        @switch($day['status'])
                                                            @case('shut') &mdash; @break
                                                            @case('off') OFF @break
                                                            {{-- The hours themselves are in the cell's title:
                                                                 fourteen columns of "11:00 AM – 4:00 PM" would
                                                                 not fit on any screen. --}}
                                                            @case('custom') PART @break
                                                            @default &bull;
                                                        @endswitch
                                                    </td>
                                                @endforeach

                                                <td class="text-end">
                                                    <a class="btn btn-sm btn-light"
                                                       href="{{ route('admin.schedule.show', $row['employee']->id) }}">Hours</a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex gap-5 mt-4 fs-8 text-muted">
                                <span><span class="sched-key is-normal"></span> Follows the shop</span>
                                <span><span class="sched-key is-custom"></span> Custom hours</span>
                                <span><span class="sched-key is-off"></span> Off</span>
                                <span><span class="sched-key is-shut"></span> Shop closed</span>
                            </div>
                        </div>
                    </div>

                    <div class="card card-flush mb-5">
                        <div class="card-header pt-6">
                            <h3 class="card-title">Change a day</h3>
                            <div class="card-toolbar">
                                <span class="text-muted fs-8">
                                    Never cancels a booking — the barber's own screen lists any that no longer fit.
                                </span>
                            </div>
                        </div>
                        <div class="card-body">
                            @include('admin.schedule.sub.day-form', ['employees' => $barbers])
                        </div>
                    </div>

                @endif

            </div>
        </div>
    </div>

    <style>
        /* Small enough to live with the page rather than in the shared
           dashboard stylesheet, which this screen is the only user of. */
        .sched-grid th, .sched-grid td { padding: 6px 4px; }
        /* !important, reluctantly and specifically: the dashboard theme's
           style.css carries `table > tbody tr td { color: #222 !important }`,
           which no amount of specificity beats. Without this every cell was
           the same grey and the legend below described a grid that did not
           exist. Scoped to .sched-grid so it reaches nothing else. */
        .sched-grid td.sched-cell { font-weight: 600; letter-spacing: .02em; font-size: 13px; }
        .sched-grid td.sched-cell.is-normal { color: #50cd89 !important; }
        .sched-grid td.sched-cell.is-custom { color: #e8a800 !important; }
        .sched-grid td.sched-cell.is-off    { color: #f1416c !important; }
        .sched-grid td.sched-cell.is-shut   { background: #f5f8fa; color: #a1a5b7 !important; }
        .sched-key { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 4px; }
        .sched-key.is-normal { background: #50cd89; }
        .sched-key.is-custom { background: #e8a800; }
        .sched-key.is-off    { background: #f1416c; }
        .sched-key.is-shut   { background: #a1a5b7; }
    </style>
@endsection
