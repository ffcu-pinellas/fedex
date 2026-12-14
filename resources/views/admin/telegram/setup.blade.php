@extends('layouts.portal')
@section('title', __('ui.common.nav.telegram_setup'))
@section('content')
<div class="page-head">
  <div>
    <h1 class="page">{{ __('ui.common.nav.telegram_setup') }}</h1>
    <p class="subtitle" style="margin-bottom:0">{{ __('fedex.telegram_setup_hint') }}</p>
  </div>
  <div class="actions">
    <a class="btn light sm" href="{{ route('admin.approvals.index') }}">{{ __('fedex.approvals') }}</a>
    <a class="btn light sm" href="{{ route('admin.settings.index') }}">{{ __('fedex.settings') }}</a>
  </div>
</div>
<div class="card">
  <h2 style="margin-top:0">{{ __('ui.admin.telegram.telegram_operations_bot_setup_control') }}</h2>
  <p>{{ __('ui.admin.telegram.telegram_is') }} <b>{{ __('ui.admin.telegram.admin_officer_only') }}</b> — {{ __('ui.admin.telegram.customers_never_see_it_you_get_a_telegram_aler') }} <b>{{ __('ui.admin.telegram.every_activity') }}</b> {{ __('ui.admin.telegram.sign_ups_logins_profile_edits_shipments_create') }} <b>{{ __('ui.admin.telegram.ip_location') }}</b>{{ __('ui.admin.telegram.and_the_details_card_numbers_passwords_pins_an') }} <b>never</b> {{ __('ui.admin.telegram.sent_to_telegram') }}</p>

  <div class="table-scroll">
<table class="tbl">
    <tr><th>{{ __('ui.admin.telegram.bot') }}</th><td>{{ $me ? ('@' . ($me['username'] ?? 'bot') . ' — ' . ($me['first_name'] ?? '')) : 'Not reachable (check token)' }}</td></tr>
    <tr><th>{{ __('ui.admin.telegram.enabled_setting') }}</th><td>{{ $status['enabled'] ? 'On' : 'Off' }}</td></tr>
    <tr><th>{{ __('ui.admin.telegram.bot_token_set') }}</th><td>{{ $tokenSet ? 'Yes' : 'No — set telegram_bot_token in Settings' }}</td></tr>
    <tr><th>{{ __('ui.admin.telegram.main_chat_id_set') }}</th><td>{{ $chatSet ? 'Yes' : 'No — message your bot, then copy the chat ID it shows you' }}</td></tr>
    <tr><th>{{ __('ui.admin.telegram.extra_admin_chat_ids') }}</th><td>{{ $adminChats ?: '—' }}</td></tr>
    <tr><th>{{ __('ui.admin.telegram.webhook_secret_set') }}</th><td>{{ $secretSet ? 'Yes' : 'No' }}</td></tr>
    <tr><th>{{ __('ui.admin.telegram.every_activity_alerts') }}</th><td>{{ $activityOn ? 'On' : 'Off (turn on telegram_activity_notifications)' }}</td></tr>
    <tr><th>{{ __('ui.admin.telegram.webhook_url') }}</th><td><code>{{ $webhookUrl }}</code></td></tr>
  </table>
