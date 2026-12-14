@extends('layouts.portal')
@section('title', __('ui.common.nav.settings'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.settings') }}</h1>
<p class="subtitle">{{ __('ui.admin.settings.database_backed_configuration_for_features_sec') }}</p>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    @foreach($settings as $section => $items)
    <a class="btn light sm" href="#set-{{ $section }}">{{ ucwords($section) }}</a>
    @endforeach
    <a class="btn light sm" href="#set-telegram-actions">{{ __('ui.admin.settings.telegram_actions') }}</a>
    <a class="btn light sm" href="#set-add">{{ __('ui.common.actions.add_setting') }}</a>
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
          <option value="1" {{ $s->boolValue() ? 'selected' : '' }}>{{ __('ui.common.status.enabled') }}</option>
          <option value="0" {{ $s->boolValue() ? '' : 'selected' }}>{{ __('ui.common.fields.disabled') }}</option>
        </select>
      @elseif($s->type === 'secret')
        <input type="password" name="settings[{{ $s->key }}]" value="" autocomplete="off"
               placeholder="{{ $s->value ? '•••••••• configured — leave blank to keep' : __('ui.common.status.not_set') }}">
      @elseif($s->type === 'text')
        <textarea name="settings[{{ $s->key }}]" rows="3">{{ $s->value }}</textarea>
      @elseif($s->key === 'mfa_mode')
        <select name="settings[{{ $s->key }}]">
          @foreach(['off' => 'Off', 'optional' => __('ui.admin.settings.optional_only_enrolled_users'), 'staff' => __('ui.admin.settings.required_for_staff_when_enrolled'), 'required_all' => __('ui.admin.settings.required_for_everyone_when_enrolled'), 'strict' => __('ui.admin.settings.strict_everyone_must_enrol')] as $val => $label)
          <option value="{{ $val }}" {{ $s->value === $val ? 'selected' : '' }}>{{ $label }}</option>
          @endforeach
        </select>
      @else
        <input type="text" name="settings[{{ $s->key }}]" value="{{ $s->value }}">
      @endif
    @endforeach
  </div>
  @endforeach
  <button class="btn orange" type="submit">{{ __('ui.common.actions.save_settings') }}</button>
</form>

<div class="card" id="set-telegram-actions">
  <h2 style="margin-top:0">{{ __('ui.admin.settings.telegram_ops_bot') }}</h2>
  <p class="small">{{ __('ui.admin.settings.webhook_url') }} <code>{{ url('/api/telegram/webhook') }}</code>. Set <code>telegram_webhook_secret</code> {{ __('ui.admin.settings.above_then_register_allowed_chats_come_from') }} <code>telegram_admin_chat_ids</code> {{ __('ui.admin.settings.comma_separated_chat_ids_or_the_legacy') }} <code>telegram_chat_id</code>. Passwords/PINs/codes are never sent to Telegram.</p>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <form method="POST" action="{{ route('admin.settings.telegram.test') }}">@csrf<button class="btn light sm">{{ __('ui.admin.settings.send_test_message') }}</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook') }}">@csrf<button class="btn light sm">{{ __('ui.admin.settings.register_webhook') }}</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook.delete') }}" onsubmit="return confirm('{{ __('ui.admin.settings.delete_the_telegram_webhook') }}')">@csrf<button class="btn light sm">{{ __('ui.admin.settings.delete_webhook') }}</button></form>
  </div>
</div>

<div class="card" id="set-add">
  <h2 style="margin-top:0">{{ __('ui.admin.settings.add_a_setting') }}</h2>
  <form method="POST" action="{{ route('admin.settings.update') }}">
    @csrf
    <div class="frow3">
      <div><label class="f">{{ __('ui.admin.settings.key_a_z_0_9') }}</label><input type="text" name="add_key" required></div>
      <div><label class="f">{{ __('ui.admin.settings.section') }}</label><input type="text" name="add_section" value="general" required></div>
      <div><label class="f">Type</label><select name="add_type"><option>string</option><option>text</option><option>bool</option><option>number</option><option>secret</option></select></div>
    </div>
    <label class="f">Value</label><input type="text" name="add_value">
    <button class="btn orange sm" style="margin-top:12px" type="submit">{{ __('ui.common.actions.create_setting') }}</button>
  </form>
  <form method="POST" action="{{ route('admin.settings.delete-key') }}" style="margin-top:16px" onsubmit="return confirm('{{ __('ui.admin.settings.delete_this_setting_key') }}')">
    @csrf
    <label class="f">{{ __('ui.admin.settings.delete_a_setting_by_key') }}</label>
    <input type="text" name="key" required placeholder="setting_key">
    <button class="btn light sm" style="margin-top:10px" type="submit">{{ __('ui.admin.settings.delete_setting') }}</button>
  </form>
</div>
@endsection
