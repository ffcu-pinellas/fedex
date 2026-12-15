{{-- Support chat assets (config + CSS + JS) for layouts that do not embed
     them directly. The chat itself lives inside the FedEx Assistant panel
     (fedex-bridge.js swaps it in); pages that only load the bridge without
     this partial lazy-load the same assets via /portal/support/chat/config. --}}
<link rel="stylesheet" href="/portal-assets/support-chat.css?v=20261214a">
@php
  $supportChatUser = auth()->user();
  $supportChatConfig = [
    'user' => $supportChatUser ? ['name' => $supportChatUser->name, 'email' => $supportChatUser->email] : null,
    'responseHours' => \App\Models\SupportTicket::responseHours(),
    'tracking' => mb_substr((string) (request()->query('tracking') ?: request()->query('number') ?: ''), 0, 40),
    'endpoints' => [
      'state' => url('/portal/support/chat/state'),
      'send' => url('/portal/support/chat/send'),
      'poll' => url('/portal/support/chat/poll'),
      'ticket' => url('/portal/support/ticket'),
    ],
    'csrf' => csrf_token(),
    'token' => (string) (session('support_chat_token') ?: ''),
    'i18n' => ['chat' => trans('support.chat'), 'contact' => trans('support.contact')],
  ];
@endphp
<script type="application/json" id="support-chat-config">{!! json_encode($supportChatConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="/portal-assets/support-chat.js?v=20261214b" defer></script>