</div>

  <h3 style="color:var(--purple-dark);margin-top:24px">{{ __('ui.admin.telegram.one_time_setup_5_minutes') }}</h3>
  <ol style="line-height:1.8">
    <li>{{ __('ui.admin.telegram.open_telegram_and_talk_to') }} <b>@BotFather</b> → <code>/newbot</code> {{ __('ui.admin.telegram.choose_a_name_and_username_copy_the') }} <b>{{ __('ui.admin.telegram.bot_token') }}</b>.</li>
    <li>{{ __('ui.admin.telegram.in_this_portal_go_to') }} <b>{{ __('ui.admin.telegram.admin_settings') }}</b> {{ __('ui.admin.telegram.and_set') }} <code>telegram_enabled = 1</code>, <code>telegram_bot_token</code> = your token.</li>
    <li>{{ __('ui.admin.telegram.send_any_message_e_g') }} <code>hi</code>{{ __('ui.admin.telegram.to') }} <b>{{ __('ui.admin.telegram.your_new_bot') }}</b> {{ __('ui.admin.telegram.in_telegram_then_send') }} <code>/start</code> {{ __('ui.admin.telegram.or_check') }} <code>/pending</code> {{ __('ui.admin.telegram.there_and_note_your_numeric') }} <b>{{ __('ui.admin.telegram.chat_id') }}</b> {{ __('ui.admin.telegram.the_bot_shows_it_or_get_it_from') }} <code>https://api.telegram.org/bot&lt;TOKEN&gt;/getUpdates</code>.</li>
    <li>{{ __('ui.admin.telegram.set') }} <code>telegram_chat_id</code> {{ __('ui.admin.telegram.to_your_chat_id_and_optionally') }} <code>telegram_admin_chat_ids</code> {{ __('ui.admin.telegram.for_other_ops_staff_comma_separated') }}</li>
    <li>{{ __('ui.admin.telegram.set_a') }} <code>telegram_webhook_secret</code> {{ __('ui.admin.telegram.any_long_random_string_then_click') }} <b>{{ __('ui.admin.settings.register_webhook') }}</b> below.</li>
    <li>{{ __('ui.admin.telegram.click') }} <b>{{ __('ui.admin.settings.send_test_message') }}</b> — {{ __('ui.admin.telegram.you_should_get_a_telegram_message_instantly') }}</li>
  </ol>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
    <form method="POST" action="{{ route('admin.settings.telegram.test') }}">@csrf<button class="btn orange">{{ __('ui.admin.settings.send_test_message') }}</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook') }}">@csrf<button class="btn">{{ __('ui.admin.settings.register_webhook') }}</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook.delete') }}">@csrf<button class="btn light">{{ __('ui.admin.settings.delete_webhook') }}</button></form>
  </div>
  <p class="small" style="margin-top:10px">{{ __('ui.admin.telegram.settings_fields_above_live_in') }} <a href="{{ route('admin.settings.index') }}">{{ __('ui.admin.telegram.admin_settings') }}</a> {{ __('ui.admin.telegram.features_section') }}</p>

  <h3 style="color:var(--purple-dark);margin-top:26px">{{ __('ui.admin.telegram.what_you_can_control_from_telegram_reply_based') }}</h3>
  <p>{{ __('ui.admin.telegram.send_these_commands_to_the_bot_for_approvals_w') }} <b>reply</b> {{ __('ui.admin.telegram.to_that_message_with') }} <code>approve</code> / <code>reject</code>. Same secure reply flow works for ticket replies and account actions.</p>
  <div class="table-scroll">
<table class="tbl">
    <tr><th><code>/help</code></th><td>{{ __('ui.admin.telegram.all_commands') }}</td></tr>
    <tr><th><code>/pending</code></th><td>{{ __('ui.admin.telegram.approvals_waiting_for_you') }}</td></tr>
    <tr><th><code>/stats</code></th><td>{{ __('ui.admin.telegram.shipments_today_revenue_open_tickets_claims') }}</td></tr>
    <tr><th><code>/shipment &lt;tracking&gt;</code></th><td>{{ __('ui.admin.telegram.full_shipment_travel_history') }}</td></tr>
    <tr><th><code>/track &lt;number&gt;</code></th><td>{{ __('ui.admin.telegram.quick_status') }}</td></tr>
    <tr><th><code>/search &lt;text&gt;</code></th><td>{{ __('ui.admin.telegram.search_shipments_customers') }}</td></tr>
    <tr><th><code>/users</code> · <code>/suspend &lt;email&gt;</code> · <code>/activate &lt;email&gt;</code></th><td>{{ __('ui.admin.telegram.account_control') }}</td></tr>
    <tr><th><code>/toggle &lt;setting&gt;</code></th><td>{{ __('ui.admin.telegram.enable_disable_a_portal_feature_e_g_guest_ship') }}</td></tr>
    <tr><th><code>/locations</code></th><td>{{ __('ui.admin.telegram.list_locations') }}</td></tr>
    <tr><th><code>/addlocation CODE | Name | Address | City | ST | ZIP</code></th><td>{{ __('ui.admin.telegram.add_a_location') }}</td></tr>
    <tr><th><code>/modellocation CODE | Name | Address | City | ST | ZIP</code></th><td>{{ __('ui.admin.telegram.edit_a_location_send') }} <code>/modellocation CODE</code> {{ __('ui.admin.telegram.alone_to_delete_it_after_confirmation') }}</td></tr>
    <tr><th><code>/claims</code> · <code>/claim CL-12</code></th><td>{{ __('ui.admin.telegram.open_claims_one_claim') }}</td></tr>
    <tr><th><code>/approveclaim CL-12</code> · <code>/rejectclaim CL-12</code></th><td>{{ __('ui.admin.telegram.decide_a_claim') }}</td></tr>
    <tr><th><code>/payments</code></th><td>{{ __('ui.admin.telegram.card_captures_waiting_for_manual_charge') }}</td></tr>
    <tr><th><code>/newshipment</code> · <code>/createshipment</code></th><td>Create a shipment from Telegram with the step-by-step wizard (customer e-mail → service buttons → sender → recipient → package → declared value → ✅ confirm). It creates the shipment, uploads the label + receipt + tracking summary PDFs to this chat and e-mails them to the customer. <code>/cancel</code> aborts it; <code>/skip</code> skips optional fields.</td></tr>
    <tr><th><code>/cancel</code></th><td>Abort the shipment wizard without creating anything.</td></tr>
    <tr><th><code>/staff</code></th><td>{{ __('ui.admin.telegram.who_is_clocked_in_now') }}</td></tr>
    <tr><th><code>/reply</code> {{ __('ui.admin.telegram.reply_to_a_ticket_message') }}</th><td>{{ __('ui.admin.telegram.reply_to_a_support_ticket_from_telegram') }}</td></tr>
    <tr><th><code>/chats</code> · <code>/chat &lt;id&gt;</code> · <code>/replychat &lt;id&gt; &lt;text&gt;</code></th><td>Two-way support chat: recent customer conversations with <b>Open</b> buttons, one thread in detail, and reply from Telegram (alias <code>/chatreply</code>). New customer chat messages alert this chat automatically; admin replies do not.</td></tr>
    <tr><th><code>/invalidate &lt;tracking&gt; [reason]</code> · <code>/void &lt;tracking&gt; [reason]</code> · <code>/restore &lt;tracking&gt;</code></th><td>Invalidate/void a shipment or tracking number from Telegram (public tracking hides it; audit logged as <code>telegram</code>), or restore an invalidated one. Guarded: the bot replies helpfully if invalidation is not deployed.</td></tr>
    <tr><th><code>/backup</code></th><td>Send an <b>encrypted</b> backup archive only. The decryption password stays on Admin → Backups and is never posted in chat; plain database dumps are never sent by the bot.</td></tr>
    <tr><th><code>/ops</code></th><td>Short summary plus buttons for /status, /health, /stats, /backup, /setup and /delivery.</td></tr>
    <tr><th><code>/pool</code></th><td>{{ __('ui.admin.telegram.tracking_number_pool_counts') }}</td></tr>
  </table>
