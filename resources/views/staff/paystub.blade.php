<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'es' ? 'es-US' : 'en-US' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('staff.paystub_title') }} #{{ $payout->id }} | FedEx</title>
<style>
  :root { --purple:#4D148C; --orange:#FF6600; --ink:#232323; --muted:#6b6b76; --line:#e4e4ea; }
  * { box-sizing: border-box; }
  body { margin:0; padding:32px; font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color:var(--ink); background:#f4f4f7; }
  .sheet { max-width:820px; margin:0 auto; background:#fff; border:1px solid var(--line); border-radius:10px; padding:36px; }
  h1 { font-size:22px; margin:0 0 4px; }
  .brand { color:var(--purple); font-weight:800; letter-spacing:.4px; font-size:14px; text-transform:uppercase; }
  .muted { color:var(--muted); font-size:13px; }
  .grid { display:grid; grid-template-columns:1fr 1fr; gap:24px; margin:24px 0; }
  .box { border:1px solid var(--line); border-radius:8px; padding:16px; }
  .box h2 { font-size:12px; text-transform:uppercase; letter-spacing:.08em; color:var(--muted); margin:0 0 8px; }
  table { width:100%; border-collapse:collapse; font-size:14px; }
  th, td { text-align:left; padding:9px 4px; border-bottom:1px solid var(--line); }
  th { color:var(--muted); font-weight:600; font-size:12px; text-transform:uppercase; letter-spacing:.06em; }
  .total { font-size:20px; font-weight:800; color:var(--purple); }
  .net { font-size:26px; font-weight:800; color:var(--orange); }
  .actions { display:flex; gap:10px; justify-content:flex-end; margin-bottom:16px; }
  .btn { display:inline-block; padding:10px 18px; border-radius:6px; background:var(--purple); color:#fff; text-decoration:none; font-size:14px; font-weight:600; border:0; cursor:pointer; }
  .btn.light { background:#fff; color:var(--purple); border:1px solid var(--purple); }
  .note { margin-top:24px; }
  @media print { body { background:#fff; padding:0; } .sheet { border:0; } .actions { display:none; } }
</style>
</head>
<body>
<div class="sheet">
  <div class="actions">
    <a class="btn light" href="{{ route('staff.payouts') }}">{{ __('staff.back_to_pay') }}</a>
    <button class="btn" type="button" onclick="window.print()">{{ __('staff.print') }}</button>
  </div>

  <div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap">
    <div>
      <div class="brand">FedEx · {{ __('staff.paystub_title') }}</div>
      <h1>{{ $staff->name }}</h1>
      <div class="muted">{{ __('staff.staff_id') }}: {{ $detail?->staff_id ?? '—' }} · {{ __('staff.position') }}: {{ $detail?->position?->name ?? '—' }}</div>
      <div class="muted">{{ $staff->email }}</div>
    </div>
    <div style="text-align:right">
      <div class="muted">{{ __('staff.statement_id') }} #{{ $payout->id }}</div>
      <div class="muted">{{ __('staff.pay_period') }}: {{ $periodStart->format('M j, Y') }} – {{ $periodEnd->format('M j, Y') }}</div>
      <div class="muted">{{ __('staff.issued') }}: {{ $payout->reviewed_at?->format('M j, Y') ?? $payout->created_at->format('M j, Y') }}</div>
      <div style="margin-top:6px"><span class="badge" style="background:#eceef1;border-radius:999px;padding:4px 11px;font-size:12px;font-weight:700">{{ ucfirst($payout->status) }}</span></div>
    </div>
  </div>

  <div class="grid">
    <div class="box">
      <h2>{{ __('staff.payment_method') }}</h2>
      <div>{{ $payout->method ? ucwords(str_replace('_', ' ', $payout->method)) : ($detail?->payment_method ? ucwords(str_replace('_', ' ', $detail->payment_method)) : '—') }}</div>
      <div class="muted" style="margin-top:6px">{{ __('staff.account_number') }}: {{ $detail?->maskedAccountNumber() ?? '—' }}</div>
    </div>
    <div class="box">
      <h2>{{ __('staff.hourly_rate') }}</h2>
      <div>{{ $detail ? \App\Models\StaffLedgerEntry::formatCents($detail->hourlyRateCents()) . __('staff.per_hour') : '—' }}</div>
      <div class="muted" style="margin-top:6px">{{ __('staff.pay_schedule') }}: {{ ucfirst(str_replace('_', ' ', $detail->pay_schedule ?? 'biweekly')) }}</div>
    </div>
  </div>

  <table>
    <thead><tr><th>{{ __('staff.line_item') }}</th><th style="text-align:right">{{ __('staff.amount') }}</th></tr></thead>
    <tbody>
      <tr><td>{{ __('staff.gross_earnings') }} ({{ $periodStart->format('M j') }} – {{ $periodEnd->format('M j') }})</td><td style="text-align:right">{{ \App\Models\StaffLedgerEntry::formatCents($grossCents) }}</td></tr>
      <tr><td>{{ __('staff.ledger_deductions') }}</td><td style="text-align:right">-{{ \App\Models\StaffLedgerEntry::formatCents($deductionsCents) }}</td></tr>
      <tr><td><b>{{ __('staff.payout_amount') }}</b></td><td style="text-align:right" class="total">{{ \App\Models\StaffLedgerEntry::formatCents($netCents) }}</td></tr>
      <tr><td><b>{{ __('staff.net_pay') }}</b></td><td style="text-align:right" class="net">{{ \App\Models\StaffLedgerEntry::formatCents($netCents) }}</td></tr>
    </tbody>
  </table>

  <p class="muted note">
    {{ __('staff.paystub_footer') }}
    @if($payout->rejection_reason)<br>{{ __('staff.rejection_reason') }}: {{ $payout->rejection_reason }}@endif
  </p>
</div>
</body>
</html>
