@extends('layouts.portal')
@section('title', __('ui.common.nav.address_book'))
@section('content')
<h1 class="page">{{ __('ui.common.nav.address_book') }}</h1>
<p class="subtitle">{{ __('ui.user.addresses.save_sender_recipient_addresses_once_pick_them') }}</p>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.common.actions.add_address') }}</h2>
    <form method="POST" action="{{ route('user.addresses.store') }}">
        @csrf
        <div class="frow3">
            <div><label class="f">{{ __('ui.common.fields.label') }}</label><input type="text" name="label" required placeholder="{{ __('ui.user.addresses.home_office_maria') }}"></div>
            <div><label class="f">{{ __('ui.user.addresses.use_as') }}</label><select name="kind"><option value="both">{{ __('ui.common.fields.both') }}</option><option value="sender">Sender</option><option value="recipient">Recipient</option></select></div>
            <div><label class="f">{{ __('ui.common.fields.company') }}</label><input type="text" name="company"></div>
        </div>
        <div class="frow3">
            <div><label class="f">{{ __('ui.common.fields.contact_name') }}</label><input type="text" name="contact_name" required></div>
            <div><label class="f">Email</label><input type="email" name="email"></div>
            <div><label class="f">{{ __('ui.common.fields.phone') }}</label><input type="text" name="phone"></div>
        </div>
        <label class="f">{{ __('ui.common.fields.address_line_1') }}</label><input type="text" name="address_line1" data-address-suggest="{{ route('portal.addresses.suggest') }}" data-group="book" data-field-key="address">
        <label class="f">{{ __('ui.common.fields.address_line_2') }}</label><input type="text" name="address_line2">
        <div class="frow3">
            <div><label class="f">{{ __('ui.common.fields.city_2') }}</label><input type="text" name="city" data-address-suggest="{{ route('portal.addresses.suggest') }}" data-group="book" data-field-key="city"></div>
            <div><label class="f">{{ __('ui.common.fields.state') }}</label><input type="text" name="state"></div>
            <div><label class="f">{{ __('ui.common.fields.postal') }}</label><input type="text" name="postal" data-address-suggest="{{ route('portal.addresses.suggest') }}" data-group="book" data-field-key="postal"></div>
        </div>
        <div class="frow">
            <div><label class="f">{{ __('ui.common.shared.country_2_letter') }}</label><input type="text" name="country" value="US" maxlength="2"></div>
            <div><label class="f"><input type="checkbox" name="is_default" value="1"> {{ __('ui.user.addresses.default_address') }}</label></div>
        </div>
        <button class="btn orange" style="margin-top:12px">{{ __('ui.common.actions.save_address') }}</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">{{ __('ui.user.addresses.import_export') }}</h2>
    <form method="POST" action="{{ route('user.addresses.import') }}" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
        @csrf
        <div><label class="f">{{ __('ui.user.addresses.csv_file_label_kind_company_contact_name_email') }}</label><input type="file" name="file" accept=".csv,.txt" required></div>
        <button class="btn">{{ __('ui.user.addresses.import_csv') }}</button>
    </form>
    <p style="margin-top:10px"><a class="btn light sm" href="{{ route('user.addresses.export') }}">{{ __('ui.user.addresses.export_address_book_csv') }}</a></p>
</div>

<div class="grid">
    @forelse($addresses as $a)
    <div class="card" style="margin:0">
        <b>{{ $a->label }}</b> <span class="badge">{{ $a->kind }}</span>@if($a->is_default) <span class="badge green">{{ __('ui.common.fields.default') }}</span> @endif
        @if($a->validation_status === 'verified') <span class="badge green">Address verified</span> @elseif($a->validation_status === 'unverified') <span class="badge red">Not verified</span> @elseif($a->validation_status === 'unavailable') <span class="badge grey">Check unavailable</span> @endif
        <p style="margin:8px 0">{{ $a->summary() }}<br><span class="small">{{ $a->email }} {{ $a->phone }}</span></p>
        <form method="POST" action="{{ route('user.addresses.destroy', $a) }}" onsubmit="return confirm('{{ __('ui.user.addresses.delete_this_address') }}')">@csrf @method('DELETE')<button class="btn sm light">{{ __('ui.common.actions.delete') }}</button></form>
    </div>
    @empty<p>{{ __('ui.user.addresses.no_saved_addresses_yet') }}</p>@endforelse
</div>
<div class="pager">{{ $addresses->links() }}</div>

<div class="claim-help-wrap">
  @includeIf('partials.support-help', ['context' => 'address_book'])
</div>
<script src="/portal-assets/address-autocomplete.js?v=20261215b" defer></script>
@endsection
