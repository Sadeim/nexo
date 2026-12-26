@extends($portalLayout)
@section('title', 'Earnings')
@section('heading', 'Earnings')

@section('content')
    {{-- Placeholder by design, in both versions. The one shared money
         source now exists (App\Services\EmployeeEarningsService — what the
         admin reports read), so this screen is a view over its
         employeeRow() away; it stays "coming soon" until that is asked for. --}}
    <div class="p-empty">
        <div class="p-empty-title">Coming soon</div>
        Your earnings will appear here once they can be shown to the cent.
    </div>
@endsection
