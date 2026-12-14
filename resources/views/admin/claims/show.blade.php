@extends('layouts.portal')
@section('title', 'Claim CL-' . $claim->id)
@push('styles')
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endpush
@section('content')
<div class="claim-wrap claim-wrap-portal">
  <div class="page-head">
    <div>
      <a class="small" href="{{ route('admin.claims.index') }}">← {{ __('fedex.all_claims') }}</a>
      <h1 class="page" style="margin-top:6px">CL-{{ $claim->id }}: {{ $claim->subject }}</h1>
      <p class="subtitle" style="margin-bottom:0">
        <span class="badge {{ $claim->statusColor() }}">{{ $claim->status === 'appealed' ? 'Appeal received' : $claim->statusLabel() }}</span> ·
        {{ $claim->typeLabel() }} ·
        {{ __('fedex.filed') }} {{ $claim->created_at->format('M j, Y g:i A') }}
        @if($claim->amount) · {{ __('fedex.amount') }} ${{ number_format((float) $claim->amount, 2) }} @endif
      </p>
    </div>
    <div class="actions">
      @if($claim->tracking_number)
        <a class="btn light" target="_blank" rel="noopener" href="/portal/track?number={{ rawurlencode($claim->tracking_number) }}">{{ __('fedex.track_package') }}</a>
      @endif
      @if($claim->shipment)
        <a class="btn light" href="{{ route('admin.shipments.show', $claim->shipment) }}">{{ __('fedex.view_shipment') }}</a>
      @endif
      <a class="btn light" href="{{ route('admin.claims.index') }}#claim-settings">Claim settings</a>
    </div>
  </div>

  <div class="claim-promise claim-promise-inline" role="note">
    <span class="claim-promise-dot" aria-hidden="true"></span>
    <div>
      <b>Customer promise: We reply within {{ $responseHours }} hours.</b>
      <span>Shown on every customer claim page. The payment note and status note are editable under <a href="{{ route('admin.claims.index') }}#claim-settings">Claim settings</a>.</span>
    </div>
  </div>

  @include('partials.progress-timeline', [
      'steps' => $claim->timeline(),
      'title' => __('claims.timeline.title') . ' (customer view)',
      'legend' => __('claims.timeline.legend'),
  ])

  <div class="claim-grid">
    <div class="claim-main">
      <div class="card">
        <h2 class="section-title" style="margin-top:0">{{ __('fedex.claim_details') }}</h2>
        <dl class="kv">
          <div><dt>{{ __('fedex.customer') }}</dt><dd>@if($claim->user)<a href="{{ route('admin.users.show', $claim->user) }}">{{ $claim->user->name }}</a> · {{ $claim->user->email }}@else<span class="badge grey">{{ __('fedex.guest') }}</span>@endif</dd></div>
          <div><dt>{{ __('fedex.tracking') }}</dt><dd>{{ $claim->tracking_number ?: '—' }}</dd></div>
          @if($claim->shipment?->service)<div><dt>{{ __('fedex.service') }}</dt><dd>{{ $claim->shipment->service->name }}</dd></div>@endif
          <div><dt>{{ __('fedex.type') }}</dt><dd>{{ $claim->typeLabel() }}</dd></div>
          <div><dt>{{ __('fedex.amount') }}</dt><dd>{{ $claim->amount ? '$'.number_format((float) $claim->amount, 2) : '—' }}</dd></div>
          @if($claim->decided_at)<div><dt>{{ __('fedex.decided') }}</dt><dd>{{ $claim->decided_at->format('M j, Y g:i A') }}</dd></div>@endif
          @if($claim->paid_at)<div><dt>Payment sent</dt><dd>{{ $claim->paid_at->format('M j, Y g:i A') }}@if($claim->payment_reference) · Reference: <span class="mono">{{ $claim->payment_reference }}</span>@endif</dd></div>@endif
          @if($claim->appealed_at)<div><dt>Appeal received</dt><dd>{{ $claim->appealed_at->format('M j, Y g:i A') }} (from: {{ $claim->appealed_from_status ?: '—' }})</dd></div>@endif
          @if($claim->appeal_resolved_at)<div><dt>Appeal reviewed</dt><dd>{{ $claim->appeal_resolved_at->format('M j, Y g:i A') }}</dd></div>@endif
        </dl>
        <h3 class="section-title">{{ __('fedex.description') }}</h3>
        <p style="white-space:pre-wrap;margin:0">{{ $claim->description }}</p>
        @if($claim->admin_notes)
          <div class="notice" style="margin-top:16px;background:#f7f7fa;border-color:#dfe0e8"><b>Internal notes (staff only)</b><br>{!! nl2br(e($claim->admin_notes)) !!}</div>
        @endif

        @include('partials.claim-attachments', ['claim' => $claim, 'isStaff' => true, 'canManage' => false])

        <form method="POST" action="{{ route('admin.claims.attachments.store', $claim) }}" enctype="multipart/form-data" class="evidence-upload-form">
          @csrf
          <h3 class="section-title">Add evidence for the customer</h3>
          <p class="small upload-hint">Upload photos, invoices or receipts. The customer can see and download anything you add here.</p>
          @include('partials.evidence-fields', ['idPrefix' => 'admin-claim-upload', 'withKind' => true])
          <button class="btn light" type="submit">Upload evidence</button>
        </form>
      </div>

      <div class="card">
        <div class="card-title">
          <h2 style="margin:0">{{ __('fedex.conversation') }}</h2>
          <span class="badge grey">{{ $claim->messages->count() }} {{ __('fedex.messages') }}</span>
        </div>
        @include('partials.claim-thread', ['claim' => $claim, 'isStaff' => true])

        <form method="POST" action="{{ route('admin.claims.reply', $claim) }}" enctype="multipart/form-data" class="claim-reply-form">
          @csrf
          <label class="f" for="admin-claim-reply">{{ __('fedex.reply_to_customer') }}</label>
          <textarea id="admin-claim-reply" name="body" rows="4" required></textarea>
          @error('body')<div class="form-error">{{ $message }}</div>@enderror
          <p class="small upload-hint">Optional: attach photos or documents to your reply. They appear in the customer’s evidence list.</p>
          @include('partials.evidence-fields', ['idPrefix' => 'admin-claim-reply', 'withKind' => true])
          <div class="claim-actions">
            <button class="btn orange" type="submit">{{ __('fedex.send_reply') }}</button>
          </div>
        </form>
      </div>
    </div>

    <aside class="claim-aside">
      <div class="card">
        <h2 class="section-title" style="margin-top:0">{{ __('fedex.decision') }}</h2>
        <form method="POST" action="{{ route('admin.claims.update', $claim) }}">
          @csrf @method('PUT')
          <div class="frow">
            <div>
              <label class="f" for="claim-decision-status">{{ __('fedex.status') }}</label>
              <select id="claim-decision-status" name="status">
                @foreach(\App\Models\Claim::STATUSES as $st)
                  <option value="{{ $st }}" {{ $claim->status === $st ? 'selected' : '' }}>{{ $st === 'appealed' ? 'Appeal received' : ucwords(str_replace('_', ' ', $st)) }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="f" for="claim-decision-amount">{{ __('fedex.approved_amount') }}</label>
              <input id="claim-decision-amount" type="number" step="0.01" min="0" name="amount" value="{{ $claim->amount }}">
            </div>
          </div>
          <label class="f" for="claim-resolution">{{ __('fedex.resolution_customer') }}</label>
          <textarea id="claim-resolution" name="resolution" rows="3">{{ $claim->resolution }}</textarea>
          <div class="frow">
            <div>
              <label class="f" for="claim-paid-at">Payment sent date</label>
              <input id="claim-paid-at" type="datetime-local" name="paid_at" value="{{ $claim->paid_at?->format('Y-m-d\TH:i') }}">
            </div>
            <div>
              <label class="f" for="claim-payment-reference">Payment reference</label>
              <input id="claim-payment-reference" type="text" name="payment_reference" value="{{ $claim->payment_reference }}" placeholder="Check no., transfer ID…">
            </div>
          </div>
          @if($claim->appealed_at)
            <label class="f" style="display:flex;gap:8px;align-items:center;margin-top:10px">
              <input type="checkbox" name="appeal_resolved" value="1" {{ $claim->appeal_resolved_at ? 'checked' : '' }}>
              Appeal reviewed / resolved
            </label>
          @endif
          <label class="f" for="claim-notes">{{ __('fedex.internal_notes') }}</label>
          <textarea id="claim-notes" name="admin_notes" rows="3">{{ $claim->admin_notes }}</textarea>
          <div class="btn-group" style="margin-top:14px">
            <button class="btn orange" type="submit">{{ __('fedex.save_decision') }}</button>
          </div>
        </form>
        <hr>
        <h3 class="section-title" style="margin-top:0">{{ __('fedex.quick_actions') }}</h3>
        <div class="btn-group">
          <form method="POST" action="{{ route('admin.claims.update', $claim) }}" data-confirm="Approve claim CL-{{ $claim->id }}?">
            @csrf @method('PUT')
            <input type="hidden" name="status" value="approved">
            <button class="btn green sm" type="submit">{{ __('fedex.approve') }}</button>
          </form>
          <form method="POST" action="{{ route('admin.claims.update', $claim) }}" data-confirm="Reject claim CL-{{ $claim->id }}?">
            @csrf @method('PUT')
            <input type="hidden" name="status" value="rejected">
            <button class="btn danger sm" type="submit">{{ __('fedex.reject') }}</button>
          </form>
          <form method="POST" action="{{ route('admin.claims.update', $claim) }}" data-confirm="Mark claim CL-{{ $claim->id }} as paid and sent?">
            @csrf @method('PUT')
            <input type="hidden" name="status" value="paid">
            <button class="btn sm" type="submit">{{ __('fedex.mark_paid') }}</button>
          </form>
          @if($claim->appealed_at && ! $claim->appeal_resolved_at)
            <form method="POST" action="{{ route('admin.claims.appeal.resolve', $claim) }}" data-confirm="Mark the appeal on CL-{{ $claim->id }} as reviewed?">
              @csrf
              <button class="btn amber sm" type="submit">Mark appeal resolved</button>
            </form>
          @endif
        </div>
      </div>

      <div class="card">
        <h2 class="section-title" style="margin-top:0">Add internal note</h2>
        <p class="small" style="margin-top:0">Staff only. The customer never sees this.</p>
        <form method="POST" action="{{ route('admin.claims.notes.store', $claim) }}">
          @csrf
          <label class="f" for="claim-note" style="position:absolute;left:-9999px">Internal note</label>
          <textarea id="claim-note" name="note" rows="3" required placeholder="e.g. Called the customer; photos match the damage report."></textarea>
          <div class="claim-actions">
            <button class="btn light" type="submit">Add note</button>
          </div>
        </form>
      </div>

      <div class="card claim-small-card">
        <h2 class="section-title" style="margin-top:0">What the customer sees</h2>
        <p class="small" style="margin-top:0"><b>How payment works:</b> {{ $paymentNote }}</p>
        <p class="small" style="margin:0 0 10px"><b>Status note:</b> {{ $statusMessage }}</p>
        <a class="btn light sm" href="{{ route('admin.claims.index') }}#claim-settings">Edit claim wording</a>
      </div>
    </aside>
  </div>
</div>
@endsection
