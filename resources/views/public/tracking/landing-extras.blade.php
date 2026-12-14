{{-- Injected into the mirrored /portal/track landing just above the footer:
     flash messages only. The support-help panel is appended by
     PublicController when the partial exists. (The "Get tracking updates"
     sign-up section was removed from the tracking page at the owner's
     request; e-mail subscriptions remain in the customer account.) --}}
<div class="trk-landing-extras">
    <div class="trk-landing-extras__inner">
        @if(session('success') || (isset($errors) && $errors->any()))
            <div class="trk-flashes" aria-live="polite">
                @if(session('success'))
                    <div class="trk-flash trk-flash--success" role="status">{{ session('success') }}</div>
                @endif
                @if(isset($errors) && $errors->any())
                    <div class="trk-flash trk-flash--error" role="alert">
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>
