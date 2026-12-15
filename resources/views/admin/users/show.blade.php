@extends('layouts.portal')
@section('title', $account->name . ' · ' . __('fedex.customer_360'))
@section('content')
@php
    $actor = auth()->user();
    $isSelf = $account->id === $actor->id;
    $isSuperTarget = $account->isSuperAdmin();
    $actorIsSuper = $actor->isSuperAdmin();
    $perm = app(\App\Services\PermissionService::class);
    $canEditAccount = !$isSuperTarget || $actorIsSuper;
    $canImpersonate = $perm->can($actor, 'users.impersonate') && !$isSelf && $account->is_active && $canEditAccount;
    $canDelete = $perm->can($actor, 'users.delete') && !$isSelf;
    $methods = $account->mfaMethods();
    $mfaGlobalSuspendedUntil = app(\App\Services\MfaService::class)->globalSuspensionUntil();
    $mfaOverride = $account->mfaEnforcementOverride();
    $stateLabel = $account->is_active ? __('ui.common.status.active') : __('ui.common.status.suspended');
    $tabs = [
        'account' => __('fedex.tab_account_profile'),
        'delivery' => __('fedex.tab_delivery'),
        'incoming' => __('fedex.tab_incoming'),
        'templates' => __('fedex.tab_templates'),
        'claims' => __('fedex.tab_claims_tickets'),
        'payments' => __('fedex.tab_payments'),
        'security' => __('fedex.tab_security'),
        'activity' => __('fedex.tab_activity'),
    ];
    $ticketStatusColor = fn (string $status) => match ($status) {
        'open' => 'red',
        'in_progress' => 'amber',
        'resolved' => 'green',
        default => 'grey',
    };
@endphp

<div class="page-head">
  <div>
    <a class="small" href="{{ route('admin.users.index') }}">← {{ __('ui.common.nav.users_staff') }}</a>
    <h1 class="page" style="margin-top:6px">{{ $account->name }}</h1>
    <p class="subtitle" style="margin-bottom:0">
      {{ $account->email }} ·
      <span class="badge">{{ ucwords(str_replace('_', ' ', $account->role)) }}</span>
      <span class="badge {{ $account->is_active ? 'green' : 'red' }}">{{ $stateLabel }}</span>
      @if($account->phone) · {{ $account->phone }}@endif
    </p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.users.index') }}">{{ __('ui.common.actions.back') }}</a>
    @if($canImpersonate)
      <form method="POST" action="{{ route('admin.users.impersonate', $account) }}" data-confirm="{{ __('ui.admin.users.impersonate_this_user') }}">
        @csrf
        <button class="btn light sm" type="submit">{{ __('ui.common.actions.impersonate') }}</button>
      </form>
    @endif
  </div>
</div>

{{-- Quick stats --}}
<div class="stat-strip" aria-label="{{ __('fedex.quick_stats') }}">
  <a class="stat" href="#panel-incoming" data-tab-link="incoming"><span>{{ __('fedex.stat_own_shipments') }}</span><strong>{{ $stats['shipments'] }}</strong></a>
  <a class="stat" href="#panel-incoming" data-tab-link="incoming"><span>{{ __('fedex.stat_active') }}</span><strong>{{ $stats['active'] }}</strong></a>
  <a class="stat" href="#panel-incoming" data-tab-link="incoming"><span>{{ __('fedex.stat_delivered') }}</span><strong>{{ $stats['delivered'] }}</strong></a>
  <a class="stat" href="#panel-incoming" data-tab-link="incoming"><span>{{ __('fedex.stat_incoming') }}</span><strong>{{ $stats['incoming'] }}</strong></a>
  <a class="stat" href="#panel-claims" data-tab-link="claims"><span>{{ __('fedex.stat_open_claims') }}</span><strong>{{ $stats['claims_open'] }}</strong></a>
  <a class="stat" href="#panel-claims" data-tab-link="claims"><span>{{ __('fedex.stat_open_tickets') }}</span><strong>{{ $stats['tickets_open'] }}</strong></a>
  <a class="stat" href="#panel-payments" data-tab-link="payments"><span>{{ __('fedex.stat_charged') }}</span><strong>${{ number_format($stats['charged'], 2) }}</strong></a>
  <a class="stat" href="#panel-templates" data-tab-link="templates"><span>{{ __('fedex.stat_templates') }}</span><strong>{{ $stats['templates'] }}</strong></a>
</div>

