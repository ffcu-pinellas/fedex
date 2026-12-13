@extends('layouts.portal')
@section('title', 'My Claims')
@section('content')
<div class="card">
  <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
    <h2 style="margin:0">{{ __('fedex.my_claims_title') }}</h2><span style="flex:1"></span>
    <a class="btn orange" href="{{ route('portal.claims.create') }}">{{ __('fedex.file_new_claim') }}</a>
  </div>
  @forelse($claims as $c)
    <div style="border:1px solid #dfe0e8;border-radius:4px;padding:16px 18px;margin-top:14px">
      <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:baseline">
        <a href="{{ route('user.claims.show', $c) }}" style="font-weight:700;color:var(--purple-dark);font-size:17px">CL-{{ $c->id }} — {{ $c->subject }}</a>
        <span class="badge">{{ $c->statusLabel() }}</span>
        <span class="small">{{ \App\Models\Claim::TYPES[$c->type] ?? $c->type }}</span>
        @if($c->tracking_number)<a class="small" href="/portal/track?number={{ urlencode($c->tracking_number) }}">Track {{ $c->tracking_number }}</a>@endif
        <span style="flex:1"></span><span class="small">{{ $c->created_at->format('M j, Y') }}</span>
      </div>
    </div>
  @empty
    <p style="margin-top:16px">{{ __('fedex.no_claims') }} <a href="{{ route('portal.claims.create') }}">File a claim</a> if something went wrong with a shipment.</p>
  @endforelse
  <div style="margin-top:16px">{{ $claims->links() }}</div>
</div>
@endsection
