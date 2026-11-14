{{-- The portal's two one-liners: something worked, or something was
     refused. Both live here so a screen that flashes one does not have to
     know how the other is styled. --}}
@if (session('portal_status'))
    <div class="p-flash">{{ session('portal_status') }}</div>
@endif

@if (session('portal_error'))
    <div class="p-error">{{ session('portal_error') }}</div>
@endif
