{{-- Claim evidence gallery shared by customer, guest receipt and admin pages.
     Vars: $claim (with attachments.uploader), $isStaff (bool), $canManage (bool, customer only). --}}
@php
  $attachments = $claim->attachments ?? collect();
  $isStaff = $isStaff ?? false;
  $canManage = $canManage ?? false;
@endphp
<div class="evidence-block">
  <div class="evidence-head">
    <h3 class="section-title">{{ __('claims.evidence.heading') }}</h3>
    <span class="badge grey">{{ $attachments->count() }}</span>
  </div>
  @if($attachments->isEmpty())
    <p class="small evidence-empty">{{ __('claims.evidence.empty') }}</p>
  @else
    <div class="evidence-grid">
      @foreach($attachments as $att)
        @php
          $url = route('claims.attachments.show', ['claim' => $claim, 'attachment' => $att]);
          $uploader = $att->uploader;
          $byYou = auth()->check() && $att->user_id === auth()->id();
          $byStaff = $uploader && $uploader->isStaff();
          $who = $byYou ? __('claims.roles.you') : ($byStaff ? __('claims.roles.staff') : ($att->user_id === null ? __('claims.roles.guest') : __('claims.roles.customer')));
        @endphp
        <div class="evidence-item">
          <a class="evidence-thumb" href="{{ $url }}" target="_blank" rel="noopener"
             aria-label="{{ __('claims.evidence.view') }} {{ $att->original_name }}">
            @if($att->isImage())
              <img src="{{ $url }}" alt="{{ $att->original_name }}" loading="lazy">
            @else
              <span class="evidence-pdf" aria-hidden="true">PDF</span>
            @endif
          </a>
          <div class="evidence-meta">
            <span class="badge {{ $att->kind === 'photo' ? 'blue' : 'amber' }}">{{ $att->kindLabel() }}</span>
            <a class="evidence-name" href="{{ $url }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($att->original_name, 30) }}</a>
            <span class="small evidence-sub">{{ $att->humanSize() }} · {{ $att->created_at->format('M j, Y') }} · {{ $who }}</span>
            <div class="evidence-actions">
              <a class="evidence-link" href="{{ $url }}" target="_blank" rel="noopener">{{ __('claims.evidence.view') }}</a>
              <a class="evidence-link" href="{{ $url }}?download=1">{{ __('claims.evidence.download') }}</a>
              @if($isStaff)
                <form method="POST" action="{{ route('admin.claims.attachments.destroy', ['claim' => $claim, 'attachment' => $att]) }}"
                      onsubmit="return confirm('Remove this attachment from the claim?')">
                  @csrf @method('DELETE')
                  <button class="link-btn danger" type="submit">{{ __('claims.evidence.remove') }}</button>
                </form>
              @elseif($canManage)
                <form method="POST" action="{{ route('user.claims.attachments.destroy', ['claim' => $claim, 'attachment' => $att]) }}"
                      onsubmit="return confirm('{{ __('claims.evidence.remove_confirm') }}')">
                  @csrf @method('DELETE')
                  <button class="link-btn danger" type="submit">{{ __('claims.evidence.remove') }}</button>
                </form>
              @endif
            </div>
          </div>
        </div>
      @endforeach
    </div>
  @endif
</div>