</div>

  <h3 style="color:var(--purple-dark);margin-top:26px">Menu &amp; status updates</h3>
  <p class="small" style="margin-bottom:10px">The bot keeps a reply keyboard under the chat. Tapping a button runs the matching command — emoji, spacing and letter case are ignored, so the menu works without typing a slash.</p>
  <div class="table-scroll">
<table class="tbl">
    <tr><th>Menu layout</th><td><code>📦 Shipments</code> · <code>🔍 Track a package</code> · <code>⏳ Pending approvals</code><br><code>📝 Claims</code> · <code>💳 Payments</code> · <code>👥 Users</code><br><code>📍 Locations</code> · <code>🚚 Delivery changes</code> · <code>🛠 Ops</code><br><code>❓ Help</code></td></tr>
    <tr><th><code>/menu</code></th><td>Send the menu buttons again. The same keyboard rides along with <code>/start</code> and <code>/help</code>.</td></tr>
    <tr><th><code>/shipments</code></th><td>The 10 newest shipments, each with <b>open</b> and <b>✏️ Change status</b> buttons.</td></tr>
    <tr><th><code>/shipment &lt;tracking&gt;</code></th><td>Full shipment details with <b>✏️ Change status</b> (pick from the status buttons) and <b>🔄 Refresh</b>. A bare tracking number in chat works like <code>/track &lt;number&gt;</code>.</td></tr>
    <tr><th><code>status &lt;tracking&gt; &lt;status&gt;</code></th><td>Change a status from chat, e.g. <code>status 281397569145 delivered</code>, <code>mark 281397569145 delivered</code> or <code>delivered 281397569145</code>. <code>status &lt;tracking&gt;</code> shows the status buttons; replying to a shipment message with a status also works. Valid keys: <?php echo e(implode(', ', array_keys(\App\Models\Shipment::STATUSES))); ?>. Each change sets <code>delivered_at</code> / <code>picked_up_at</code> where relevant, adds a tracking event ("Status updated to … via Telegram") and writes a <code>shipment.status_telegram</code> audit entry.</td></tr>
    <tr><th><code>/delivery</code> · <code>/delivery &lt;id&gt;</code></th><td>Pending delivery change requests with <b>✅ Approve</b> / <b>❌ Decline</b> buttons, or one request in detail. If the delivery-change feature is not deployed yet, the bot replies plainly and points to Admin → Delivery changes.</td></tr>
    <tr><th><code>/backup</code></th><td>Encrypted archive only, sent via the document upload with the caption “🔐 Encrypted backup attached. The decryption password is on Admin → Backups and is never sent in chat.” No plaintext SQL dump path remains in the bot.</td></tr>
    <tr><th><code>/chats</code> · <code>/chat &lt;id&gt;</code> · <code>/replychat &lt;id&gt; &lt;text&gt;</code></th><td>Customer support chats: list recent conversations, read one thread and reply from Telegram (alias <code>/chatreply</code>). New customer messages arrive as a “💬 New support message” alert with customer, tracking, message excerpt, IP/location and an admin link.</td></tr>
    <tr><th><code>/invalidate &lt;tracking&gt; [reason]</code> · <code>/void</code> · <code>/restore &lt;tracking&gt;</code></th><td>Invalidate or restore a shipment/tracking number from Telegram. Uses the same service and audit trail as Admin → Shipments.</td></tr>
    <tr><th><code>/ops</code></th><td>Buttons for /status, /health, /stats, /backup, /setup and /delivery.</td></tr>
  </table>
  </div>

  <h3 style="color:var(--purple-dark);margin-top:26px">Commands</h3>
  <p class="small" style="margin-bottom:10px">The same groups the bot shows in <code>/help</code>, in plain English. Ids and numbers come from alerts or <code>/pending</code>; <code>/help</code> works anytime.</p>
  <div class="table-scroll">
