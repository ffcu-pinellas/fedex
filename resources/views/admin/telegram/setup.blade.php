@extends('layouts.portal')
@section('title', 'Telegram Setup')
@section('content')
<div class="card">
  <h2 style="margin-top:0">Telegram operations bot — setup &amp; control</h2>
  <p>Telegram is <b>admin/officer only</b> — customers never see it. You get a Telegram alert for <b>every activity</b> (sign-ups, logins, profile edits, shipments created, tracking scans, tickets, claims, clock-ins, payments captured…) with who did it, their <b>IP + location</b>, and the details. Card numbers, passwords, PINs and one-time codes are <b>never</b> sent to Telegram.</p>

  <table>
    <tr><th>Bot</th><td>{{ $me ? ('@' . ($me['username'] ?? 'bot') . ' — ' . ($me['first_name'] ?? '')) : 'Not reachable (check token)' }}</td></tr>
    <tr><th>Enabled setting</th><td>{{ $status['enabled'] ? 'On' : 'Off' }}</td></tr>
    <tr><th>Bot token set</th><td>{{ $tokenSet ? 'Yes' : 'No — set telegram_bot_token in Settings' }}</td></tr>
    <tr><th>Main chat ID set</th><td>{{ $chatSet ? 'Yes' : 'No — message your bot, then copy the chat ID it shows you' }}</td></tr>
    <tr><th>Extra admin chat IDs</th><td>{{ $adminChats ?: '—' }}</td></tr>
    <tr><th>Webhook secret set</th><td>{{ $secretSet ? 'Yes' : 'No' }}</td></tr>
    <tr><th>Every-activity alerts</th><td>{{ $activityOn ? 'On' : 'Off (turn on telegram_activity_notifications)' }}</td></tr>
    <tr><th>Webhook URL</th><td><code>{{ $webhookUrl }}</code></td></tr>
  </table>

  <h3 style="color:var(--purple-dark);margin-top:24px">One-time setup (5 minutes)</h3>
  <ol style="line-height:1.8">
    <li>Open Telegram and talk to <b>@BotFather</b> → <code>/newbot</code> → choose a name and username → copy the <b>bot token</b>.</li>
    <li>In this portal go to <b>Admin → Settings</b> and set: <code>telegram_enabled = 1</code>, <code>telegram_bot_token</code> = your token.</li>
    <li>Send any message (e.g. <code>hi</code>) to <b>your new bot</b> in Telegram, then send <code>/start</code> or check <code>/pending</code> there and note your numeric <b>chat ID</b> (the bot shows it), or get it from <code>https://api.telegram.org/bot&lt;TOKEN&gt;/getUpdates</code>.</li>
    <li>Set <code>telegram_chat_id</code> to your chat ID (and optionally <code>telegram_admin_chat_ids</code> for other ops staff, comma-separated).</li>
    <li>Set a <code>telegram_webhook_secret</code> (any long random string), then click <b>Register webhook</b> below.</li>
    <li>Click <b>Send test message</b> — you should get a Telegram message instantly.</li>
  </ol>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
    <form method="POST" action="{{ route('admin.settings.telegram.test') }}">@csrf<button class="btn orange">Send test message</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook') }}">@csrf<button class="btn">Register webhook</button></form>
    <form method="POST" action="{{ route('admin.settings.telegram.webhook.delete') }}">@csrf<button class="btn light">Delete webhook</button></form>
  </div>
  <p class="small" style="margin-top:10px">Settings fields above live in <a href="{{ route('admin.settings.index') }}">Admin → Settings</a> (features section).</p>

  <h3 style="color:var(--purple-dark);margin-top:26px">What you can control from Telegram (reply-based)</h3>
  <p>Send these commands to the bot. For approvals: when a hold/COD release is requested, tap Approve/Reject on the message — or <b>reply</b> to that message with <code>approve</code> / <code>reject</code>. Same secure reply flow works for ticket replies and account actions.</p>
  <table>
    <tr><th><code>/help</code></th><td>All commands</td></tr>
    <tr><th><code>/pending</code></th><td>Approvals waiting for you</td></tr>
    <tr><th><code>/stats</code></th><td>Shipments today, revenue, open tickets/claims</td></tr>
    <tr><th><code>/shipment &lt;tracking&gt;</code></th><td>Full shipment + travel history</td></tr>
    <tr><th><code>/track &lt;number&gt;</code></th><td>Quick status</td></tr>
    <tr><th><code>/search &lt;text&gt;</code></th><td>Search shipments/customers</td></tr>
    <tr><th><code>/users</code> · <code>/suspend &lt;email&gt;</code> · <code>/activate &lt;email&gt;</code></th><td>Account control</td></tr>
    <tr><th><code>/toggle &lt;setting&gt;</code></th><td>Enable/disable a portal feature (e.g. guest_shipping)</td></tr>
    <tr><th><code>/locations</code></th><td>List locations</td></tr>
    <tr><th><code>/addlocation CODE | Name | Address | City | ST | ZIP</code></th><td>Add a location</td></tr>
    <tr><th><code>/modellocation CODE | Name | Address | City | ST | ZIP</code></th><td>Edit a location (send <code>/modellocation CODE</code> alone to delete it after confirmation)</td></tr>
    <tr><th><code>/claims</code> · <code>/claim CL-12</code></th><td>Open claims / one claim</td></tr>
    <tr><th><code>/approveclaim CL-12</code> · <code>/rejectclaim CL-12</code></th><td>Decide a claim</td></tr>
    <tr><th><code>/payments</code></th><td>Card captures waiting for manual charge</td></tr>
    <tr><th><code>/staff</code></th><td>Who is clocked in now</td></tr>
    <tr><th><code>/reply</code> (reply to a ticket message)</th><td>Reply to a support ticket from Telegram</td></tr>
    <tr><th><code>/backup</code></th><td>Create a database backup</td></tr>
    <tr><th><code>/pool</code></th><td>Tracking number pool counts</td></tr>
  </table>
  <p class="small">Note: if Telegram shows your bot can see commands but nothing replies, the webhook is not registered or the secret/chat ID does not match — redo steps 4–6 above.</p>
</div>
@endsection
