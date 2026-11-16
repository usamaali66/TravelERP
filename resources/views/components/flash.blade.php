{{-- Pop-up toast for the session flash ("New Booking Added!", "You can't perform this operation"). Shown by app.js. --}}
@if (session('toast'))
    <span hidden data-flash="{{ session('toast.message') }}" data-flash-type="{{ session('toast.type', 'success') }}"></span>
@endif
@if ($errors->any() && ! ($quiet ?? false))
    <span hidden data-flash="Please check the highlighted fields." data-flash-type="error"></span>
@endif
<noscript>
    @if (session('toast'))
        <div class="toast-stack"><div class="toast" role="status">{{ session('toast.message') }}</div></div>
    @endif
</noscript>