<div class="tabs" data-tabs>
  <div class="tab-list" role="tablist" aria-label="{{ __('fedex.customer_360_tabs') }}">
    @foreach($tabs as $key => $label)
      <button type="button" class="tab-btn" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="false" data-tab-target="{{ $key }}">{{ $label }}</button>
    @endforeach
  </div>

  {{-- ===== Account & profile ===== --}}
  <section class="tab-panel" id="panel-account" role="tabpanel" aria-labelledby="tab-account" data-tab="account">
    @unless($canEditAccount)
      <div class="notice warn">{{ __('fedex.super_admin_guard_note') }}</div>
    @endunless

    <div class="frow" style="align-items:start">
      <div class="card">
        <div class="card-title">
          <h2>{{ __('fedex.edit_account_details') }}</h2>
          <span class="badge grey">{{ $account->role === 'user' ? __('ui.admin.users.account') : __('ui.common.fields.branch') }}</span>
        </div>
        @if($canEditAccount)
        <form method="POST" action="{{ route('admin.users.update', $account) }}">
          @csrf @method('PUT')
          <div class="frow">
            <div>
              <label class="f" for="acct-name">{{ __('fedex.name') }}</label>
              <input id="acct-name" type="text" name="name" value="{{ old('name', $account->name) }}" required maxlength="255">
            </div>
            <div>
              <label class="f" for="acct-phone">{{ __('fedex.phone') }}</label>
              <input id="acct-phone" type="tel" name="phone" value="{{ old('phone', $account->phone) }}" maxlength="30">
            </div>
          </div>
          <div class="frow3">
            <div>
              <label class="f" for="acct-role">{{ __('fedex.role') }}</label>
              <select id="acct-role" name="role">
                @foreach(\App\Models\User::ROLES as $r)
                  @if($r === 'super_admin' && !$actorIsSuper)
                    @continue
                  @endif
                  <option value="{{ $r }}" {{ old('role', $account->role) === $r ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $r)) }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="f" for="acct-branch">{{ __('ui.common.fields.branch') }}</label>
              <input id="acct-branch" type="text" name="branch" value="{{ old('branch', $account->branch) }}" maxlength="100">
            </div>
            <div>
              <label class="f" for="acct-supervisor">{{ __('ui.common.fields.supervisor') }}</label>
              <select id="acct-supervisor" name="supervisor_id">
                <option value="">— {{ __('ui.common.fields.none') }}</option>
                @foreach($supervisors as $sv)
                  <option value="{{ $sv->id }}" {{ (string) old('supervisor_id', $account->supervisor_id) === (string) $sv->id ? 'selected' : '' }}>{{ $sv->name }}</option>
                @endforeach
              </select>
            </div>
          </div>
          <label class="f" for="acct-email">{{ __('fedex.email') }}</label>
          <input id="acct-email" type="email" value="{{ $account->email }}" disabled>
          <p class="field-note">{{ __('fedex.profile_email_note') }}</p>
          <div class="btn-group" style="margin-top:14px">
            <button class="btn orange" type="submit">{{ __('fedex.save_account_details') }}</button>
          </div>
        </form>
        @else
        <p class="small">{{ __('ui.admin.users.account') }}: {{ $account->name }} · {{ $account->email }} · {{ $account->branch ?: '—' }}</p>
        @endif
      </div>

      <div class="card">
        <h2>{{ __('fedex.account_contact') }}</h2>
        <dl class="kv">
          <div><dt>{{ __('fedex.email') }}</dt><dd>{{ $account->email }}</dd></div>
          <div><dt>{{ __('fedex.role') }}</dt><dd><span class="badge">{{ ucwords(str_replace('_', ' ', $account->role)) }}</span></dd></div>
          <div><dt>{{ __('ui.common.fields.branch') }}</dt><dd>{{ $account->branch ?: '—' }}</dd></div>
          <div><dt>{{ __('ui.common.fields.supervisor') }}</dt><dd>{{ $account->supervisor?->name ?? '—' }}</dd></div>
          <div><dt>{{ __('fedex.account_created') }}</dt><dd>{{ $account->created_at?->format('M j, Y') ?? '—' }}</dd></div>
          <div><dt>{{ __('ui.admin.users.last_login') }}</dt><dd>{{ $account->last_login_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
          <div><dt>{{ __('ui.admin.users.preferred_locale') }}</dt><dd>{{ strtoupper((string) $account->preferred_locale) }}</dd></div>
          <div><dt>{{ __('ui.admin.users.passkeys') }}</dt><dd>{{ $passkeys->count() }}</dd></div>
          <div><dt>{{ __('fedex.my_documents') }}</dt><dd>{{ $stats['documents'] }}</dd></div>
        </dl>
      </div>
    </div>

    <div class="card">
      <div class="card-title">
        <h2>{{ __('fedex.account_actions') }}</h2>
        <span class="small">{{ __('fedex.account_actions_hint') }}</span>
      </div>
      <div class="btn-group">
        @if(!$isSelf && !$isSuperTarget)
          <form method="POST" action="{{ route('admin.users.toggle', $account) }}" data-confirm="{{ $account->is_active ? __('ui.common.actions.suspend') . ' ' . $account->email . '?' : __('ui.common.actions.activate') . ' ' . $account->email . '?' }}">
            @csrf
            <button class="btn light sm" type="submit">{{ $account->is_active ? __('ui.common.actions.suspend') : __('ui.common.actions.activate') }}</button>
          </form>
        @endif
        <form method="POST" action="{{ route('admin.users.reset-password', $account) }}" data-confirm="{{ __('ui.admin.users.reset_password') }}">
          @csrf
          <button class="btn light sm" type="submit">{{ __('ui.common.actions.reset_password_2') }}</button>
        </form>
        @if(!$isSelf)
          <form method="POST" action="{{ route('admin.users.force-logout', $account) }}" data-confirm="{{ __('ui.admin.users.revoke_all_sessions') }}">
            @csrf
            <button class="btn light sm" type="submit">{{ __('ui.admin.users.force_logout_everywhere') }}</button>
          </form>
        @endif
        @if($canImpersonate)
          <form method="POST" action="{{ route('admin.users.impersonate', $account) }}" data-confirm="{{ __('ui.admin.users.impersonate_this_user') }}">
            @csrf
            <button class="btn light sm" type="submit">{{ __('ui.common.actions.impersonate') }}</button>
          </form>
        @endif
      </div>
      <p class="small" style="margin-top:10px">{{ __('fedex.password_resets_force_logout_suspension_note') }}</p>
    </div>

    <div class="card">
      <div class="card-title">
        <h2>{{ __('ui.admin.users.staff_details_position_department_pay') }}</h2>
      </div>
      <p class="small" style="margin-top:0">{{ __('fedex.staff_details_hint') }}</p>
      <form method="POST" action="{{ route('admin.users.controls.staff', $account) }}">
        @csrf
        <div class="frow3">
          <div><label class="f" for="staff-position">{{ __('staff.position') }}</label><input id="staff-position" type="text" name="position" value="{{ old('position', $account->position) }}" placeholder="{{ __('ui.admin.users.e_g_courier_dispatcher_supervisor') }}"></div>
          <div><label class="f" for="staff-department">{{ __('ui.common.shared.department') }}</label><input id="staff-department" type="text" name="department" value="{{ old('department', $account->department) }}" placeholder="{{ __('ui.admin.users.e_g_operations') }}"></div>
          <div><label class="f" for="staff-rate">Hourly rate ($)</label><input id="staff-rate" type="number" step="0.01" min="0" name="hourly_rate" value="{{ old('hourly_rate', $account->hourly_rate) }}"></div>
        </div>
        <div class="btn-group" style="margin-top:14px">
          <button class="btn" type="submit">{{ __('ui.common.actions.save_staff_details') }}</button>
        </div>
      </form>
    </div>

    @if($canDelete)
      <div class="card danger-card">
        <h2>{{ __('ui.admin.users.danger_zone_permanently_delete_account') }}</h2>
        <p>{{ __('fedex.customer_360_danger_hint') }} {{ __('ui.admin.users.this_hard_deletes_the_account_revokes_sessions') }}<a href="{{ route('admin.deleted-accounts.index') }}">{{ __('ui.admin.deleted-accounts.deleted_accounts') }}</a>).</p>
        <form method="POST" action="{{ route('admin.users.destroy', $account) }}" data-confirm="{{ __('fedex.customer_360_danger_confirm') }}">
          @csrf @method('DELETE')
          <label class="f" for="confirm-email">{{ __('ui.admin.users.type_the_account_email_to_confirm') }}</label>
          <input id="confirm-email" type="email" name="confirm_email" required placeholder="{{ $account->email }}" autocomplete="off">
          <label class="f" for="delete-reason">{{ __('ui.admin.users.reason_stored_on_the_tombstone') }}</label>
          <input id="delete-reason" type="text" name="reason" placeholder="{{ __('ui.admin.users.e_g_customer_request_2026_12_12') }}">
          <div class="btn-group" style="margin-top:14px">
            <button class="btn danger" type="submit">{{ __('ui.admin.users.permanently_delete_account') }}</button>
          </div>
        </form>
      </div>
    @endif
  </section>

  {{-- ===== Delivery preferences ===== --}}
  <section class="tab-panel" id="panel-delivery" role="tabpanel" aria-labelledby="tab-delivery" data-tab="delivery">
    <div class="card">
      <h2>{{ __('ui.admin.users.delivery_preferences_standing_instructions_vac') }}</h2>
      <p class="small" style="margin-top:0">{{ __('fedex.delivery_manager_hint') }}</p>
      <form method="POST" action="{{ route('admin.users.controls.delivery', $account) }}">
        @csrf
        <label class="f" for="delivery-instructions">{{ __('ui.admin.users.standing_delivery_instructions') }}</label>
        <textarea id="delivery-instructions" name="delivery_instructions" rows="3" maxlength="2000" placeholder="{{ __('ui.admin.users.e_g_leave_at_front_door_sign_remotely') }}">{{ old('delivery_instructions', $account->delivery_instructions) }}</textarea>
        <div class="frow3">
          <div>
            <label class="f" for="vacation-start">{{ __('ui.admin.users.vacation_start') }}</label>
            <input id="vacation-start" type="date" name="vacation_start" value="{{ old('vacation_start', $account->vacation_start?->format('Y-m-d')) }}">
          </div>
          <div>
            <label class="f" for="vacation-end">{{ __('ui.admin.users.vacation_end') }}</label>
            <input id="vacation-end" type="date" name="vacation_end" value="{{ old('vacation_end', $account->vacation_end?->format('Y-m-d')) }}">
          </div>
          <div>
            <label class="f" for="preferred-locale">{{ __('ui.admin.users.preferred_language') }}</label>
            <select id="preferred-locale" name="preferred_locale">
              <option value="en" {{ $account->preferred_locale === 'en' ? 'selected' : '' }}>{{ __('ui.admin.users.english_en') }}</option>
              <option value="es" {{ $account->preferred_locale === 'es' ? 'selected' : '' }}>{{ __('ui.admin.users.espanol_es') }}</option>
            </select>
          </div>
        </div>
        <label class="check-row" for="remote-sign-default">
          <input id="remote-sign-default" type="checkbox" name="remote_sign_default" value="1" {{ $account->remote_sign_default ? 'checked' : '' }}>
          <span>{{ __('ui.admin.users.remote_signature_by_default_for_this_customer') }}</span>
        </label>
        <p class="field-note">{{ __('fedex.delivery_change_signature_help') }}</p>
        <div class="btn-group" style="margin-top:16px">
          <button class="btn orange" type="submit">{{ __('ui.common.actions.save_delivery_preferences') }}</button>
        </div>
      </form>
    </div>
  </section>

  {{-- ===== Incoming shipments ===== --}}
  <section class="tab-panel" id="panel-incoming" role="tabpanel" aria-labelledby="tab-incoming" data-tab="incoming">
    <div class="card flush">
      <div class="card-pad">
        <div class="card-title">
          <h2>{{ __('ui.admin.users.incoming_shipments_for_this_customer') }}</h2>
          <span class="small">{{ __('fedex.incoming_section_hint') }}</span>
        </div>
      </div>
      <div class="table-scroll">
        <table class="tbl">
          <thead>
            <tr>
              <th>{{ __('ui.common.fields.tracking') }}</th>
              <th>{{ __('fedex.from') }}</th>
              <th>{{ __('fedex.service') }}</th>
              <th>{{ __('fedex.status') }}</th>
              <th>{{ __('ui.common.fields.when') }}</th>
              <th class="actions"></th>
            </tr>
          </thead>
          <tbody>
          @forelse($incomingShipments as $s)
            <tr>
              <td><a class="mono" href="{{ route('admin.shipments.show', $s) }}">{{ $s->tracking_number }}</a></td>
              <td>{{ $s->sender_name }}<br><span class="small">{{ trim($s->sender_city . ', ' . $s->sender_state, ', ') }}</span></td>
              <td>{{ $s->service?->name ?? '—' }}</td>
              <td><span class="badge {{ $s->statusColor() }}">{{ $s->statusLabel() }}</span></td>
              <td class="small">{{ $s->created_at->format('Y-m-d H:i') }}</td>
              <td class="actions"><a class="btn sm light" href="{{ route('admin.shipments.show', $s) }}">{{ __('fedex.view') }}</a></td>
            </tr>
          @empty
            <tr><td colspan="6"><div class="empty-state"><p>{{ __('ui.admin.users.no_incoming_shipments') }}</p></div></td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <p class="small">{{ __('ui.admin.users.manage_a_shipment_s_status_delivery_instructio') }}</p>
  </section>

  {{-- ===== Templates ===== --}}
  <section class="tab-panel" id="panel-templates" role="tabpanel" aria-labelledby="tab-templates" data-tab="templates">
    <div class="card flush">
      <div class="card-pad">
        <div class="card-title">
          <h2>{{ __('ui.common.nav.shipment_templates') }}</h2>
          <span class="small">{{ __('fedex.templates_section_hint') }}</span>
        </div>
      </div>
      <div class="table-scroll">
        <table class="tbl">
          <thead>
            <tr>
              <th>{{ __('fedex.name') }}</th>
              <th>{{ __('fedex.route') }}</th>
              <th>{{ __('ui.common.fields.created') }}</th>
              <th class="actions"></th>
            </tr>
          </thead>
          <tbody>
          @forelse($templates as $t)
            <tr>
              <td><b>{{ $t->name }}</b></td>
              <td class="small">{{ ($t->payload['sender_city'] ?? '—') }} → {{ ($t->payload['recipient_city'] ?? '—') }}</td>
              <td class="small">{{ $t->created_at->format('Y-m-d') }}</td>
              <td class="actions">
                <form method="POST" action="{{ route('admin.users.controls.template.delete', [$account, $t]) }}" data-confirm="{{ __('ui.common.shared.delete_this_template') }}">
                  @csrf @method('DELETE')
                  <button class="btn sm light" type="submit">{{ __('ui.common.actions.delete') }}</button>
                </form>
              </td>
            </tr>
          @empty
            <tr><td colspan="4"><div class="empty-state"><p>{{ __('ui.admin.users.no_templates') }}</p></div></td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <h2>{{ __('ui.common.actions.add_template') }}</h2>
      <p class="small" style="margin-top:0">{{ __('fedex.template_source_hint') }}</p>
      <form method="POST" action="{{ route('admin.users.controls.template.store', $account) }}">
        @csrf
        <div class="frow">
          <div>
            <label class="f" for="tpl-name">{{ __('ui.admin.users.new_template_name') }}</label>
            <input id="tpl-name" type="text" name="name" required maxlength="120" placeholder="e.g. Weekly return">
          </div>
          <div>
            <label class="f" for="tpl-tracking">{{ __('ui.admin.users.copy_from_tracking_number') }}</label>
            <input id="tpl-tracking" type="text" name="tracking_number" required maxlength="40" placeholder="281397569145" inputmode="numeric">
          </div>
        </div>
        <div class="btn-group" style="margin-top:14px">
          <button class="btn" type="submit">{{ __('ui.common.actions.add_template') }}</button>
        </div>
      </form>
    </div>
  </section>

  {{-- ===== Claims & tickets ===== --}}
  <section class="tab-panel" id="panel-claims" role="tabpanel" aria-labelledby="tab-claims" data-tab="claims">
    <p class="small" style="margin-top:0">{{ __('fedex.claims_tickets_hint') }}</p>
    <div class="frow" style="align-items:start">
      <div class="card flush">
        <div class="card-pad">
          <div class="card-title">
            <h2>{{ __('ui.admin.users.claims_by_this_customer') }}</h2>
            <span class="badge">{{ count($userClaims) }}</span>
          </div>
        </div>
        <div class="table-scroll">
          <table class="tbl">
            <thead>
              <tr>
                <th>{{ __('fedex.claim') }}</th>
                <th>{{ __('fedex.type') }}</th>
                <th>{{ __('fedex.amount') }}</th>
                <th>{{ __('fedex.status') }}</th>
                <th class="actions"></th>
              </tr>
            </thead>
            <tbody>
            @forelse($userClaims as $c)
              <tr>
                <td><a href="{{ route('admin.claims.show', $c) }}"><b>CL-{{ $c->id }}</b></a><br><span class="small">{{ \Illuminate\Support\Str::limit($c->subject, 48) }}</span></td>
                <td class="small">{{ \App\Models\Claim::TYPES[$c->type] ?? ucfirst($c->type) }}</td>
                <td>{{ $c->amount ? '$' . number_format((float) $c->amount, 2) : '—' }}</td>
                <td><span class="badge {{ $c->statusColor() }}">{{ $c->statusLabel() }}</span></td>
                <td class="actions"><a class="btn sm light" href="{{ route('admin.claims.show', $c) }}">{{ __('fedex.review') }}</a></td>
              </tr>
            @empty
              <tr><td colspan="5"><div class="empty-state"><p>{{ __('ui.admin.users.no_claims') }}</p></div></td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
      </div>

      <div class="card flush">
        <div class="card-pad">
          <div class="card-title">
            <h2>{{ __('ui.common.nav.support_tickets') }}</h2>
            <span class="badge">{{ count($userTickets) }}</span>
          </div>
        </div>
        <div class="table-scroll">
          <table class="tbl">
            <thead>
              <tr>
                <th>#</th>
                <th>{{ __('fedex.subject') }}</th>
                <th>{{ __('fedex.status') }}</th>
                <th>{{ __('fedex.priority') }}</th>
                <th class="actions"></th>
              </tr>
            </thead>
            <tbody>
            @forelse($userTickets as $t)
              <tr>
                <td><a href="{{ route('admin.tickets.show', $t) }}"><b>#{{ $t->id }}</b></a></td>
                <td>{{ \Illuminate\Support\Str::limit($t->subject, 48) }}<br><span class="small">{{ $t->created_at->format('M j, Y') }}</span></td>
                <td><span class="badge {{ $ticketStatusColor((string) $t->status) }}">{{ ucwords(str_replace('_', ' ', (string) $t->status)) }}</span></td>
                <td class="small">{{ ucfirst((string) ($t->priority ?: 'normal')) }}</td>
                <td class="actions"><a class="btn sm light" href="{{ route('admin.tickets.show', $t) }}">{{ __('fedex.review') }}</a></td>
              </tr>
            @empty
              <tr><td colspan="5"><div class="empty-state"><p>{{ __('fedex.no_tickets') }}</p></div></td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

  {{-- ===== Payments ===== --}}
  <section class="tab-panel" id="panel-payments" role="tabpanel" aria-labelledby="tab-payments" data-tab="payments">
    <div class="card flush">
      <div class="card-pad">
        <div class="card-title">
          <h2>{{ __('fedex.payments_section_title') }}</h2>
          <span class="small">{{ __('fedex.payments_section_hint') }}</span>
        </div>
      </div>
      <div class="table-scroll">
        <table class="tbl">
          <thead>
            <tr>
              <th>#</th>
              <th>{{ __('fedex.shipment') }}</th>
              <th>{{ __('fedex.amount') }}</th>
              <th>{{ __('fedex.card') }}</th>
              <th>{{ __('fedex.status') }}</th>
              <th>{{ __('ui.common.fields.when') }}</th>
              <th class="actions"></th>
            </tr>
          </thead>
          <tbody>
          @forelse($userPayments as $p)
            <tr>
              <td><b>#{{ $p->id }}</b></td>
              <td>
                @if($p->shipment)
                  <a class="mono" href="{{ route('admin.shipments.show', $p->shipment) }}">{{ $p->shipment->tracking_number }}</a>
                @else
                  <span class="muted">—</span>
                @endif
              </td>
              <td><b>${{ number_format((float) $p->amount, 2) }}</b> <span class="small">{{ $p->currency }}</span></td>
              <td class="small">{{ $p->brand ?: __('fedex.card') }} @if($p->last4) ****{{ $p->last4 }} @endif</td>
              <td><span class="badge {{ $p->statusColor() }}">{{ ucwords(str_replace('_', ' ', (string) $p->status)) }}</span></td>
              <td class="small">{{ $p->created_at->format('M j, Y') }}</td>
              <td class="actions"><a class="btn sm light" href="{{ route('admin.payments.show', $p) }}">{{ __('fedex.view') }}</a></td>
            </tr>
          @empty
            <tr><td colspan="7"><div class="empty-state"><p>{{ __('fedex.no_payments') }}</p></div></td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </section>

  {{-- ===== Sign-in security ===== --}}
  <section class="tab-panel" id="panel-security" role="tabpanel" aria-labelledby="tab-security" data-tab="security">
    <div class="card">
      <div class="card-title">
        <h2>{{ __('ui.admin.users.sign_in_security_admin_managed') }}</h2>
        <span class="small">{{ __('fedex.security_section_hint') }}</span>
      </div>
      <dl class="kv">
        <div><dt>{{ __('ui.admin.users.mfa_methods') }}</dt><dd>@forelse($methods as $m)<span class="badge green">{{ ucfirst($m) }}</span> @empty<span class="muted">{{ __('fedex.none') }}</span>@endforelse</dd></div>
        <div><dt>{{ __('ui.common.status.mfa_lockout') }}</dt><dd>{{ $account->isMfaLocked() ? __('ui.common.status.locked_until') . ' ' . $account->mfa_locked_until->format('Y-m-d H:i') : __('ui.common.status.not_locked') }} <span class="small">({{ __('fedex.failed_attempts_count', ['count' => $account->mfa_failed_attempts ?? 0]) }})</span></dd></div>
        <div><dt>{{ __('ui.admin.users.passkeys') }}</dt><dd>{{ __('fedex.passkeys_registered', ['count' => $passkeys->count()]) }}</dd></div>
        <div><dt>{{ __('ui.common.shared.authenticator_app') }}</dt><dd>{{ $account->two_factor_secret ? __('ui.common.status.enrolled') : __('ui.common.status.not_enrolled') }}</dd></div>
        <div><dt>{{ __('ui.common.shared.pin') }}</dt><dd>{{ $account->pin_hash ? __('fedex.pin_set') : __('ui.common.status.not_set') }}</dd></div>
        <div><dt>MFA enforcement (admin override)</dt><dd>
          @if($mfaGlobalSuspendedUntil)<span class="badge red">Globally suspended until {{ $mfaGlobalSuspendedUntil->format('Y-m-d H:i') }}</span>
          @elseif($account->isMfaSuspended())<span class="badge amber">Suspended until {{ $account->mfa_suspended_until->format('Y-m-d H:i') }}</span>
          @elseif($mfaOverride === 'required')<span class="badge green">Always required</span>
          @elseif($mfaOverride === 'exempt')<span class="badge grey">Exempt — never challenged</span>
          @else<span class="muted">Follows global policy</span>@endif
        </dd></div>
      </dl>
      <div class="btn-group" style="margin-top:14px">
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}">
          @csrf<input type="hidden" name="action" value="clear_lock">
          <button class="btn light sm" type="submit">{{ __('ui.admin.users.clear_mfa_lockout') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" data-confirm="Remove authenticator app for this user?">
          @csrf<input type="hidden" name="action" value="remove_totp">
          <button class="btn light sm" type="submit">{{ __('ui.admin.users.remove_authenticator_app') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" data-confirm="Remove all passkeys for this user?">
          @csrf<input type="hidden" name="action" value="remove_passkeys">
          <button class="btn light sm" type="submit">{{ __('ui.admin.users.remove_all_passkeys') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}" data-confirm="{{ __('ui.admin.users.remove_pin_for_this_user') }}">
          @csrf<input type="hidden" name="action" value="remove_pin">
          <button class="btn light sm" type="submit">{{ __('ui.common.shared.remove_pin') }}</button>
        </form>
        @if(!in_array('email', $methods, true))
          <form method="POST" action="{{ route('admin.users.controls.security', $account) }}">
            @csrf<input type="hidden" name="action" value="enable_email_otp">
            <button class="btn light sm" type="submit">{{ __('ui.common.actions.enable_email_otp_method') }}</button>
          </form>
        @endif
        <form method="POST" action="{{ route('admin.users.controls.security', $account) }}">
          @csrf<input type="hidden" name="action" value="remove_email_otp">
          <button class="btn light sm" type="submit">{{ __('ui.common.actions.disable_email_otp_method') }}</button>
        </form>
      </div>

      @if($canEditAccount)
      <hr style="margin:20px 0">
      <h3 style="color:var(--purple-dark);margin-top:0">{{ $account->pin_hash ? 'Change sign-in PIN' : 'Set sign-in PIN' }}</h3>
      <p class="small" style="margin-top:0">Set a 4–6 digit PIN this user can enter at the verification gate instead of (or in addition to) an email code. The PIN is stored hashed and is never shown again — hand it over in person or by phone, never by email or chat.</p>
      <form method="POST" action="{{ route('admin.users.controls.pin', $account) }}">
        @csrf
        <div class="frow">
          <div><label class="f" for="admin-new-pin">New PIN (4–6 digits)</label><input id="admin-new-pin" type="password" name="new_pin" inputmode="numeric" maxlength="6" required autocomplete="off"></div>
          <div><label class="f" for="admin-new-pin-confirm">Confirm PIN</label><input id="admin-new-pin-confirm" type="password" name="new_pin_confirmation" inputmode="numeric" maxlength="6" required autocomplete="off"></div>
        </div>
        <div class="btn-group" style="margin-top:12px">
          <button class="btn sm" type="submit">{{ $account->pin_hash ? 'Change PIN' : 'Set PIN' }}</button>
        </div>
      </form>

      <hr style="margin:20px 0">
      <h3 style="color:var(--purple-dark);margin-top:0">MFA enforcement for this user</h3>
      <p class="small" style="margin-top:0">“Follow global policy” uses the Admin → Settings <code>mfa_mode</code>. “Always require” challenges this user at every sign-in even if no method is enrolled yet (an email code is always available at the gate). “Exempt” never challenges this user. A temporary suspension skips verification for the chosen number of hours, then resumes automatically.</p>
      <form method="POST" action="{{ route('admin.users.controls.mfa-override', $account) }}">
        @csrf
        <div class="frow">
          <div>
            <label class="f" for="mfa-enforcement">Enforcement</label>
            <select id="mfa-enforcement" name="mfa_enforcement">
              <option value="inherit" {{ !$mfaOverride ? 'selected' : '' }}>Follow global policy</option>
              <option value="required" {{ $mfaOverride === 'required' ? 'selected' : '' }}>Always require two-step verification</option>
              <option value="exempt" {{ $mfaOverride === 'exempt' ? 'selected' : '' }}>Exempt — never require</option>
            </select>
          </div>
          <div>
            <label class="f" for="mfa-suspend-hours">Temporarily suspend for (hours, 0 = none)</label>
            <input id="mfa-suspend-hours" type="number" name="suspend_hours" min="0" max="8760" value="0">
          </div>
        </div>
        <div class="btn-group" style="margin-top:12px">
          <button class="btn sm" type="submit">Apply MFA enforcement</button>
        </div>
      </form>
      @if($account->isMfaSuspended())
      <form method="POST" action="{{ route('admin.users.controls.mfa-resume', $account) }}" style="margin-top:10px">
        @csrf
        <button class="btn light sm" type="submit">End suspension now (suspended until {{ $account->mfa_suspended_until->format('Y-m-d H:i') }})</button>
      </form>
      @endif
      @endif
    </div>
  </section>

  {{-- ===== Activity & audit ===== --}}
  <section class="tab-panel" id="panel-activity" role="tabpanel" aria-labelledby="tab-activity" data-tab="activity">
    <div class="card flush">
      <div class="card-pad">
        <div class="card-title">
          <h2>{{ __('fedex.sign_in_activity') }}</h2>
          <span class="small">{{ __('fedex.customer_360_logins_scope') }}</span>
        </div>
      </div>
      <div class="table-scroll">
        <table class="tbl">
          <thead>
            <tr>
              <th>{{ __('ui.common.fields.when') }}</th>
              <th>{{ __('ui.common.fields.device') }}</th>
              <th>{{ __('ui.common.fields.browser') }}</th>
              <th>{{ __('ui.common.fields.platform') }}</th>
              <th>IP</th>
              <th>{{ __('ui.common.status.new') }}</th>
            </tr>
          </thead>
          <tbody>
          @forelse($activities as $a)
            <tr>
              <td class="small">{{ $a->created_at->format('Y-m-d H:i') }}</td>
              <td>{{ $a->device ?: '—' }}</td>
              <td>{{ $a->browser ?: '—' }}</td>
              <td>{{ $a->platform ?: '—' }}</td>
              <td class="mono small">{{ $a->ip ?: '—' }}</td>
              <td>@if($a->is_new_device)<span class="badge blue">{{ __('ui.common.status.new') }}</span>@else<span class="muted">—</span>@endif</td>
            </tr>
          @empty
            <tr><td colspan="6"><div class="empty-state"><p>{{ __('ui.admin.users.no_sign_in_activity') }}</p></div></td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <div class="card flush">
      <div class="card-pad">
        <div class="card-title">
          <h2>{{ __('fedex.audit_trail') }}</h2>
          <span class="small">{{ __('fedex.customer_360_audit_scope') }}</span>
        </div>
      </div>
      <div class="table-scroll">
        <table class="tbl">
          <thead>
            <tr>
              <th>{{ __('ui.common.fields.when') }}</th>
              <th>{{ __('ui.admin.audit.actor') }}</th>
              <th>Action</th>
              <th>{{ __('ui.common.fields.details_2') }}</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody>
          @forelse($audit as $log)
            <tr>
              <td class="small">{{ $log->created_at->format('Y-m-d H:i') }}</td>
              <td>{{ $log->user?->name ?? __('ui.common.status.system') }} <span class="short small">({{ $log->actor_role ?: '—' }})</span></td>
              <td><code class="small">{{ $log->action }}</code></td>
              <td class="small">{{ \Illuminate\Support\Str::limit((string) $log->details, 120) ?: '—' }}</td>
              <td class="mono small">{{ $log->ip ?: '—' }}</td>
            </tr>
          @empty
            <tr><td colspan="5"><div class="empty-state"><p>{{ __('ui.admin.users.no_audit_entries') }}</p></div></td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </section>
</div>
@endsection
