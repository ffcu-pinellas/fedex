@extends('layouts.public')
@section('title', 'Claim CL-{{ $claim->id }} | FedEx')
@section('content')
<div style="max-width:860px;margin:0 auto;padding:10px 16px 24px;font-family:FedExSans,Arial,sans-serif">
  <h1 style="font-size:28px;font-weight:500;margin:0 0 6px">{{ __('ui.public.claim-show.claim_cl') }}{{ $claim->id }}</h1>
  <p style="color:#58595b">{{ \App\Models\Claim::TYPES[$claim->type] ?? $claim->type }} · {{ __('ui.common.shared.status') }} <b>{{ $claim->statusLabel() }}</b>@if($claim->tracking_number) · {{ __('ui.public.claim-show.tracking') }} <a href="/portal/track?number={{ urlencode($claim->tracking_number) }}" style="color:#007ab7">{{ $claim->tracking_number }}</a>@endif</p>
  <div class="card">
    <h2 style="margin-top:0;font-size:19px">{{ $claim->subject }}</h2>
    <p>{{ $claim->description }}</p>
    @if($claim->amount)<p><b>{{ __('ui.public.claim-show.claim_amount') }}</b> ${{ number_format($claim->amount, 2) }}</p>@endif
    @if($claim->resolution)<p style="background:#f7f7fa;border:1px solid #dfe0e8;border-radius:4px;padding:12px 14px"><b>{{ __('ui.public.claim-show.resolution') }}</b> {{ $claim->resolution }}</p>@endif
    <h3 style="color:#4d148c">{{ __('ui.common.shared.conversation') }}</h3>
    @forelse($claim->messages as $msg)
      <div style="border:1px solid #dfe0e8;border-radius:4px;padding:12px 14px;margin-bottom:10px">
        <div class="small">{{ ucfirst($msg->sender_role ?? 'Customer') }} · {{ $msg->created_at->format('M j, Y g:i A') }}</div>
        <div style="white-space:pre-wrap">{{ $msg->body }}</div>
      </div>
    @empty<p class="small">{{ __('ui.public.claim-show.no_messages_yet') }}</p>@endforelse
  </div>
  <p><a href="/portal/support" style="color:#007ab7">{{ __('ui.common.nav.contact_customer_support') }}</a></p>
</div>
@endsection
