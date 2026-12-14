@php
    /*
     * Tracking updates "Notify me" form (shared by the public landing and the
     * results view). Posts the exact contract used by the tracking-notify
     * feature: number, email, phone, channels[] (email|sms), events[]
     * (picked_up|in_transit|out_for_delivery|delivered) + @csrf.
     * The action falls back to the legacy subscribe route while the notify
     * route is unavailable, so the form never points at a dead endpoint.
     */
    $uid = $uid ?? 'main';
    $showNumberField = $showNumberField ?? false;
    $notifyAction = \Illuminate\Support\Facades\Route::has('portal.track.notify')
        ? route('portal.track.notify')
        : route('portal.track.subscribe');
    $notifyNumber = $number ?? '';
    $notifyEmail = old('email', auth()->user()->email ?? '');
    $notifyPhone = old('phone', '');
    $defaultEvents = ['picked_up', 'in_transit', 'out_for_delivery', 'delivered'];
    $selectedEvents = old('events', $defaultEvents);
    $selectedEvents = is_array($selectedEvents) ? $selectedEvents : $defaultEvents;
    $selectedChannels = old('channels', ['email']);
    $selectedChannels = is_array($selectedChannels) ? $selectedChannels : ['email'];
    $eventLabels = [
        'picked_up' => 'Picked up',
        'in_transit' => 'In transit',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
    ];
    $numberId = 'trk-notify-number-' . $uid;
    $emailId = 'trk-notify-email-' . $uid;
    $phoneId = 'trk-notify-phone-' . $uid;
@endphp
<section class="trk-notify" aria-labelledby="trk-notify-title-{{ $uid }}">
    <div class="trk-notify__intro">
        <h2 class="trk-notify__title" id="trk-notify-title-{{ $uid }}">Get tracking updates</h2>
        <p class="trk-notify__copy">Choose how and when we contact you about this shipment. We'll send a message as it moves.</p>
    </div>
    <form class="trk-notify__form" method="POST" action="{{ $notifyAction }}" data-trk-notify-form>
        @csrf
        @if($showNumberField)
            <div class="trk-notify__field trk-notify__field--number">
                <label class="trk-notify__label" for="{{ $numberId }}">Tracking number</label>
                <input class="trk-notify__input" id="{{ $numberId }}" type="text" name="number" value="{{ old('number', $notifyNumber) }}" placeholder="e.g. 281397569145" autocomplete="off" autocapitalize="characters" spellcheck="false" required aria-required="true">
            </div>
        @else
            <input type="hidden" name="number" value="{{ $notifyNumber }}">
        @endif

        <fieldset class="trk-notify__group">
            <legend class="trk-notify__legend">Send updates by</legend>
            <div class="trk-notify__checks">
                <label class="trk-notify__check">
                    <input type="checkbox" name="channels[]" value="email" @checked(in_array('email', $selectedChannels, true)) data-trk-channel="email">
                    <span>Email</span>
                </label>
                <label class="trk-notify__check">
                    <input type="checkbox" name="channels[]" value="sms" @checked(in_array('sms', $selectedChannels, true)) data-trk-channel="sms">
                    <span>Phone (SMS)</span>
                </label>
            </div>
        </fieldset>

        <div class="trk-notify__fields">
            <div class="trk-notify__field" data-trk-channel-field="email">
                <label class="trk-notify__label" for="{{ $emailId }}">Email address</label>
                <input class="trk-notify__input" id="{{ $emailId }}" type="email" name="email" value="{{ $notifyEmail }}" placeholder="you@example.com" autocomplete="email" inputmode="email" @if(in_array('email', $selectedChannels, true)) required @endif aria-required="{{ in_array('email', $selectedChannels, true) ? 'true' : 'false' }}">
            </div>
            <div class="trk-notify__field" data-trk-channel-field="sms">
                <label class="trk-notify__label" for="{{ $phoneId }}">Mobile phone number</label>
                <input class="trk-notify__input" id="{{ $phoneId }}" type="tel" name="phone" value="{{ $notifyPhone }}" placeholder="+1 901 555 0100" autocomplete="tel" inputmode="tel" @if(in_array('sms', $selectedChannels, true)) required @endif aria-required="{{ in_array('sms', $selectedChannels, true) ? 'true' : 'false' }}">
                <p class="trk-notify__hint">Include your country code, for example +1 901 555 0100.</p>
            </div>
        </div>

        <fieldset class="trk-notify__group">
            <legend class="trk-notify__legend">Notify me when the shipment is</legend>
            <div class="trk-notify__checks trk-notify__checks--events">
                @foreach($eventLabels as $value => $label)
                    <label class="trk-notify__check">
                        <input type="checkbox" name="events[]" value="{{ $value }}" @checked(in_array($value, $selectedEvents, true))>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <p class="trk-notify__error" data-trk-notify-error role="alert" hidden></p>

        <div class="trk-notify__actions">
            <button type="submit" class="trk-notify__submit">Notify me</button>
            <p class="trk-notify__fine">We'll only use these details to send tracking updates for this shipment. You can unsubscribe at any time.</p>
        </div>
    </form>
</section>