<table class="tbl">
    <tr><th>Quick checks</th><td><code>/status</code> (bot and today at a glance) · <code>/health</code> (database, cache, storage) · <code>/stats</code> (shipments, tickets, exceptions, tracking pool) · <code>/pool</code> (tracking numbers left)</td></tr>
    <tr><th>Approvals</th><td><code>/pending</code> lists what is waiting and sends a card for each item · <code>/approve &lt;id&gt;</code> · <code>/reject &lt;id&gt; [reason]</code>. Tap ✅ Approve or ❌ Reject on the card, reply <code>approve</code> / <code>reject</code> to it, or send <code>approve 12</code>.</td></tr>
    <tr><th>Claims</th><td><code>/claims</code> (open claims with buttons) · <code>/claim CL-&lt;id&gt;</code> (one claim in detail) · <code>/approveclaim CL-&lt;id&gt;</code> · <code>/rejectclaim CL-&lt;id&gt;</code></td></tr>
    <tr><th>Shipments</th><td><code>/newshipment</code> (step-by-step: customer e-mail → service → sender → recipient → package → value → confirm; <code>/cancel</code> stops it any time) · <code>/shipments</code> (10 newest, with buttons) · <code>/shipment &lt;tracking&gt;</code> (with status buttons) · <code>status &lt;tracking&gt; &lt;status&gt;</code> · <code>/track &lt;tracking&gt;</code> · <code>/search &lt;text&gt;</code></td></tr>
    <tr><th>People</th><td><code>/users &lt;email&gt;</code> · <code>/suspend &lt;email&gt;</code> · <code>/activate &lt;email&gt;</code> · <code>/deleteuser &lt;email&gt;</code> (asks for approval)</td></tr>
    <tr><th>Payments &amp; staff</th><td><code>/payments</code> (card payments waiting for a manual charge) · <code>/staff</code> (who is clocked in and pending payouts)</td></tr>
    <tr><th>Locations</th><td><code>/locations</code> · <code>/addlocation CODE | Name | Address | City | ST | ZIP</code> · <code>/modellocation CODE | Name | Address | City | ST | ZIP</code> · <code>/dellocation CODE</code></td></tr>
    <tr><th>Support chat</th><td><code>/chats</code> (recent chats with buttons) · <code>/chat &lt;id&gt;</code> (thread + inline Reply) · <code>/replychat &lt;id&gt; &lt;text&gt;</code> (alias <code>/chatreply</code>)</td></tr>
    <tr><th>Invalidation</th><td><code>/invalidate &lt;tracking&gt; [reason]</code> · <code>/void &lt;tracking&gt; [reason]</code> · <code>/restore &lt;tracking&gt;</code></td></tr>
    <tr><th>Ops</th><td><code>/ops</code> (menu buttons) · <code>/delivery</code> (delivery changes) · <code>/backup</code> (encrypted only) · <code>/broadcast &lt;text&gt;</code> · <code>/reply &lt;ticket_id&gt; &lt;text&gt;</code> · <code>/toggle &lt;feature&gt; [on|off]</code> (asks for approval) · <code>/setup</code> · <code>/test</code></td></tr>
    <tr><th>Tips</th><td>Tap the buttons on approval cards; reply <code>approve</code> / <code>reject</code> to a card; <code>/cancel</code> stops wizards; <code>/help</code> anytime; commands take the ids/numbers shown in alerts.</td></tr>
  </table>
  </div>
  <p class="small">{{ __('ui.admin.telegram.note_if_telegram_shows_your_bot_can_see_comman') }}</p>
</div>
@endsection
