@extends('layouts.portal')

@section('title', __('tracking_notify.admin.title'))

@section('content')
<div class="page-head">
    <div>
        <h1 class="page">{{ __('tracking_notify.admin.title') }}</h1>
        <p class="subtitle">{{ __('tracking_notify.admin.subtitle') }}</p>
    </div>
</div>

@if($smsConfigured)
    <div class="notice info">{{ __('tracking_notify.admin.sms_configured') }}</div>
@else
    <div class="notice warn">{{ __('tracking_notify.admin.sms_not_configured') }}</div>
@endif

<form method="POST" action="{{ route('admin.tracking-notifications.update') }}" id="tracking-notify-settings">
    @csrf

    <div class="card">
        <h2>{{ __('tracking_notify.admin.events_heading') }}</h2>
        <p class="small">{{ __('tracking_notify.admin.events_help') }}</p>
        <div class="frow">
            @foreach($events as $event)
                <label class="check-row">
                    <input type="checkbox" name="events[]" value="{{ $event }}" @checked(in_array($event, $enabledEvents, true))>
                    <span>
                        {{ __('tracking_notify.events.' . $event) }}
                        <span class="small"><code>{{ $event }}</code></span>
                    </span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="card">
        <h2>{{ __('tracking_notify.admin.channels_heading') }}</h2>
        <p class="small">{{ __('tracking_notify.admin.channels_help') }}</p>
        <div class="frow">
            @foreach($channels as $channel)
                <label class="check-row">
                    <input type="checkbox" name="channels[]" value="{{ $channel }}" @checked(in_array($channel, $enabledChannels, true))>
                    <span>
                        {{ __('tracking_notify.channels.' . $channel) }}
                        <span class="small"><code>{{ $channel }}</code></span>
                    </span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="card">
        <h2>{{ __('tracking_notify.admin.owner_heading') }}</h2>
        <input type="hidden" name="owner" value="0">
        <label class="check-row">
            <input type="checkbox" name="owner" value="1" @checked($ownerEnabled)>
            <span>{{ __('tracking_notify.admin.owner_label') }}</span>
        </label>

        <h2 style="margin-top:26px">{{ __('tracking_notify.admin.photo_heading') }}</h2>
        <input type="hidden" name="delivered_photo" value="0">
        <label class="check-row">
            <input type="checkbox" name="delivered_photo" value="1" @checked($photoEnabled)>
            <span>{{ __('tracking_notify.admin.photo_label') }}</span>
        </label>
    </div>

    <div class="card">
        <h2>{{ __('tracking_notify.admin.window_heading') }}</h2>
        <p class="small">{{ __('tracking_notify.admin.window_help', ['window' => $windowPreview]) }}</p>
        <div class="frow">
            <div>
                <label class="f" for="tracking-window-start">{{ __('tracking_notify.admin.window_start') }}</label>
                <input type="text" id="tracking-window-start" name="window_start" value="{{ $windowStart }}" maxlength="5" placeholder="11:00" inputmode="numeric" autocomplete="off" required>
            </div>
            <div>
                <label class="f" for="tracking-window-end">{{ __('tracking_notify.admin.window_end') }}</label>
                <input type="text" id="tracking-window-end" name="window_end" value="{{ $windowEnd }}" maxlength="5" placeholder="15:00" inputmode="numeric" autocomplete="off" required>
            </div>
        </div>
        <p class="small" style="margin-top:12px">
            {{ __('tracking_notify.admin.window_preview') }}: <strong>{{ $windowPreview }}</strong>
        </p>
    </div>

    <div class="card">
        <h2>{{ __('tracking_notify.admin.templates_heading') }}</h2>
        <p class="small">{{ __('tracking_notify.admin.templates_help') }}</p>

        @foreach($events as $event)
            <h3 style="margin-top:24px;color:var(--purple-dark)">
                {{ __('tracking_notify.events.' . $event) }}
                <span class="small"><code>{{ $event }}</code></span>
            </h3>
            <div class="frow">
                <div>
                    <label class="f" for="tpl-{{ $event }}-en">{{ __('tracking_notify.admin.template_en') }}</label>
                    <textarea id="tpl-{{ $event }}-en" name="templates[{{ $event }}][en]" rows="5" spellcheck="true" style="font-size:13px">{{ $templates[$event]['en'] }}</textarea>
                </div>
                <div>
                    <label class="f" for="tpl-{{ $event }}-es">{{ __('tracking_notify.admin.template_es') }}</label>
                    <textarea id="tpl-{{ $event }}-es" name="templates[{{ $event }}][es]" rows="5" spellcheck="true" style="font-size:13px">{{ $templates[$event]['es'] }}</textarea>
                </div>
            </div>
        @endforeach

        <details style="margin-top:22px">
            <summary class="small" style="cursor:pointer;font-weight:700;color:var(--purple)">{{ __('tracking_notify.admin.placeholders_heading') }}</summary>
            <ul class="small" style="columns:2;column-gap:28px;margin-top:10px;padding-left:18px">
                @foreach($placeholders as $token => $description)
                    <li style="break-inside:avoid;margin-bottom:5px"><code>{{ $token }}</code> — {{ $description }}</li>
                @endforeach
            </ul>
        </details>

        <button class="btn orange" type="submit" style="margin-top:20px">{{ __('tracking_notify.admin.save') }}</button>
    </div>
