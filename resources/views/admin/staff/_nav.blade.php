<div class="card" style="padding:12px 18px;margin-bottom:18px">
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <a class="btn sm {{ request()->routeIs('admin.staff.index') || request()->routeIs('admin.staff.show') || request()->routeIs('admin.staff.create') || request()->routeIs('admin.staff.edit') ? 'orange' : 'light' }}" href="{{ route('admin.staff.index') }}">{{ __('staff.nav_roster') }}</a>
    <a class="btn sm {{ request()->routeIs('admin.staff.timelogs') ? 'orange' : 'light' }}" href="{{ route('admin.staff.timelogs') }}">{{ __('staff.nav_time_logs') }}</a>
    <a class="btn sm {{ request()->routeIs('admin.staff.logins') ? 'orange' : 'light' }}" href="{{ route('admin.staff.logins') }}">{{ __('staff.nav_login_logs') }}</a>
    <a class="btn sm {{ request()->routeIs('admin.staff.ledger') ? 'orange' : 'light' }}" href="{{ route('admin.staff.ledger') }}">{{ __('staff.nav_ledger') }}</a>
    <a class="btn sm {{ request()->routeIs('admin.staff.payouts') ? 'orange' : 'light' }}" href="{{ route('admin.staff.payouts') }}">{{ __('staff.nav_payouts') }}</a>
    <a class="btn sm {{ request()->routeIs('admin.staff.tasks') ? 'orange' : 'light' }}" href="{{ route('admin.staff.tasks') }}">{{ __('staff.nav_task_review') }}</a>
    <a class="btn sm {{ request()->routeIs('admin.staff.positions') ? 'orange' : 'light' }}" href="{{ route('admin.staff.positions') }}">{{ __('staff.nav_positions') }}</a>
    <span style="flex:1"></span>
    <a class="btn sm orange" href="{{ route('admin.staff.create') }}">+ {{ __('staff.create_staff') }}</a>
  </div>
</div>
