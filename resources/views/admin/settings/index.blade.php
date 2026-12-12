@extends('layouts.portal')
@section('title', 'Settings')
@section('content')
<h1 class="page">Settings</h1>
<p class="subtitle">Database-backed configuration for features, security, mail, Telegram ops, SMS and operations — changes apply immediately. Secret values are masked: leave blank to keep the stored value. (Production secrets can also be supplied via Render environment variables.)</p>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    @foreach($settings as $section => $items)
    <a class="btn light sm" href="#set-{{ $section }}">{{ ucwords($section) }}</a>
    @endforeach
    <a class="btn light sm" href="#set-telegram-actions">Telegram actions</a>
    <a class="btn light sm" href="#set-add">Add setting</a>
</div>

<form method="POST" action="{{ route('admin.settings.update') }}">
  @csrf
  @foreach($settings as $section => $items)
  <div class="card" id="set-{{ $section }}">
    <h2 style="margin-top:0;color:var(--purple-dark);text-transform:capitalize">{{ $section }}</h2>
    @foreach($items as $s)
      <label class="f">{{ ucwords(str_replace('_',' ',$s->key)) }} <span class="small">({{ $s->key }} · {{ $s->type }})</span></label>
      @if($s->type === 'bool')
        <select name="settings[{{ $s->key }}]">
          <option value="1" {{ $s->boolValue() ? 'selected' : '' }}>Enabled</option>
          <option value="0" {{ $s->boolValue() ? '' : 'selected' }}>Disabled</option>
        </select>
      @elseif($s->type === 'secret')
        <input type="password" name="settings[{{ $s->key }}]" value="" autocomplete="off"
               placeholder="{{ $s->value ? '•••••••• configured — leave blank to keep' : 'Not set' }}">
      @elseif($s->type === 'text')
        <textarea name="settings[{{ $s->key }}]" rows="3">{{ $s->value }}</textarea>
      @elseif($s->key === 'mfa_mode')
        <select name="settings[{{ $s->key }}]">
          @foreach(['off' => 'Off', 'optional' => 'Optional (only enrolled users)', 'staff' => 'Required for staff when enrolled', 'required_all' => 'Required for everyone when enrolled', 'strict' => 'Strict — everyone must enrol'] as $val => $label)
          <option value="{{ $val }}" {{ $s->value === $val ? 'selected' : '' }}>{{ $label }}</option>
          @endforeach
        </select>
      @else
        <input type="text" name="settings[{{ $s->key }}]" value="{{ $s->value }}">
      @endif
    @endforeach
  </div>
  @endforeach
  <button class="btn orange" type="submit">Save Settings</button>
</form>

<div class="card" id="set-telegram-actions">
  <h2 style="margin-top:0">Telegram ops bot</h2>
  <p class="small">Webhook URL: <code>{{ url('/api/telegram/webhook') }}</code>. Set <code>telegram_webhook_secret</code> above, then register. Allowed chats come from <code>telegram_admin_chat_ids</code> (comma-separated chat IDs) or the legacy <code>telegram_chat_id</code>. Passwords/PINs/codes are never sent to Telegram.</p>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <form method="POST" action="{{ route('admin.settings.telegram.test') }}">@csrf<button class="btn light sm">Send test message</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook') }}">@csrf<button class="btn light sm">Register webhook</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook.delete') }}" onsubmit="return confirm('Delete the Telegram webhook?')">@csrf<button class="btn light sm">Delete webhook</button></form>
  </div>
</div>

<div class="card" id="set-add">
  <h2 style="margin-top:0">Add a setting</h2>
  <form method="POST" action="{{ route('admin.settings.update') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">Key (a-z, 0-9, _)</label><input type="text" name="add_key" required></div>
      <div><label class="f">Section</label><input type="text" name="add_section" value="general" required></div>
      <div><label class="f">Type</label><select name="add_type"><option>string</option><option>text</option><option>bool</option><option>number</option><option>secret</option></select></div>
    </div>
    <label class="f">Value</label><input type="text" name="add_value">
    <button class="btn orange sm" style="margin-top:12px" type="submit">Create setting</button>
  </form>
  <form method="POST" action="{{ route('admin.settings.delete-key') }}" style="margin-top:16px" onsubmit="return confirm('Delete this setting key?')">
    @csrf
    <label class="f">Delete a setting by key</label>
    <input type="text" name="key" required placeholder="setting_key">
    <button class="btn light sm" style="margin-top:10px" type="submit">Delete setting</button>
  </form>
</div>
@endsection
