{{-- Reusable "help that answers first" panel (C12).
     Usage:
       @includeIf('partials.support-help', ['context' => 'tracking', 'shipment' => $shipment ?? null])
     Contexts: checkout | tracking | claims | address_book (unknown falls back to general support).
     Optional: $shipment, $ticket, $claim, $tracking (string). All are safe to omit/null. --}}
@php
  $context = isset($context) ? (string) $context : 'support';
  $shipment = $shipment ?? null;
  $ticket = $ticket ?? null;
  $claim = $claim ?? null;

  $claimsHours = \App\Models\Claim::responseHours();
  $supportHours = \App\Models\SupportTicket::responseHours();

  // Accept a Claim model or a raw id / "CL-12" reference for the claims context.
  if ($claim !== null) {
      $claimRef = is_object($claim) ? 'CL-' . $claim->id : (preg_match('/^CL-/i', (string) $claim) ? strtoupper((string) $claim) : 'CL-' . (int) $claim);
  } else {
      $claimRef = null;
  }

  $tracking = $tracking ?? data_get($shipment, 'tracking_number') ?? data_get($claim, 'tracking_number') ?? data_get($ticket, 'tracking_number');
  $tracking = $tracking !== null && $tracking !== '' ? (string) $tracking : null;

  $faqContext = in_array($context, ['tracking', 'checkout', 'claims', 'address_book'], true) ? $context : 'support';
  $faqs = [];
  for ($i = 1; $i <= 4; $i++) {
      $qKey = 'claims.help.faq.' . $faqContext . '.q' . $i;
      $aKey = 'claims.help.faq.' . $faqContext . '.a' . $i;
      $q = __($qKey);
      $a = __($aKey);
      if ($q === $qKey || $a === $aKey) {
          continue;
      }
      $a = str_replace(
          [':claims_hours', ':support_hours', ':payment_note'],
          [(string) $claimsHours, (string) $supportHours, \App\Models\Claim::paymentNote()],
          $a
      );
      $faqs[] = ['q' => $q, 'a' => $a];
  }

  $claimSubject = $claimRef ? __('claims.help.subject_claim', ['ref' => $claimRef]) : null;
  $trackingSubject = $tracking ? __('claims.help.subject_tracking', ['tracking' => $tracking]) : null;
  $ticketSubject = $ticket ? __('claims.help.subject_ticket', ['id' => data_get($ticket, 'id')]) : null;
  $contextSubject = match ($context) {
      'checkout' => __('claims.help.subject_checkout'),
      'address_book' => __('claims.help.subject_address_book'),
      default => __('claims.help.subject_support'),
  };
  $subject = $claimSubject ?? $trackingSubject ?? $ticketSubject ?? $contextSubject;

  $params = ['subject' => $subject];
  if ($tracking) {
      $params['tracking'] = $tracking;
  }
  if ($claimRef) {
      $params['claim'] = $claimRef;
  }
  $contactUrl = (auth()->check() ? '/portal/user/tickets/new' : '/portal/support') . '?' . http_build_query($params);

  $promise = $context === 'claims' || $claimRef
      ? __('claims.help.promise_claims', ['hours' => $claimsHours])
      : __('claims.help.promise', ['hours' => $supportHours]);

  $note = auth()->check() ? __('claims.help.note_authed') : __('claims.help.note_guest');
  if ($claimRef) {
      $note .= ' ' . __('claims.help.note_claim', ['ref' => $claimRef]);
  } elseif ($tracking) {
      $note .= ' ' . __('claims.help.note_tracking', ['tracking' => $tracking]);
  }
@endphp
@once
<link rel="stylesheet" href="/portal-assets/claims.css?v=20261214a">
@endonce
<section class="help-panel" data-support-help data-context="{{ $context }}" aria-label="{{ __('claims.help.title') }}">
  <div class="help-panel-head">
    <div>
      <h2 class="help-title">{{ __('claims.help.title') }}</h2>
      <p class="help-promise">{{ $promise }}</p>
    </div>
    <span class="help-badge" aria-hidden="true">?</span>
  </div>
  <div class="help-qa">
    @foreach($faqs as $faq)
      <details class="help-q">
        <summary>{{ $faq['q'] }}</summary>
        <div class="help-a">{!! $faq['a'] !!}</div>
      </details>
    @endforeach
  </div>
  <div class="help-cta">
    <a class="btn orange help-contact" href="{{ $contactUrl }}">{{ __('claims.help.contact') }}</a>
    <p class="small help-note">{{ $note }}</p>
  </div>
  <p class="small help-more"><a href="/portal/support">{{ __('claims.help.more') }}</a></p>
</section>
