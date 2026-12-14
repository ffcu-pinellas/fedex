@extends('layouts.portal')
@section('title', __('staff.ledger'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('staff.ledger') }}</h1>
    <p class="subtitle">{{ __('staff.ledger_subtitle') }}</p>
  </div>
</div>
@include('admin.staff._nav')

<div class="card">
  <div class="card-title"><h2>{{ __('staff.add_ledger_entry') }}</h2></div>
  <form method="POST" action="{{ route('admin.staff.ledger.store') }}">
    @csrf
    <div class="frow3">
      <div>
        <label class="f" for="ledger-user">{{ __('staff.staff_user') }} *</label>
        <select id="ledger-user" name="user_id" required>
          <option value="">{{ __('staff.select_user') }}</option>
          @foreach($staff as $member)
            <option value="{{ $member->id }}" {{ (int) old('user_id', $userId) === (int) $member->id ? 'selected' : '' }}>{{ $member->name }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="f" for="ledger-type">{{ __('staff.table_type') }} *</label>
        <select id="ledger-type" name="type" required>
          @foreach(['debt' => __('staff.type_debt'), 'bonus' => __('staff.type_bonus'), 'reimbursement' => __('staff.type_reimbursement'), 'adjustment' => __('staff.type_adjustment')] as $value => $label)
            <option value="{{ $value }}">{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="f" for="ledger-amount">{{ __('staff.amount') }} *</label>
        <input id="ledger-amount" type="number" step="0.01" min="0.01" name="amount" required>
      </div>
    </div>
    <div class="frow3">
      <div>
        <label class="f" for="ledger-date">{{ __('staff.entry_date') }}</label>
        <input id="ledger-date" type="date" name="entry_date" value="{{ now()->toDateString() }}">
      </div>
      <div style="grid-column:span 2">
        <label class="f" for="ledger-description">{{ __('staff.description') }} *</label>
        <input id="ledger-description" type="text" name="description" required maxlength="1000">
      </div>
    </div>
    <div style="margin-top:12px"><button class="btn orange" type="submit">{{ __('staff.add_entry') }}</button></div>
  </form>
</div>

<div class="card">
  <div class="card-title"><h2>{{ __('staff.entries') }}</h2><span class="badge">{{ $entries->total() }}</span></div>
  <form method="GET" action="{{ route('admin.staff.ledger') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:16px">
    <div>
      <label class="f" for="filter-user">{{ __('staff.staff_user') }}</label>
      <select id="filter-user" name="user">
        <option value="">{{ __('staff.all') }}</option>
        @foreach($staff as $member)
          <option value="{{ $member->id }}" {{ (int) $userId === (int) $member->id ? 'selected' : '' }}>{{ $member->name }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label class="f" for="filter-type">{{ __('staff.table_type') }}</label>
      <select id="filter-type" name="type">
        <option value="">{{ __('staff.all') }}</option>
        @foreach(\App\Models\StaffLedgerEntry::TYPES as $entryType)
          <option value="{{ $entryType }}" {{ $type === $entryType ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $entryType)) }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label class="f" for="filter-status">{{ __('staff.table_status') }}</label>
      <select id="filter-status" name="status">
        <option value="">{{ __('staff.all') }}</option>
        @foreach(\App\Models\StaffLedgerEntry::STATUSES as $entryStatus)
          <option value="{{ $entryStatus }}" {{ $status === $entryStatus ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $entryStatus)) }}</option>
        @endforeach
      </select>
    </div>
    <button class="btn" type="submit">{{ __('staff.filter') }}</button>
    <a class="btn light" href="{{ route('admin.staff.ledger') }}">{{ __('staff.reset') }}</a>
  </form>

  <div class="table-scroll">
    <table class="tbl">
      <thead>
        <tr>
          <th>{{ __('staff.table_date') }}</th>
          <th>{{ __('staff.table_name') }}</th>
          <th>{{ __('staff.table_type') }}</th>
          <th>{{ __('staff.table_amount') }}</th>
          <th>{{ __('staff.table_paid') }}</th>
          <th>{{ __('staff.table_status') }}</th>
          <th>{{ __('staff.details') }}</th>
          <th>{{ __('staff.table_actions') }}</th>
        </tr>
      </thead>
      <tbody>
      @forelse($entries as $entry)
        <tr>
          <td>{{ $entry->entry_date?->format('M j, Y') ?? $entry->created_at->format('M j, Y') }}</td>
          <td><a href="{{ route('admin.staff.show', $entry->user_id) }}">{{ $entry->user?->name ?? '—' }}</a></td>
          <td><span class="badge {{ $entry->type === 'debt' ? 'red' : ($entry->type === 'payout_hold' ? 'amber' : 'green') }}">{{ ucwords(str_replace('_', ' ', $entry->type)) }}</span></td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($entry->amount_cents) }}</td>
          <td>{{ \App\Models\StaffLedgerEntry::formatCents($entry->paid_cents) }}</td>
          <td>{{ ucwords(str_replace('_', ' ', $entry->status)) }}</td>
          <td class="small">{{ $entry->description ?: '—' }}</td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
              @if($entry->status === 'pending')
                <form method="POST" action="{{ route('admin.staff.ledger.approve', $entry) }}">@csrf<button class="btn sm light" type="submit">{{ __('staff.approve') }}</button></form>
              @endif
              @if(in_array($entry->type, \App\Models\StaffLedgerEntry::CREDIT_TYPES, true) && in_array($entry->status, ['pending', 'approved', 'partially_paid'], true))
                <form method="POST" action="{{ route('admin.staff.ledger.pay', $entry) }}" enctype="multipart/form-data" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                  @csrf
                  <input type="number" step="0.01" min="0.01" name="paid_amount" placeholder="{{ __('staff.paid_amount') }}" required style="max-width:130px">
                  <input type="file" name="proof" class="small" accept=".jpg,.jpeg,.png,.webp,.pdf">
                  <button class="btn sm" type="submit">{{ __('staff.pay') }}</button>
                </form>
              @endif
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="8">{{ __('staff.no_entries') }}</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div style="margin-top:14px">{{ $entries->links() }}</div>
</div>
@endsection