</form>

<div class="card">
    <h2>{{ __('tracking_notify.admin.test_heading') }}</h2>
    <p class="small">{{ __('tracking_notify.admin.test_help') }}</p>
    <form method="POST" action="{{ route('admin.tracking-notifications.test') }}">
        @csrf
        <div class="frow3">
            <div>
                <label class="f" for="tracking-test-event">{{ __('tracking_notify.admin.test_event') }}</label>
                <select id="tracking-test-event" name="event">
                    @foreach($events as $event)
                        <option value="{{ $event }}" @selected($event === 'out_for_delivery')>{{ __('tracking_notify.events.' . $event) }} ({{ $event }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="f" for="tracking-test-locale">{{ __('tracking_notify.admin.test_locale') }}</label>
                <select id="tracking-test-locale" name="locale">
                    <option value="en" @selected(app()->getLocale() !== 'es')>{{ __('tracking_notify.admin.test_locale_en') }}</option>
                    <option value="es" @selected(app()->getLocale() === 'es')>{{ __('tracking_notify.admin.test_locale_es') }}</option>
                </select>
            </div>
            <div>
                <label class="f" for="tracking-test-recipient">{{ __('tracking_notify.admin.test_recipient') }}</label>
                <input type="email" id="tracking-test-recipient" name="recipient" value="{{ auth()->user()->email }}" required>
            </div>
        </div>
        <button class="btn orange sm" type="submit" style="margin-top:14px">{{ __('tracking_notify.admin.test_submit') }}</button>
    </form>
</div>

<div class="card flush">
    <div class="card-pad">
        <h2>{{ __('tracking_notify.admin.subscribers_heading') }}</h2>
        <p class="small">{{ __('tracking_notify.admin.subscribers_help') }}</p>
        <form class="filters" method="GET" action="{{ route('admin.tracking-notifications.index') }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('tracking_notify.admin.search_placeholder') }}" aria-label="{{ __('tracking_notify.admin.search_placeholder') }}">
            <button class="btn sm" type="submit">{{ __('tracking_notify.admin.search') }}</button>
            @if($search !== '')
                <a class="btn light sm" href="{{ route('admin.tracking-notifications.index') }}">{{ __('tracking_notify.admin.clear') }}</a>
            @endif
        </form>
    </div>
    <div class="table-scroll">
        <table class="tbl">
            <thead>
                <tr>
                    <th>{{ __('tracking_notify.admin.col_tracking') }}</th>
                    <th>{{ __('tracking_notify.admin.col_email') }}</th>
                    <th>{{ __('tracking_notify.admin.col_phone') }}</th>
                    <th>{{ __('tracking_notify.admin.col_events') }}</th>
                    <th>{{ __('tracking_notify.admin.col_created') }}</th>
                    <th>{{ __('tracking_notify.admin.col_active') }}</th>
                    <th class="actions">{{ __('tracking_notify.admin.col_actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($subscribers as $subscription)
                    <tr>
                        <td><code>{{ $subscription->tracking_number }}</code></td>
                        <td>{{ $subscription->email ?: '—' }}</td>
                        <td>{{ $subscription->phone ?: '—' }}</td>
                        <td>{{ $subscription->eventLabels() }}</td>
                        <td>{{ $subscription->created_at?->format('M j, Y g:i A') ?? '—' }}</td>
                        <td>
                            @if($subscription->isActive())
                                <span class="badge green">{{ __('tracking_notify.admin.active_yes') }}</span>
                            @else
                                <span class="badge grey">{{ __('tracking_notify.admin.active_no') }}</span>
                            @endif
                        </td>
                        <td class="actions">
                            @if($subscription->isActive())
                                <form method="POST" action="{{ route('admin.tracking-notifications.subscribers.unsubscribe', $subscription) }}" style="display:inline" onsubmit="return confirm('{{ __('tracking_notify.admin.confirm_unsubscribe') }}')">
                                    @csrf
                                    <button class="btn sm light" type="submit">{{ __('tracking_notify.admin.unsubscribe') }}</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.tracking-notifications.subscribers.destroy', $subscription) }}" style="display:inline" onsubmit="return confirm('{{ __('tracking_notify.admin.confirm_remove') }}')">
                                @csrf
                                @method('DELETE')
                                <button class="btn sm light" type="submit">{{ __('tracking_notify.admin.remove') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            {{ $search !== '' ? __('tracking_notify.admin.subscribers_empty') : __('tracking_notify.admin.no_subscribers') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($subscribers->hasPages())
        <div class="card-pad">{{ $subscribers->links() }}</div>
    @endif
</div>
@endsection
