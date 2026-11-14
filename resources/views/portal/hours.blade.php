@extends($portalLayout)
@section('title', $isSelf ? 'My hours' : $subject->name . ' — hours')
@section('heading', $isSelf ? 'My hours' : $subject->first_name)
@section('meta', $isSelf ? 'The days you work' : 'Hours for ' . $subject->name)

@section('content')
    {{-- A manager arrives here from All Bookings, so there is a way back to
         the day they were reading. --}}
    @unless ($isSelf)
        <div class="p-backlink">
            <a href="{{ $portalRoute('team') }}">&larr; All Bookings</a>
        </div>
    @endunless

    @include('portal.partials.hours-editor', ['showTitle' => false])
@endsection
