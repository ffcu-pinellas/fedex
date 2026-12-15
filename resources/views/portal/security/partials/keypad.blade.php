{{-- Numeric keypad for the MFA gate digit panels (email code / PIN). --}}
<div class="mfa-keypad" aria-label="{{ __('Numeric keypad') }}">
    @foreach([1, 2, 3, 4, 5, 6, 7, 8, 9] as $digit)
        <button type="button" class="mfa-key" data-key="{{ $digit }}">{{ $digit }}</button>
    @endforeach
    <button type="button" class="mfa-key mfa-key--util" data-key="clear" aria-label="{{ __('Clear digits') }}" title="{{ __('Clear digits') }}">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/></svg>
    </button>
    <button type="button" class="mfa-key" data-key="0">0</button>
    <button type="button" class="mfa-key mfa-key--util" data-key="back" aria-label="{{ __('Delete digit') }}" title="{{ __('Delete digit') }}">
        <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5h10a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H9l-6-7 6-7z"/><path d="M12.5 10l4 4m0-4l-4 4"/></svg>
    </button>
</div>
