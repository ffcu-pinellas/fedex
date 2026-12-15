<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Shipment;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\TrackingNumber;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\SupportChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Support lookup failure contact form + two-way customer support chat.
 *
 * Covers: inline contact form markup/assets, guest + logged-in ticket
 * notifications (admin in-app row + direct ops Telegram alert), chat
 * create/send/poll, admin reply visible to customer + read/status bookkeeping,
 * chat inbox guard + links, Telegram /chats, /chat, /replychat, chatview
 * callbacks, incoming-message alerts and guarded /invalidate, /void, /restore.
 *
 * Telegram + GeoIP HTTP are faked and SQLite :memory: is migrated; no real bot
 * token, chat id or network access is used.
 */
class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'unit-test-webhook-secret-0123456789';

    private const CHAT = '123456789';

    private const TOKEN = '123456789:AAFakeTokenForTestsOnly0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
            'services.geoip.url' => 'https://ipwho.is/',
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('support_response_hours', '24', 'integer', 'support');
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::setValue('claims_enabled', '1', 'bool', 'features');
        Setting::setValue('public_tracking_enabled', '1', 'bool', 'features');
        Setting::flushCache();

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1001]], 200),
            'ipwho.is/*' => Http::response(['success' => true, 'city' => 'Austin', 'region' => 'Texas', 'country' => 'United States'], 200),
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Ops Admin', 'email' => 'ops.admin@example.test']);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true, 'name' => 'Casey Customer', 'email' => 'casey.customer@example.test']);
    }

    private function configureBot(array $overrides = []): void
    {
        $values = array_merge([
            'telegram_enabled' => '1',
            'telegram_bot_token' => self::TOKEN,
            'telegram_chat_id' => self::CHAT,
            'telegram_webhook_secret' => self::SECRET,
            'telegram_activity_notifications' => '0',
            // Deliberately excludes ticket/chat events: direct ops alerts must
            // NOT depend on NotifyService's telegram_events allow-list.
            'telegram_events' => 'delivered',
        ], $overrides);
        foreach ($values as $key => $value) {
            Setting::setValue($key, (string) $value, $key === 'telegram_enabled' ? 'bool' : 'string', 'telegram');
        }
        Setting::flushCache();
    }

    private function postUpdate(array $update, ?string $secret = self::SECRET)
    {
        return $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => (string) $secret])
            ->postJson('/api/telegram/webhook', $update);
    }

    private function messageUpdate(int $updateId, string $text, string $chatId = self::CHAT): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => $updateId,
                'date' => time(),
                'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => 'ops_admin'],
                'text' => $text,
            ],
        ];
    }

    private function callbackUpdate(int $updateId, string $data, string $chatId = self::CHAT): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'cb-' . $updateId,
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => 'ops_admin'],
                'data' => $data,
                'message' => [
                    'message_id' => 500 + $updateId,
                    'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                ],
            ],
        ];
    }

    /** @return string[] every sendMessage text recorded by the fake Telegram API, in order */
    private function sentTexts(): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'sendMessage'))
            ->map(fn ($pair) => (string) ($pair[0]['text'] ?? ''))
            ->values()
            ->all();
    }

    /** @return \Illuminate\Http\Client\Request[] */
    private function sends(): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'sendMessage'))
            ->map(fn ($pair) => $pair[0])
            ->values()
            ->all();
    }

    private function inlineKeyboardFromLastSend(): ?array
    {
        $sends = $this->sends();
        $last = $sends[count($sends) - 1] ?? null;
        if ($last === null) {
            return null;
        }
        $markup = $last['reply_markup'] ?? null;
        if (is_string($markup)) {
            $markup = json_decode($markup, true);
        }

        return is_array($markup) && isset($markup['inline_keyboard']) ? $markup['inline_keyboard'] : null;
    }

    private function makeShipment(string $tracking): Shipment
    {
        $owner = User::factory()->create(['role' => 'user', 'is_active' => true]);

        return Shipment::create([
            'tracking_number' => $tracking,
            'user_id' => $owner->id,
            'status' => 'label_created',
            'sender_name' => 'Acme Corp',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'sender_country' => 'US',
            'recipient_name' => 'Joseph Mounts',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'recipient_country' => 'US',
            'cod_amount' => '0.00',
        ]);
    }

    /** Create a guest chat conversation + customer message directly (for admin/Telegram tests). */
    private function seedConversation(array $overrides = []): SupportConversation
    {
        $conversation = SupportConversation::create(array_merge([
            'token' => (string) \Illuminate\Support\Str::uuid(),
            'guest_name' => 'Jane Guest',
            'guest_email' => 'jane@example.com',
            'tracking_number' => '281397569145',
            'subject' => 'Where is my parcel?',
            'status' => 'open',
            'last_message_at' => now(),
        ], $overrides));
        SupportMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'customer',
            'sender_id' => null,
            'body' => 'My parcel has not moved in three days.',
        ]);

        return $conversation;
    }

    private function chatToken(): string
    {
        return (string) \Illuminate\Support\Str::uuid();
    }

    // ------------------------------------------------------------------
    // 1. Support lookup failure: inline contact form + assets
    // ------------------------------------------------------------------

    public function test_support_page_opens_assistant_chat_and_keeps_lookup_failure_contact_form_wiring(): void
    {
        $guest = $this->get('/portal/support');

        // Bot-only support: no in-page chat card; the Assistant panel (loaded
        // via the bridge/config on this layout) hosts the chat instead. The
        // lookup-failure inline contact form wiring stays on the page.
        $guest->assertOk()
            ->assertDontSee('id="support-chat"', false)
            ->assertDontSee('support-chat-card', false)
            ->assertSee('data-support-chat-open', false)
            ->assertSee('/portal-assets/support-chat.js', false)
            ->assertSee('/portal-assets/support-chat.css', false)
            ->assertSee('support-lookup-result', false)
            ->assertSee('showInlineContact', false)
            ->assertSee('Send us a message')
            ->assertSee('name="website"', false);

        // The JS asset wires lookup failure → contact form and polls every ~4s,
        // and renders the Assistant chat panel copy.
        $js = (string) file_get_contents(public_path('portal-assets/support-chat.js'));
        $this->assertStringContainsString('showContactForm', $js);
        $this->assertStringContainsString('Chat with support', $js);
        $this->assertStringContainsString('usually reply within', $js);
        $this->assertStringContainsString('showInlineContact', (string) file_get_contents(resource_path('views/public/support.blade.php')));
        $this->assertStringContainsString('POLL_MS = 4000', $js);
        $this->assertStringContainsString('fedex_support_chat', $js);

        // Failed lookup JSON says "couldn't find ... Please try again" (drives the inline form).
        $lookup = $this->getJson('/portal/support/lookup?format=json&q=ZZZ-NOPE');
        $lookup->assertOk()->assertJson(['found' => false, 'kind' => 'none']);
        $message = (string) $lookup->json('message');
        $this->assertStringContainsString("couldn't find a support ticket", $message);
        $this->assertStringContainsString('Please try again', $message);

        // Direct lookup page on failure shows the server-rendered contact form with the query prefilled.
        $ticketFail = $this->get('/portal/support/lookup?t=C-999999');
        $ticketFail->assertOk()
            ->assertSee('sc-contact', false)
            ->assertSee('data-sc-contact', false)
            ->assertSee('name="website"', false)
            ->assertSee('Contact support')
            ->assertSee('value="Support request about ticket C-999999"', false)
            ->assertSee('Send to support');

        $trackingFail = $this->get('/portal/support/lookup?t=281397569145');
        $trackingFail->assertOk()
            ->assertSee('sc-contact', false)
            ->assertSee('value="Help with tracking 281397569145"', false)
            ->assertSee('name="tracking_number" value="281397569145"', false);
    }

    public function test_signed_in_support_page_prefills_message_form_and_keeps_chat_identity_hidden(): void
    {
        $customer = $this->customer();
        $page = $this->actingAs($customer)->get('/portal/support');
        $page->assertOk()
            ->assertSee('Start a support request')
            ->assertSee('Send us a message')
            ->assertSee('name="name" value="Casey Customer"', false)
            ->assertSee('name="email" value="casey.customer@example.test"', false)
            ->assertSee('data-support-chat-open', false)
            ->assertDontSee('name="website"', false);
    }

    // ------------------------------------------------------------------
    // 2. Ticket submissions: admin in-app notification + direct Telegram alert
    // ------------------------------------------------------------------

    public function test_guest_contact_form_submission_creates_ticket_and_notifies_admin_and_telegram(): void
    {
        $admin = $this->admin();
        $this->configureBot();

        $response = $this->postJson('/portal/support/ticket', [
            'name' => 'Jane Guest',
            'email' => 'jane@example.com',
            'subject' => 'Support request about ticket C-99',
            'tracking_number' => '281397569145',
            'message' => 'My package has not moved for three days.',
            'website' => '',
        ]);

        $response->assertOk()->assertJson(['ok' => true]);
        $ticket = SupportTicket::firstOrFail();
        $this->assertNull($ticket->user_id);
        $this->assertSame('281397569145', $ticket->tracking_number);
        $this->assertStringContainsString('[Tracking: 281397569145]', $ticket->subject);
        $response->assertJson(['id' => $ticket->id, 'reference' => 'C-' . $ticket->id]);
        $this->assertSame(1, TicketMessage::where('ticket_id', $ticket->id)->count());

        // In-app notification to every active admin (notifications table).
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'ticket_new',
            'title' => 'New support ticket C-' . $ticket->id,
        ]);
        $this->assertSame(1, UserNotification::where('type', 'ticket_new')->count());

        // Direct Telegram ops alert (independent of telegram_events/activity settings).
        $texts = $this->sentTexts();
        $this->assertCount(1, $texts);
        $alert = $texts[0];
        $this->assertStringContainsString('New support ticket C-' . $ticket->id, $alert);
        $this->assertStringContainsString('Jane Guest', $alert);
        $this->assertStringContainsString('jane@example.com', $alert);
        $this->assertStringContainsString('Support request about ticket C-99', $alert);
        $this->assertStringContainsString('281397569145', $alert);
        $this->assertStringContainsString('My package has not moved for three days.', $alert);
        $this->assertStringContainsString('IP:', $alert);
        $this->assertStringContainsString('Location:', $alert);
        $this->assertStringContainsString('/portal/admin/tickets/' . $ticket->id, $alert);
    }

    public function test_honeypot_submissions_and_invalid_payloads_do_not_create_tickets_or_alerts(): void
    {
        $this->admin();
        $this->configureBot();

        $this->postJson('/portal/support/ticket', [
            'name' => 'Bot', 'email' => 'bot@example.com', 'subject' => 'Spam', 'message' => 'Buy now', 'website' => 'http://spam.example',
        ])->assertOk();

        $this->assertSame(0, SupportTicket::count());
        $this->assertCount(0, $this->sentTexts());
        $this->assertSame(0, UserNotification::where('type', 'ticket_new')->count());

        $this->postJson('/portal/support/ticket', [
            'name' => '', 'email' => 'not-an-email', 'subject' => '', 'message' => '',
        ])->assertStatus(422);
        $this->assertSame(0, SupportTicket::count());
        $this->assertCount(0, $this->sentTexts());
    }

    public function test_logged_in_ticket_create_and_signed_in_support_form_both_notify_once(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->configureBot();

        // A. /portal/user/tickets/new (SupportTicketController::store).
        $this->actingAs($customer)->post(route('user.tickets.store'), [
            'subject' => 'Box damaged',
            'message' => 'The box arrived crushed.',
            'tracking_number' => '123456789012',
            'priority' => 'high',
        ])->assertRedirect();

        $ticket = SupportTicket::firstOrFail();
        $this->assertSame($customer->id, $ticket->user_id);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'ticket_new',
            'title' => 'New support ticket C-' . $ticket->id,
        ]);
        $this->assertSame(1, UserNotification::where('type', 'ticket_new')->count());
        $texts = $this->sentTexts();
        $this->assertCount(1, $texts, 'logged-in ticket create must send exactly one ops alert');
        $this->assertStringContainsString('New support ticket C-' . $ticket->id, $texts[0]);
        $this->assertStringContainsString('Casey Customer', $texts[0]);
        $this->assertStringContainsString('casey.customer@example.test', $texts[0]);
        $this->assertStringContainsString('Box damaged', $texts[0]);
        $this->assertStringContainsString('123456789012', $texts[0]);
        $this->assertStringContainsString('/portal/admin/tickets/' . $ticket->id, $texts[0]);

        // B. Signed-in "Send us a message" form on /portal/support (honeypot = company_website).
        $this->actingAs($customer)->postJson('/portal/support/ticket', [
            'name' => 'Casey Customer',
            'email' => 'casey.customer@example.test',
            'subject' => 'Need help with a return',
            'tracking_number' => '',
            'message' => 'How do I return a parcel?',
            'company_website' => '',
        ])->assertOk();

        $second = SupportTicket::latest('id')->firstOrFail();
        $this->assertSame($customer->id, $second->user_id);
        $this->assertSame(2, UserNotification::where('type', 'ticket_new')->count());
        $texts = $this->sentTexts();
        $this->assertCount(2, $texts);
        $this->assertStringContainsString('New support ticket C-' . $second->id, $texts[1]);
        $this->assertStringContainsString('How do I return a parcel?', $texts[1]);
    }

    // ------------------------------------------------------------------
    // 3. Customer chat: create / send / poll
    // ------------------------------------------------------------------

    public function test_guest_chat_first_message_creates_conversation_notifies_and_polls(): void
    {
        $admin = $this->admin();
        $this->configureBot();

        // No conversation yet.
        $this->getJson('/portal/support/chat/state')->assertOk()->assertJson(['ok' => true, 'conversation' => null, 'messages' => []]);

        // Guest must give name + email before the first send.
        $this->postJson('/portal/support/chat/send', ['message' => 'Hello?'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email']);
        $this->assertSame(0, SupportConversation::count());

        // First message creates the conversation + notifies.
        $first = $this->postJson('/portal/support/chat/send', [
            'message' => 'Hi, my parcel is stuck in Memphis.',
            'name' => 'Jane Guest',
            'email' => 'jane@example.com',
            'tracking_number' => '281397569145',
        ]);
        $first->assertOk()->assertJson(['ok' => true, 'created' => true, 'reference' => 'CHAT-1']);
        $token = (string) $first->json('conversation.token');
        $this->assertTrue(\Illuminate\Support\Str::isUuid($token));

        $conversation = SupportConversation::firstOrFail();
        $this->assertSame($token, $conversation->token);
        $this->assertNull($conversation->user_id);
        $this->assertSame('Jane Guest', $conversation->guest_name);
        $this->assertSame('jane@example.com', $conversation->guest_email);
        $this->assertSame('281397569145', $conversation->tracking_number);
        $this->assertSame('open', $conversation->status);
        $this->assertNotNull($conversation->last_message_at);
        $this->assertSame('Hi, my parcel is stuck in Memphis.', SupportMessage::where('sender_type', 'customer')->firstOrFail()->body);

        // Admin in-app + direct Telegram "New support message" alert.
        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id, 'type' => 'support_chat', 'title' => 'New support chat message — CHAT-1']);
        $texts = $this->sentTexts();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('💬 New support message', $texts[0]);
        $this->assertStringContainsString('Jane Guest', $texts[0]);
        $this->assertStringContainsString('jane@example.com', $texts[0]);
        $this->assertStringContainsString('281397569145', $texts[0]);
        $this->assertStringContainsString('Hi, my parcel is stuck in Memphis.', $texts[0]);
        $this->assertStringContainsString('IP:', $texts[0]);
        $this->assertStringContainsString('Location:', $texts[0]);
        $this->assertStringContainsString('/portal/admin/support-chat/' . $conversation->id, $texts[0]);
        $this->assertStringContainsString('/replychat ' . $conversation->id, $texts[0]);

        // Second message with the token reuses the conversation.
        $second = $this->postJson('/portal/support/chat/send', [
            'message' => 'Any update?',
            'token' => $token,
            'name' => 'Jane Guest',
            'email' => 'jane@example.com',
        ]);
        $second->assertOk()->assertJson(['created' => false, 'reference' => 'CHAT-1']);
        $this->assertSame(1, SupportConversation::count());
        $this->assertSame(2, SupportMessage::where('conversation_id', $conversation->id)->count());
        $this->assertSame(2, UserNotification::where('type', 'support_chat')->count());
        $this->assertCount(2, $this->sentTexts());

        // Poll returns the customer messages; reload via state returns the thread.
        $poll = $this->getJson('/portal/support/chat/poll?token=' . urlencode($token) . '&after=0');
        $poll->assertOk()
            ->assertJsonPath('conversation.token', $token)
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.sender_type', 'customer');
        $this->getJson('/portal/support/chat/state?token=' . urlencode($token))
            ->assertOk()
            ->assertJsonPath('conversation.reference', 'CHAT-1')
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('identity.known', true);
    }

    // ------------------------------------------------------------------
    // 4. Admin inbox + reply round trip
    // ------------------------------------------------------------------

    public function test_admin_reply_is_visible_to_customer_marks_read_and_emails_without_telegram_alert(): void
    {
        $admin = $this->admin();
        $conversation = $this->seedConversation();
        $customerMessage = SupportMessage::where('sender_type', 'customer')->firstOrFail();
        $token = $conversation->token;
        $this->configureBot();
        $beforeAlerts = count($this->sentTexts());

        // Inbox list + link from admin tickets index.
        $this->actingAs($admin)->get('/portal/admin/tickets')
            ->assertOk()
            ->assertSee('/portal/admin/support-chat', false);

        $inbox = $this->actingAs($admin)->get('/portal/admin/support-chat');
        $inbox->assertOk()
            ->assertSee('Support chat inbox')
            ->assertSee('CHAT-' . $conversation->id)
            ->assertSee('Jane Guest')
            ->assertSee('281397569145');
        $this->assertSame(1, (int) SupportConversation::withCount(['messages as unread_count' => fn ($q) => $q->where('sender_type', 'customer')->whereNull('read_at')])->firstOrFail()->unread_count);

        $thread = $this->actingAs($admin)->get('/portal/admin/support-chat/' . $conversation->id);
        $thread->assertOk()
            ->assertSee('CHAT-' . $conversation->id)
            ->assertSee('My parcel has not moved in three days.')
            ->assertSee('Reply to Jane Guest')
            ->assertSee('Close conversation');

        // Reply: stored, customer message marked read, status open, email sent.
        $this->actingAs($admin)->post('/portal/admin/support-chat/' . $conversation->id . '/reply', [
            'body' => 'We are checking with the courier now.',
        ])->assertRedirect('/portal/admin/support-chat/' . $conversation->id);

        $reply = SupportMessage::where('sender_type', 'admin')->firstOrFail();
        $this->assertSame($admin->id, $reply->sender_id);
        $this->assertSame('We are checking with the courier now.', $reply->body);
        $this->assertNotNull($customerMessage->fresh()->read_at, 'admin reply marks customer messages read');
        $this->assertSame('open', $conversation->fresh()->status);
        $this->assertDatabaseHas('email_logs', [
            'recipient' => 'jane@example.com',
            'template_code' => 'support_chat_reply',
        ]);
        $this->assertCount($beforeAlerts, $this->sentTexts(), 'admin replies must not send an ops Telegram alert');

        // Customer poll sees the admin reply and marks it read by the customer.
        $poll = $this->getJson('/portal/support/chat/poll?token=' . urlencode($token) . '&after=' . $customerMessage->id);
        $poll->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.sender_type', 'admin')
            ->assertJsonPath('messages.0.body', 'We are checking with the courier now.');
        $this->assertNotNull($reply->fresh()->read_at, 'customer poll marks staff messages read');

        // Reload (state) returns both sides of the conversation.
        $this->getJson('/portal/support/chat/state?token=' . urlencode($token))
            ->assertOk()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.1.sender_type', 'admin');

        // Close / reopen.
        $this->actingAs($admin)->post('/portal/admin/support-chat/' . $conversation->id . '/close')->assertRedirect();
        $this->assertSame('closed', $conversation->fresh()->status);
        $this->actingAs($admin)->post('/portal/admin/support-chat/' . $conversation->id . '/reopen')->assertRedirect();
        $this->assertSame('open', $conversation->fresh()->status);

        // Closing a thread and posting a new customer message reopens it.
        $this->actingAs($admin)->post('/portal/admin/support-chat/' . $conversation->id . '/close')->assertRedirect();
        $this->postJson('/portal/support/chat/send', [
            'message' => 'It is still stuck.', 'token' => $token, 'name' => 'Jane Guest', 'email' => 'jane@example.com',
        ])->assertOk();
        $this->assertSame('open', $conversation->fresh()->status);
    }

    public function test_support_chat_inbox_guard_allows_staff_and_blocks_customers_and_guests(): void
    {
        $conversation = $this->seedConversation();
        $customer = $this->customer();
        $officer = User::factory()->create(['role' => 'officer', 'is_active' => true]);

        $this->get('/portal/admin/support-chat')->assertRedirect();
        $this->actingAs($customer)->get('/portal/admin/support-chat')->assertForbidden();
        $this->actingAs($customer)->post('/portal/admin/support-chat/' . $conversation->id . '/reply', ['body' => 'nope'])->assertForbidden();
        $this->actingAs($officer)->get('/portal/admin/support-chat')->assertOk()->assertSee('CHAT-' . $conversation->id);
        $this->actingAs($officer)->get('/portal/admin/support-chat/' . $conversation->id)->assertOk();
    }

    public function test_logged_in_customer_chat_reuses_account_conversation(): void
    {
        $customer = $this->customer();
        $this->configureBot();

        $first = $this->actingAs($customer)->postJson('/portal/support/chat/send', ['message' => 'Hello from my account.']);
        $first->assertOk()->assertJson(['created' => true]);
        $conversation = SupportConversation::firstOrFail();
        $this->assertSame($customer->id, $conversation->user_id);
        $this->assertSame($customer->name, $conversation->guest_name);
        $this->assertSame($customer->email, $conversation->guest_email);

        // A fresh browser (new token) falls back to the signed-in customer's latest conversation.
        $second = $this->actingAs($customer)->postJson('/portal/support/chat/send', ['message' => 'Following up.']);
        $second->assertOk()->assertJson(['created' => false]);
        $this->assertSame(1, SupportConversation::count());
        $this->assertSame(2, SupportMessage::count());
        $this->actingAs($customer)->getJson('/portal/support/chat/state')
            ->assertOk()
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonCount(2, 'messages');
    }

    // ------------------------------------------------------------------
    // 5. Telegram support chat commands
    // ------------------------------------------------------------------

    public function test_telegram_chats_chat_replychat_and_incoming_message_alert(): void
    {
        $this->configureBot();
        $conversation = $this->seedConversation([
            'guest_name' => 'Jane Guest',
            'guest_email' => 'jane@example.com',
            'tracking_number' => '281397569145',
            'subject' => 'Where is my parcel?',
        ]);
        $customerMessage = SupportMessage::where('sender_type', 'customer')->firstOrFail();
        $this->admin();

        // Simulate an incoming customer message through the real public endpoint → auto ops alert.
        $incoming = $this->postJson('/portal/support/chat/send', [
            'message' => 'Is anyone there?',
            'token' => $conversation->token,
            'name' => 'Jane Guest',
            'email' => 'jane@example.com',
        ]);
        $incoming->assertOk();
        $alerts = array_values(array_filter($this->sentTexts(), fn ($t) => str_contains($t, '💬 New support message')));
        $this->assertCount(1, $alerts, 'incoming customer chat message sends one direct ops alert');
        $this->assertStringContainsString('CHAT-' . $conversation->id, $alerts[0]);
        $this->assertStringContainsString('Is anyone there?', $alerts[0]);
        $this->assertStringContainsString('/portal/admin/support-chat/' . $conversation->id, $alerts[0]);

        // /chats — recent conversations with chatview:<id> inline buttons.
        $this->postUpdate($this->messageUpdate(6101, '/chats'))->assertOk();
        $keyboard = $this->inlineKeyboardFromLastSend();
        $this->assertNotNull($keyboard, '/chats must send inline buttons');
        $callbacks = [];
        foreach ($keyboard as $row) {
            foreach ($row as $button) {
                $callbacks[] = $button['callback_data'] ?? '';
            }
        }
        $this->assertContains('chatview:' . $conversation->id, $callbacks);
        $chatsText = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'Recent support chats'));
        $this->assertNotNull($chatsText);
        $this->assertStringContainsString('Jane Guest', $chatsText);
        $this->assertStringContainsString('281397569145', $chatsText);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 6101, 'handler' => 'command:chats']);

        // /chat <id> — thread + inline Reply prompt.
        $this->postUpdate($this->messageUpdate(6102, '/chat ' . $conversation->id))->assertOk();
        $threadText = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'Support chat #' . $conversation->id));
        $this->assertNotNull($threadText);
        $this->assertStringContainsString('My parcel has not moved in three days.', $threadText);
        $this->assertStringContainsString('Is anyone there?', $threadText);
        $this->assertStringContainsString('Reply: /replychat ' . $conversation->id, $threadText);
        $keyboard = $this->inlineKeyboardFromLastSend();
        $callbacks = [];
        foreach ($keyboard as $row) {
            foreach ($row as $button) {
                $callbacks[] = $button['callback_data'] ?? '';
            }
        }
        $this->assertContains('chatview:reply:' . $conversation->id, $callbacks);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 6102, 'handler' => 'command:chat']);

        // chatview:<id> callback re-sends the thread; chatview:reply:<id> explains /replychat.
        $this->postUpdate($this->callbackUpdate(6103, 'chatview:' . $conversation->id))->assertOk();
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 6103, 'handler' => 'callback:chatview']);
        $this->postUpdate($this->callbackUpdate(6104, 'chatview:reply:' . $conversation->id))->assertOk();
        $replyPrompt = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'Reply to support chat #' . $conversation->id));
        $this->assertNotNull($replyPrompt);
        $this->assertStringContainsString('/replychat ' . $conversation->id, $replyPrompt);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 6104, 'handler' => 'callback:chatview']);

        // /replychat <id> <text> — stores admin message, marks read, emails, no ops alert.
        $alertsBefore = count(array_filter($this->sentTexts(), fn ($t) => str_contains($t, '💬 New support message')));
        $this->postUpdate($this->messageUpdate(6105, '/replychat ' . $conversation->id . ' We are on it — checking now.'))->assertOk();
        $reply = SupportMessage::where('sender_type', 'admin')->firstOrFail();
        $this->assertSame('We are on it — checking now.', $reply->body);
        $this->assertNull($reply->sender_id);
        $this->assertNotNull($customerMessage->fresh()->read_at);
        $this->assertSame('open', $conversation->fresh()->status);
        $confirm = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'Reply sent to Jane Guest'));
        $this->assertNotNull($confirm);
        $this->assertStringContainsString('CHAT-' . $conversation->id, $confirm);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 6105, 'handler' => 'command:replychat']);
        $this->assertSame($alertsBefore, count(array_filter($this->sentTexts(), fn ($t) => str_contains($t, '💬 New support message'))), 'admin reply must not send an ops alert');
        $this->assertDatabaseHas('email_logs', ['recipient' => 'jane@example.com', 'template_code' => 'support_chat_reply']);

        // /chatreply alias.
        $this->postUpdate($this->messageUpdate(6106, '/chatreply ' . $conversation->id . ' Second reply from Telegram.'))->assertOk();
        $this->assertSame(2, SupportMessage::where('sender_type', 'admin')->count());
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 6106, 'handler' => 'command:chatreply']);

        // Customer poll sees the Telegram admin replies.
        $this->getJson('/portal/support/chat/poll?token=' . urlencode($conversation->token) . '&after=' . $customerMessage->id)
            ->assertOk()
            ->assertJsonCount(3, 'messages');

        // /help lists the new chat + invalidation commands and still fits one message.
        $this->postUpdate($this->messageUpdate(6107, '/help'))->assertOk();
        $help = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'FedEx ops bot'));
        $this->assertNotNull($help);
        foreach (['/chats', '/chat <id>', '/replychat', '/chatreply', '/invalidate', '/void', '/restore', 'Support chat', 'Invalidating shipments'] as $needle) {
            $this->assertStringContainsString($needle, $help, 'help must mention ' . $needle);
        }
    }

    public function test_telegram_support_alert_reply_button_prompt_flow(): void
    {
        $this->configureBot();
        $conversation = $this->seedConversation([
            'guest_name' => 'Scott Ronkle',
            'guest_email' => 'kalyn.mickle@yahoo.com',
            'subject' => 'Hi',
        ]);
        $this->admin();

        // Incoming customer message → arranged Telegram alert with a Reply button.
        $this->postJson('/portal/support/chat/send', [
            'message' => 'Hi',
            'token' => $conversation->token,
            'name' => 'Scott Ronkle',
            'email' => 'kalyn.mickle@yahoo.com',
        ])->assertOk();

        $alert = collect($this->sentTexts())->first(fn ($t) => str_contains($t, '💬 New support message'));
        $this->assertNotNull($alert);
        foreach ([
            '💬 New support message — CHAT-' . $conversation->id,
            'Customer: Scott Ronkle <kalyn.mickle@yahoo.com>',
            'Subject: Hi',
            'Message: Hi',
            'IP:',
            'Location:',
            'Admin: http://localhost/portal/admin/support-chat/' . $conversation->id,
            'Reply from Telegram: /replychat ' . $conversation->id . ' <message>',
        ] as $needle) {
            $this->assertStringContainsString($needle, $alert);
        }

        $callbacks = [];
        foreach ($this->inlineKeyboardFromLastSend() ?? [] as $row) {
            foreach ($row as $button) {
                $callbacks[] = $button['callback_data'] ?? '';
                if (($button['callback_data'] ?? '') === 'chatview:reply:' . $conversation->id) {
                    $this->assertSame('💬 Reply', $button['text'] ?? '');
                }
            }
        }
        $this->assertContains('chatview:reply:' . $conversation->id, $callbacks, 'alert must carry an inline Reply button');

        // Tapping Reply prompts for the next message — no command to type.
        $this->postUpdate($this->callbackUpdate(6201, 'chatview:reply:' . $conversation->id))->assertOk();
        $prompt = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'Type your reply now'));
        $this->assertNotNull($prompt, 'Reply button must prompt for the reply text');
        $this->assertStringContainsString('/replychat ' . $conversation->id, $prompt);

        // The next plain message becomes the staff reply.
        $this->postUpdate($this->messageUpdate(6202, 'Hello Scott, we are on it.'))->assertOk();
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 6202, 'handler' => 'message:chat_reply_prompt']);
        $reply = SupportMessage::where('sender_type', 'admin')->latest('id')->first();
        $this->assertNotNull($reply);
        $this->assertSame('Hello Scott, we are on it.', $reply->body);
        $confirm = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'Reply sent to Scott Ronkle'));
        $this->assertNotNull($confirm);

        // /cancel abandons a fresh prompt; the following plain text sends nothing.
        $this->postUpdate($this->callbackUpdate(6203, 'chatview:reply:' . $conversation->id))->assertOk();
        $this->postUpdate($this->messageUpdate(6204, '/cancel'))->assertOk();
        $this->postUpdate($this->messageUpdate(6205, 'This must not be delivered.'))->assertOk();
        $this->assertDatabaseMissing('support_messages', ['body' => 'This must not be delivered.']);
    }

    public function test_support_chat_config_endpoint_for_assistant_lazy_load(): void
    {
        $this->getJson('/portal/support/chat/config')
            ->assertOk()
            ->assertJsonStructure([
                'endpoints' => ['state', 'send', 'poll', 'ticket'],
                'csrf',
                'token',
                'responseHours',
                'i18n' => ['chat', 'contact'],
            ])
            ->assertJsonPath('endpoints.state', 'http://localhost/portal/support/chat/state');
    }

    public function test_support_chat_config_token_falls_back_to_cookie(): void
    {
        $conversation = $this->seedConversation();

        // A fresh session (new page/reload) still re-attaches the guest to
        // their existing thread via the long-lived cookie token. (Plain GET:
        // JSON test requests do not carry cookies without credentials.)
        $response = $this->withCookie(SupportChatService::COOKIE, $conversation->token)
            ->get('/portal/support/chat/config')
            ->assertOk();

        $this->assertSame($conversation->token, json_decode($response->getContent(), true)['token'] ?? null);
    }

    public function test_chat_retention_cache_mobile_nav_and_smartbanner_guards(): void
    {
        // Chat retention: history is cached locally and hydrated on boot so
        // the thread survives navigation/reloads while state refreshes.
        $chat = (string) file_get_contents(public_path('portal-assets/support-chat.js'));
        $this->assertStringContainsString('fedex_support_chat_cache_v1', $chat);
        $this->assertStringContainsString('function persistCache()', $chat);
        $this->assertStringContainsString('function hydrateCache()', $chat);

        // Bridge: fxg-header mobile nav replication + continuity greeting.
        $bridge = (string) file_get_contents(public_path('portal-assets/fedex-bridge.js'));
        foreach (['fxg-nav--mobile-menu-open', '#fxg-mobile-menu-btn', 'fxg-nav--search-open', 'fxg-dropdown__item--open', 'fxg-overlay', 'Welcome back'] as $needle) {
            $this->assertStringContainsString($needle, $bridge, $needle);
        }

        // PWA: no custom install banner; the FedEx smart banner VIEW button
        // triggers our own app install instead.
        $pwa = (string) file_get_contents(public_path('portal-assets/pwa.js'));
        $this->assertStringNotContainsString('showInstallBanner', $pwa);
        $this->assertStringNotContainsString('pwa-install-banner', $pwa);
        $this->assertStringContainsString('fxg-smartbanner__view', $pwa);
    }

    // ------------------------------------------------------------------
    // 6. Telegram /invalidate, /void, /restore (guarded)
    // ------------------------------------------------------------------

    public function test_invalidate_void_and_restore_commands_are_guarded_and_work_when_service_exists(): void
    {
        $this->configureBot();
        $serviceClass = 'App\\Services\\ShipmentInvalidationService';

        if (! class_exists($serviceClass) || ! method_exists($serviceClass, 'invalidate')) {
            // Ship-ops not deployed: the bot must reply helpfully instead of crashing.
            $this->postUpdate($this->messageUpdate(7101, '/invalidate 281397569145'))->assertOk();
            $text = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'not available') || str_contains($t, 'not be invalidated'));
            $this->assertNotNull($text, 'missing class must produce a helpful reply');
            $this->assertDatabaseHas('telegram_updates', ['update_id' => 7101, 'handler' => 'command:invalidate']);

            return;
        }

        $shipment = $this->makeShipment('281397569145');

        // /invalidate <tracking> [reason].
        $this->postUpdate($this->messageUpdate(7101, '/invalidate 281397569145 duplicate label'))->assertOk();
        $shipment->refresh();
        $this->assertNotNull($shipment->invalidated_at);
        $this->assertSame('cancelled', $shipment->status);
        $this->assertSame('duplicate label', $shipment->invalidated_reason);
        $invalidText = collect($this->sentTexts())->first(fn ($t) => str_contains($t, '281397569145') && str_contains($t, 'invalidated'));
        $this->assertNotNull($invalidText, '/invalidate must reply with the result');
        $this->assertStringContainsString('duplicate label', $invalidText);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 7101, 'handler' => 'command:invalidate']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shipment.invalidated', 'subject_id' => $shipment->id]);

        // /restore <tracking>.
        $this->postUpdate($this->messageUpdate(7102, '/restore 281397569145'))->assertOk();
        $shipment->refresh();
        $this->assertNull($shipment->invalidated_at);
        $this->assertSame('label_created', $shipment->status);
        $restoredText = collect($this->sentTexts())->first(fn ($t) => str_contains($t, '281397569145') && str_contains($t, 'restored'));
        $this->assertNotNull($restoredText, '/restore must reply with the result');
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 7102, 'handler' => 'command:restore']);

        // /void alias calls the same service.
        $second = $this->makeShipment('555566667777');
        $this->postUpdate($this->messageUpdate(7103, '/void 555566667777 customer asked'))->assertOk();
        $second->refresh();
        $this->assertNotNull($second->invalidated_at);
        $this->assertSame('cancelled', $second->status);
        $voidText = collect($this->sentTexts())->first(fn ($t) => str_contains($t, '555566667777') && str_contains($t, 'voided'));
        $this->assertNotNull($voidText, '/void must reply with the result');
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 7103, 'handler' => 'command:void']);

        // Unknown tracking → clear "not found" message, nothing changed.
        $this->postUpdate($this->messageUpdate(7104, '/invalidate 999999999999'))->assertOk();
        $missing = collect($this->sentTexts())->first(fn ($t) => str_contains($t, "couldn't find a shipment with tracking number"));
        $this->assertNotNull($missing);

        // Missing arguments show usage.
        $this->postUpdate($this->messageUpdate(7105, '/invalidate'))->assertOk();
        $usage = collect($this->sentTexts())->first(fn ($t) => str_contains($t, 'Usage: /invalidate'));
        $this->assertNotNull($usage);
    }

    public function test_existing_reply_ticket_command_still_works_for_support_tickets(): void
    {
        $this->configureBot();
        $ticket = SupportTicket::create([
            'name' => 'Ticket Customer',
            'email' => 'ticket@example.com',
            'subject' => 'Ticket needs a reply',
            'message' => 'Please help.',
            'status' => 'open',
            'priority' => 'normal',
        ]);
        TicketMessage::create([
            'ticket_id' => $ticket->id,
            'sender_role' => 'customer',
            'body' => 'Please help.',
        ]);

        $this->postUpdate($this->messageUpdate(7201, '/reply ' . $ticket->id . ' We are checking this.'))->assertOk();

        $this->assertDatabaseHas('ticket_messages', ['ticket_id' => $ticket->id, 'body' => 'We are checking this.']);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 7201, 'handler' => 'command:reply']);
    }
}
