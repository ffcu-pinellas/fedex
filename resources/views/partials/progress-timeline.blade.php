{{-- Shared plain-English progress timeline.
     Vars: $steps (array from Claim::timeline() or SupportTicket::timeline()), $title, $legend. --}}
<section class="card timeline-card" aria-label="{{ $title }}">
  <h2 class="section-title timeline-title">{{ $title }}</h2>
  <ol class="progress-timeline">
    @foreach($steps as $step)
      <li class="tl-step tl-{{ $step['state'] }}" @if($step['state'] === 'active') aria-current="step" @endif>
        <span class="tl-marker" aria-hidden="true"></span>
        <div class="tl-content">
          <div class="tl-head">
            <span class="tl-label">{{ $step['label'] }}</span>
            @if(!empty($step['date']))
              <time class="tl-date" datetime="{{ $step['date']->toIso8601String() }}">{{ $step['date']->format('M j, Y') }} · {{ $step['date']->format('g:i A') }}</time>
            @endif
          </div>
          @if(!empty($step['note']))
            <p class="tl-note">{!! nl2br(e($step['note'])) !!}</p>
          @endif
        </div>
      </li>
    @endforeach
  </ol>
  <p class="tl-legend small">{{ $legend }}</p>
</section>
