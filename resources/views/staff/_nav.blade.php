@php
  $staffTabs = [
    ['route' => 'staff.dashboard', 'label' => __('staff.nav_dashboard'), 'active' => request()->routeIs('staff.dashboard'), 'badge' => null],
    ['route' => 'staff.messages', 'label' => __('staff.nav_messages'), 'active' => request()->routeIs('staff.messages', 'staff.chat'), 'badge' => $unread ?? null],
    ['route' => 'staff.tasks', 'label' => __('staff.nav_tasks'), 'active' => request()->routeIs('staff.tasks', 'staff.tasks.*'), 'badge' => null],
    ['route' => 'staff.courier', 'label' => __('staff.nav_courier'), 'active' => request()->routeIs('staff.courier'), 'badge' => null],
    ['route' => 'staff.timesheet', 'label' => __('staff.nav_timesheet'), 'active' => request()->routeIs('staff.timesheet'), 'badge' => null],
    ['route' => 'staff.payouts', 'label' => __('staff.nav_pay'), 'active' => request()->routeIs('staff.payouts', 'staff.payouts.*', 'staff.ledger'), 'badge' => null],
    ['route' => 'staff.team', 'label' => __('staff.nav_team'), 'active' => request()->routeIs('staff.team'), 'badge' => null],
    ['route' => 'staff.profile', 'label' => __('staff.nav_profile'), 'active' => request()->routeIs('staff.profile'), 'badge' => null],
  ];
@endphp
<nav class="status-tabs staff-tabs" aria-label="{{ __('staff.nav_label') }}">
  @foreach($staffTabs as $tab)
    <a class="status-tab {{ $tab['active'] ? 'active' : '' }}" href="{{ route($tab['route']) }}"@if($tab['active']) aria-current="page"@endif>
      {{ $tab['label'] }}@if(($tab['badge'] ?? 0) > 0)<span class="count">{{ $tab['badge'] }}</span>@endif
    </a>
  @endforeach
</nav>
