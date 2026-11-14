@extends('admin.layouts.master', ['is_active_parent' => 'pos', 'is_active' => 'schedule'])
@section('title', $subject->name . ' — hours')
@section('content')
    <div class="d-flex flex-column flex-column-fluid" id="kt_content">
        <div class="post d-flex flex-column-fluid" id="kt_post">
            <div id="kt_content_container" class="container-xxl">

                <div class="page-content-header mb-5">
                    <h2 class="table-title">{{ $subject->name }} — hours</h2>
                    <a class="text-muted fs-7" href="{{ route('admin.schedule.index') }}">&larr; All barbers</a>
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

                @if ($conflicts['count'] > 0)
                    <div class="alert alert-warning d-flex align-items-start">
                        <i class="fa-solid fa-triangle-exclamation me-3 fs-3 mt-1"></i>
                        <div class="fs-7">
                            {{-- After "one of", the noun stays plural. --}}
                            <strong>{{ $conflicts['count'] }} of {{ $subject->first_name }}'s bookings
                                {{ $conflicts['count'] === 1 ? 'falls' : 'fall' }} outside these hours.</strong>
                            <div class="mt-1">Nothing has been cancelled or moved.</div>
                            <ul class="mt-2 mb-0">
                                @foreach ($conflicts['bookings'] as $booking)
                                    <li>
                                        {{ \Carbon\Carbon::parse($booking->date)->format('D j M') }}
                                        at {{ \Carbon\Carbon::parse($booking->time)->format('g:i A') }}
                                        — {{ $booking->name ?: 'Walk-in' }}
                                    </li>
                                @endforeach
                                @if ($conflicts['count'] > $conflicts['bookings']->count())
                                    <li>… and {{ $conflicts['count'] - $conflicts['bookings']->count() }} more.</li>
                                @endif
                            </ul>
                        </div>
                    </div>
                @endif

                <div class="card card-flush mb-5">
                    <div class="card-header pt-6">
                        <h3 class="card-title">Ordinary week</h3>
                        <div class="card-toolbar">
                            <span class="text-muted fs-8">
                                Always kept inside the shop's own hours for that weekday.
                            </span>
                        </div>
                    </div>
                    <div class="card-body">
                        @include('admin.schedule.sub.weekly-form')
                    </div>
                </div>

                <div class="card card-flush mb-5">
                    <div class="card-header pt-6">
                        <h3 class="card-title">The next fortnight</h3>
                    </div>
                    <div class="card-body pt-0">
                        <table class="table table-row-bordered align-middle fs-7">
                            <tbody>
                                @foreach ($strip as $day)
                                    <tr>
                                        <td style="width:120px">
                                            {{ $day['day'] }} {{ $day['number'] }}
                                            @if ($day['is_today'])
                                                <span class="badge badge-light-primary ms-1">today</span>
                                            @endif
                                        </td>
                                        <td>
                                            @switch($day['status'])
                                                @case('shut')
                                                    <span class="text-muted">Shop closed{{ $day['closure_note'] ? ' — ' . $day['closure_note'] : '' }}</span>
                                                    @break
                                                @case('off')
                                                    <span class="badge badge-light-danger">Off</span>
                                                    @break
                                                @case('custom')
                                                    <span class="badge badge-light-warning">{{ $day['hours'] }}</span>
                                                    @break
                                                @default
                                                    {{ $day['hours'] }}
                                            @endswitch
                                            @if ($day['note'])
                                                <span class="text-muted fs-8 ms-2">{{ $day['note'] }}</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-muted fs-8">{{ $day['set_by'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card card-flush mb-5">
                    <div class="card-header pt-6">
                        <h3 class="card-title">Change a day</h3>
                    </div>
                    <div class="card-body">
                        @include('admin.schedule.sub.day-form')
                    </div>
                </div>

            </div>
        </div>
    </div>
@endsection
