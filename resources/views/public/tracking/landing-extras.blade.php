{{-- Injected into the mirrored /portal/track landing just above the footer:
     tracking-updates ("Notify me") panel + flash messages. The support-help
     panel is appended by PublicController when the partial exists. --}}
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

        @if(\App\Models\Setting::getValue('tracking_subscriptions_enabled', '1') === '1')
            @include('public.tracking.notify-form', ['number' => '', 'uid' => 'landing', 'showNumberField' => true])
        @endif
    </div>
</div>
