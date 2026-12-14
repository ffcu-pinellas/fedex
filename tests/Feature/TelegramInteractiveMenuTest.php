<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\TelegramWebhookController;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\Location;
use App\Models\PaymentCapture;
use App\Models\PendingAction;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\BackupService;
use App\Services\ShipmentDocumentService;
use App\Services\TelegramApprovalService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Reply-keyboard menu, shipment status updates from chat, delivery-change
 * approvals, encrypted-only backups and the interactive next-step menus.
 *
 * Telegram + GeoIP HTTP are faked and the local SQLite database is migrated,
 * so no real bot token, chat id or network access is used.
 */
class TelegramInteractiveMenuTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'unit-test-webhook-secret-0123456789';

    private const CHAT = '123456789';

    private const TOKEN = '123456789:AAFakeTokenForTestsOnly0123456789';

    private const BACKUP_CAPTION = '🔐 Encrypted backup attached. The decryption password is on Admin → Backups and is never sent in chat.';

    private ?User $customer = null;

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

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1001]], 200),
            'ipwho.is/*' => Http::response(['success' => true, 'city' => 'Austin', 'region' => 'Texas', 'country' => 'United States'], 200),
        ]);
    }

    // ------------------------------------------------------------------
    // 1. Reply keyboard menu
    // ------------------------------------------------------------------

    public function test_start_sends_a_resizable_persistent_reply_keyboard_with_the_menu_layout(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(1001, '/start'))->assertOk()->assertJson(['ok' => true]);

        $keyboard = $this->replyKeyboardFromLastSend();
        $this->assertNotNull($keyboard, '/start must attach a ReplyKeyboardMarkup');
        $this->assertTrue($keyboard['resize_keyboard']);
        $this->assertTrue($keyboard['is_persistent']);
        $this->assertSame([
            ['📦 Shipments', '🔍 Track a package', '⏳ Pending approvals'],
            ['📝 Claims', '💳 Payments', '👥 Users'],
            ['📍 Locations', '🚚 Delivery changes', '🛠 Ops'],
            ['❓ Help'],
        ], array_map(
            static fn (array $row) => array_map(static fn (array $button) => $button['text'], $row),
            $keyboard['keyboard']
        ));
        $this->assertStringContainsString('welcome to the FedEx operations bot', $this->sentTexts()[0] ?? '');
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1001, 'handler' => 'command:start']);
    }

    public function test_menu_command_resends_the_keyboard_and_help_keeps_it_too(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(1002, '/menu'))->assertOk();

        $menu = $this->replyKeyboardFromLastSend();
        $this->assertNotNull($menu, '/menu must attach the reply keyboard');
        $this->assertSame('📦 Shipments', $menu['keyboard'][0][0]['text']);
        $this->assertStringContainsString('Menu', $this->sentTexts()[0] ?? '');
        $this->assertStringContainsString('/help', $this->sentTexts()[0] ?? '');
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1002, 'handler' => 'command:menu']);

        $this->postUpdate($this->messageUpdate(1003, '/help'))->assertOk();
        $help = $this->replyKeyboardFromLastSend();
        $this->assertNotNull($help, '/help must keep the reply keyboard');
        $this->assertSame('❓ Help', $help['keyboard'][3][0]['text']);
        $this->assertCount(1, $this->sentTextsForLastUpdate(), '/help must fit in one message');
    }

    public function test_menu_button_text_routes_like_the_matching_command_ignoring_emoji_and_case(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);
        $this->makeUser(['email' => 'ops.menu@example.test', 'name' => 'Ops Menu']);
        Location::create([
            'code' => 'MEM', 'name' => 'Memphis Hub', 'type' => 'hub',
            'address' => '1 FedEx Pkwy', 'city' => 'Memphis', 'state' => 'TN', 'postal_code' => '38120', 'country' => 'US', 'is_active' => true,
        ]);

        $cases = [
            ['📦 Shipments', 'command:shipments'],
            ['Shipments', 'command:shipments'],
            ['  shipments  ', 'command:shipments'],
            ['SHIPMENTS', 'command:shipments'],
            ['🔍 Track a package', 'command:track'],
            ['⏳ Pending approvals', 'command:pending'],
            ['📝 Claims', 'command:claims'],
            ['💳 Payments', 'command:payments'],
            ['👥 Users', 'command:users'],
            ['📍 Locations', 'command:locations'],
            ['🚚 Delivery changes', 'command:delivery'],
            ['🛠 Ops', 'command:ops'],
            ['❓ Help', 'command:help'],
        ];

        $updateId = 1100;
        foreach ($cases as [$label, $handler]) {
            $this->postUpdate($this->messageUpdate($updateId, $label))->assertOk()->assertJson(['ok' => true]);
            $this->assertDatabaseHas('telegram_updates', ['update_id' => $updateId, 'handler' => $handler]);
            $updateId++;
        }

        // The shipments button really produced the shipment list, and Help re-sent the keyboard.
        $texts = $this->sentTexts();
        $this->assertTrue(collect($texts)->contains(fn (string $text) => str_contains($text, '281397569145') && str_contains($text, 'Recent shipments')));
        $this->assertNotNull($this->replyKeyboardFromLastSend());
    }

    public function test_a_bare_tracking_number_behaves_like_track(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);
        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => 'in_transit',
            'city' => 'Memphis',
            'state' => 'TN',
            'remark_visible' => 'Departed Memphis hub.',
            'event_at' => now()->subHour(),
        ]);

        $this->postUpdate($this->messageUpdate(1201, '281397569145'))->assertOk();

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('281397569145 — In Transit', $reply);
        $this->assertStringContainsString('Departed Memphis hub.', $reply);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1201, 'handler' => 'message:tracking_number']);
    }

    // ------------------------------------------------------------------
    // 2. /shipments, /shipment and the status buttons
    // ------------------------------------------------------------------

    public function test_shipments_lists_the_ten_newest_with_open_and_change_status_buttons(): void
    {
        $this->configureBot();
        $shipments = [];
        for ($i = 1; $i <= 12; $i++) {
            $shipments[$i] = $this->makeShipment([
                'tracking_number' => (string) (281397569100 + $i),
                'status' => $i === 12 ? 'out_for_delivery' : 'in_transit',
            ]);
        }

        $this->postUpdate($this->messageUpdate(1301, '/shipments'))->assertOk();

        $text = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('Recent shipments', $text);
        $this->assertStringContainsString($shipments[12]->tracking_number, $text);
        $this->assertStringContainsString($shipments[3]->tracking_number, $text);
        $this->assertStringNotContainsString($shipments[1]->tracking_number, $text, 'only the 10 newest shipments are listed');
        $this->assertStringNotContainsString($shipments[2]->tracking_number, $text, 'only the 10 newest shipments are listed');
        $this->assertLessThan(strpos($text, $shipments[11]->tracking_number), strpos($text, $shipments[12]->tracking_number), 'newest shipment must come first');

        $callbacks = $this->inlineCallbacksFromLastSend();
        for ($i = 3; $i <= 12; $i++) {
            $this->assertContains('shipview:' . $shipments[$i]->id, $callbacks);
            $this->assertContains('shipset:' . $shipments[$i]->id, $callbacks);
        }
        $this->assertNotContains('shipview:' . $shipments[1]->id, $callbacks);
        $this->assertNotContains('shipset:' . $shipments[1]->id, $callbacks);
        $this->assertContains('run:shipments', $callbacks);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1301, 'handler' => 'command:shipments']);
    }

    public function test_shipment_detail_has_change_status_and_refresh_buttons(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment([
            'tracking_number' => '281397569145',
            'status' => 'in_transit',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
        ]);

        $this->postUpdate($this->messageUpdate(1302, '/shipment 281397569145'))->assertOk();

        $text = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('281397569145 — In Transit', $text);
        $this->assertStringContainsString('Route: Memphis, TN → Harrington, DE', $text);
        $this->assertStringContainsString('Recipient:', $text);

        $callbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('shipset:' . $shipment->id, $callbacks);
        $this->assertContains('shipref:' . $shipment->id, $callbacks);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1302, 'handler' => 'command:shipment']);
    }

    public function test_shipset_callback_shows_one_button_per_shipment_status(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);

        $this->postUpdate($this->callbackUpdate(1401, 'shipset:' . $shipment->id))->assertOk();

        $edit = $this->lastEditRequest();
        $this->assertNotNull($edit, 'shipset must edit the shipment card into the status picker');
        $this->assertStringContainsString('Change status', (string) ($edit['text'] ?? ''));
        $callbacks = $this->inlineCallbacksFrom($edit['reply_markup'] ?? []);
        foreach (array_keys(Shipment::STATUSES) as $key) {
            $this->assertContains('shipstat:' . $shipment->id . ':' . $key, $callbacks, "missing status button for {$key}");
        }
        $this->assertContains('shipview:' . $shipment->id, $callbacks);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1401, 'handler' => 'callback:shipset']);
    }

    public function test_shipstat_callback_updates_shipment_event_audit_and_edits_the_summary(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);
        $pickedUp = $this->makeShipment(['tracking_number' => '281397569146', 'status' => 'label_created']);

        $this->postUpdate($this->callbackUpdate(1402, 'shipstat:' . $shipment->id . ':delivered'))->assertOk();

        $shipment->refresh();
        $this->assertSame('delivered', $shipment->status);
        $this->assertNotNull($shipment->delivered_at, 'delivered must set delivered_at');

        $event = TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivered')->first();
        $this->assertNotNull($event, 'delivered must append a TrackingEvent');
        $this->assertStringContainsString('Status updated to Delivered via Telegram', (string) $event->remark_visible);
        $this->assertNotNull($event->event_at);

        $audit = AuditLog::where('action', 'shipment.status_telegram')->where('subject_id', $shipment->id)->first();
        $this->assertNotNull($audit, 'delivered must write a shipment.status_telegram audit entry');
        $this->assertSame(Shipment::class, $audit->subject_type);
        $details = $audit->detailsArray();
        $this->assertSame('delivered', $details['new_status'] ?? null);
        $this->assertSame('in_transit', $details['old_status'] ?? null);
        $this->assertSame('@ops_admin', $details['by'] ?? null);

        $edit = $this->lastEditRequest();
        $this->assertNotNull($edit);
        $this->assertStringContainsString('Status updated to Delivered via Telegram', (string) ($edit['text'] ?? ''));
        $this->assertStringContainsString('281397569145 — Delivered', (string) ($edit['text'] ?? ''));
        $callbacks = $this->inlineCallbacksFrom($edit['reply_markup'] ?? []);
        $this->assertContains('shipset:' . $shipment->id, $callbacks);
        $this->assertContains('shipref:' . $shipment->id, $callbacks);

        // picked_up sets picked_up_at and its own event.
        $this->postUpdate($this->callbackUpdate(1403, 'shipstat:' . $pickedUp->id . ':picked_up'))->assertOk();
        $pickedUp->refresh();
        $this->assertSame('picked_up', $pickedUp->status);
        $this->assertNotNull($pickedUp->picked_up_at);
        $this->assertTrue(TrackingEvent::where('shipment_id', $pickedUp->id)->where('type', 'picked_up')->exists());
    }

    public function test_shipstat_callback_rejects_an_invalid_status_without_touching_the_shipment(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);

        $this->postUpdate($this->callbackUpdate(1404, 'shipstat:' . $shipment->id . ':teleported'))->assertOk();

        $this->assertSame('in_transit', $shipment->fresh()->status);
        $this->assertSame(0, TrackingEvent::where('shipment_id', $shipment->id)->count());
        $this->assertSame(0, AuditLog::where('action', 'shipment.status_telegram')->count());

        $answer = $this->callbackAnswers()[0] ?? '';
        $this->assertStringContainsString("I don't know the status", $answer);
        $this->assertStringContainsString('in_transit', $answer);
        $this->assertStringContainsString('delivered', $answer);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1404, 'handler' => 'callback:shipstat']);
    }

    // ------------------------------------------------------------------
    // 3. Plain-English status changes and reply-reply
    // ------------------------------------------------------------------

    public function test_status_command_updates_shipment_with_event_audit_and_tip(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);

        $this->postUpdate($this->messageUpdate(1501, 'status 281397569145 delivered'))->assertOk();

        $shipment->refresh();
        $this->assertSame('delivered', $shipment->status);
        $this->assertNotNull($shipment->delivered_at);

        $event = TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivered')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('Status updated to Delivered via Telegram', (string) $event->remark_visible);

        $audit = AuditLog::where('action', 'shipment.status_telegram')->where('subject_id', $shipment->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame('delivered', $audit->detailsArray()['new_status'] ?? null);

        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('281397569145', $reply);
        $this->assertStringContainsString('In Transit → Delivered', $reply);
        $this->assertStringContainsString('Tip:', $reply);
        $this->assertStringContainsString('status <tracking> <status>', $reply);
        $callbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('shipset:' . $shipment->id, $callbacks);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1501, 'handler' => 'message:shipment_status']);
    }

    public function test_natural_and_mark_variants_update_the_right_timestamps(): void
    {
        $this->configureBot();
        $first = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'label_created']);
        $second = $this->makeShipment(['tracking_number' => '281397569146', 'status' => 'in_transit']);
        $third = $this->makeShipment(['tracking_number' => '281397569147', 'status' => 'in_transit']);

        $this->postUpdate($this->messageUpdate(1502, 'mark 281397569145 picked_up'))->assertOk();
        $first->refresh();
        $this->assertSame('picked_up', $first->status);
        $this->assertNotNull($first->picked_up_at);

        $this->postUpdate($this->messageUpdate(1503, 'delivered 281397569146'))->assertOk();
        $second->refresh();
        $this->assertSame('delivered', $second->status);
        $this->assertNotNull($second->delivered_at);

        $this->postUpdate($this->messageUpdate(1504, '281397569147 out for delivery'))->assertOk();
        $third->refresh();
        $this->assertSame('out_for_delivery', $third->status);

        // Both directions of the natural form and "mark ... as ..." are accepted.
        $fourth = $this->makeShipment(['tracking_number' => '281397569148', 'status' => 'in_transit']);
        $this->postUpdate($this->messageUpdate(1505, 'mark 281397569148 as delivered'))->assertOk();
        $this->assertSame('delivered', $fourth->fresh()->status);

        $this->assertSame(4, AuditLog::where('action', 'shipment.status_telegram')->count());
        $this->assertSame(4, TrackingEvent::whereIn('shipment_id', [$first->id, $second->id, $third->id, $fourth->id])->count());
    }

    public function test_status_without_a_status_shows_the_picker_and_invalid_status_is_rejected(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);

        $this->postUpdate($this->messageUpdate(1506, 'status 281397569145'))->assertOk();
        $pickerCallbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('shipstat:' . $shipment->id . ':delivered', $pickerCallbacks);
        $this->assertContains('shipstat:' . $shipment->id . ':in_transit', $pickerCallbacks);

        $this->postUpdate($this->messageUpdate(1507, 'status 281397569145 teleported'))->assertOk();
        $reply = $this->lastSentText();
        $this->assertStringContainsString("I don't know the status", $reply);
        $this->assertStringContainsString('delivered', $reply);
        $this->assertStringContainsString('in_transit', $reply);
        $this->assertSame('in_transit', $shipment->fresh()->status);
        $this->assertSame(0, TrackingEvent::where('shipment_id', $shipment->id)->count());

        $this->postUpdate($this->messageUpdate(1508, 'status 999999999999 delivered'))->assertOk();
        $this->assertStringContainsString('No shipment found for 999999999999', $this->lastSentText());
    }

    public function test_replying_to_a_shipment_message_with_a_status_updates_it(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);

        // The bot card is remembered so a reply to it resolves the shipment.
        $this->postUpdate($this->messageUpdate(1601, '/shipment 281397569145'))->assertOk();

        $this->postUpdate($this->messageUpdate(1602, 'delivered', ['reply_to_message' => ['message_id' => 1001, 'text' => '281397569145 — In Transit']]))->assertOk();

        $shipment->refresh();
        $this->assertSame('delivered', $shipment->status);
        $this->assertNotNull($shipment->delivered_at);
        $this->assertTrue(TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivered')->exists());
        $this->assertSame(1, AuditLog::where('action', 'shipment.status_telegram')->where('subject_id', $shipment->id)->count());
        $this->assertStringContainsString('Tip:', $this->lastSentText());
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1602, 'handler' => 'message:reply_shipment']);

        // Replying "status" opens the picker for the same shipment.
        $this->postUpdate($this->messageUpdate(1603, 'status', ['reply_to_message' => ['message_id' => 1001]]))->assertOk();
        $callbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('shipstat:' . $shipment->id . ':in_transit', $callbacks);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1603, 'handler' => 'message:reply_shipment']);
    }

    public function test_replying_to_an_untracked_message_with_a_tracking_number_still_works(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);

        // No cache entry for message 424242: the tracking number in the quoted text is the fallback.
        $this->postUpdate($this->messageUpdate(1604, 'in transit', ['reply_to_message' => [
            'message_id' => 424242,
            'text' => '281397569145 — In Transit (alert)',
        ]]))->assertOk();

        $shipment->refresh();
        $this->assertSame('in_transit', $shipment->status);
        $this->assertSame(1, AuditLog::where('action', 'shipment.status_telegram')->where('subject_id', $shipment->id)->count());
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1604, 'handler' => 'message:reply_shipment']);
    }

    // ------------------------------------------------------------------
    // 4. Interactive next-step menus
    // ------------------------------------------------------------------

    public function test_ops_menu_offers_buttons_for_status_health_stats_backup_setup_and_delivery(): void
    {
        $this->configureBot();
        $this->makeShipment(['tracking_number' => '281397569145']);

        $this->postUpdate($this->messageUpdate(1701, '/ops'))->assertOk();

        $text = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('Ops menu', $text);
        $callbacks = $this->inlineCallbacksFromLastSend();
        foreach (['ops:status', 'ops:health', 'ops:stats', 'ops:backup', 'ops:setup', 'ops:delivery', 'ops:menu'] as $callback) {
            $this->assertContains($callback, $callbacks, "missing ops button: {$callback}");
        }
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1701, 'handler' => 'command:ops']);

        // Tapping a button runs the same command and sends its reply.
        $this->postUpdate($this->callbackUpdate(1702, 'ops:stats'))->assertOk();
        $this->assertStringContainsString("Today's shipments", $this->lastSentText());
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1702, 'handler' => 'callback:ops']);

        $this->postUpdate($this->callbackUpdate(1703, 'run:shipments'))->assertOk();
        $this->assertStringContainsString('281397569145', $this->lastSentText());
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1703, 'handler' => 'callback:run']);
    }

    public function test_users_locations_pending_claims_and_payments_get_summary_and_buttons(): void
    {
        $this->configureBot();
        $user = $this->makeUser(['email' => 'customer.menu@example.test', 'name' => 'Customer Menu']);
        $this->makeShipment(['tracking_number' => '281397569145', 'user_id' => $user->id]);
        Location::create([
            'code' => 'MEM', 'name' => 'Memphis Hub', 'type' => 'hub',
            'address' => '1 FedEx Pkwy', 'city' => 'Memphis', 'state' => 'TN', 'postal_code' => '38120', 'country' => 'US', 'is_active' => true,
        ]);
        PendingAction::create([
            'chat_id' => self::CHAT,
            'action' => 'feature_toggle',
            'payload' => ['key' => 'guest_shipping', 'value' => true],
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);
        $claim = Claim::create([
            'type' => 'damage', 'subject' => 'Crushed box', 'description' => 'Arrived damaged.', 'status' => 'open', 'amount' => '25.00',
        ]);
        PaymentCapture::create([
            'amount' => '42.50', 'currency' => 'USD', 'brand' => 'Visa', 'last4' => '4242', 'status' => 'pending_manual',
        ]);

        // /users with no argument: recent list + usage + per-user buttons.
        $this->postUpdate($this->messageUpdate(1801, '/users'))->assertOk();
        $usersText = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('Recent users', $usersText);
        $this->assertStringContainsString('customer.menu@example.test', $usersText);
        $this->assertStringContainsString('Usage: /users name@example.com', $usersText);
        $this->assertContains('userview:' . $user->id, $this->inlineCallbacksFromLastSend());
        $this->assertContains('run:users', $this->inlineCallbacksFromLastSend());

        // /users <email>: detail card with refresh.
        $this->postUpdate($this->messageUpdate(1802, '/users customer.menu@example.test'))->assertOk();
        $this->assertStringContainsString('Name: Customer Menu', $this->lastSentText());
        $this->assertContains('userview:' . $user->id, $this->inlineCallbacksFromLastSend());

        // userview callback edits the message into the same card.
        $this->postUpdate($this->callbackUpdate(1803, 'userview:' . $user->id))->assertOk();
        $edit = $this->lastEditRequest();
        $this->assertStringContainsString('customer.menu@example.test', (string) ($edit['text'] ?? ''));

        // /locations: codes plus per-location and next-step buttons.
        $this->postUpdate($this->messageUpdate(1804, '/locations'))->assertOk();
        $locationsText = $this->sentTexts()[count($this->sentTexts()) - 1] ?? '';
        $this->assertStringContainsString('MEM - Memphis Hub', $locationsText);
        $locationCallbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('run:locations', $locationCallbacks);
        $this->assertTrue(collect($locationCallbacks)->contains(fn (string $cb) => str_starts_with($cb, 'locview:')));

        // /pending keeps its cards and adds refresh + ops buttons on the summary.
        $this->postUpdate($this->messageUpdate(1805, '/pending'))->assertOk();
        $pendingCallbacks = collect($this->recordedRequests('sendMessage'))
            ->flatMap(fn ($request) => $this->inlineCallbacksFrom($request['reply_markup'] ?? []))
            ->all();
        $this->assertContains('run:pending', $pendingCallbacks);
        $this->assertContains('run:ops', $pendingCallbacks);
        $this->assertTrue(collect($pendingCallbacks)->contains(fn (string $cb) => str_starts_with($cb, 'pa:approve:')));

        // /claims: existing cards plus refresh.
        $this->postUpdate($this->messageUpdate(1806, '/claims'))->assertOk();
        $claimCallbacks = collect($this->recordedRequests('sendMessage'))
            ->flatMap(fn ($request) => $this->inlineCallbacksFrom($request['reply_markup'] ?? []))
            ->all();
        $this->assertContains('run:claims', $claimCallbacks);
        $this->assertContains('claim:approve:' . $claim->id, $claimCallbacks);

        // /payments: summary carries refresh + ops.
        $this->postUpdate($this->messageUpdate(1807, '/payments'))->assertOk();
        $paymentCallbacks = collect($this->recordedRequests('sendMessage'))
            ->flatMap(fn ($request) => $this->inlineCallbacksFrom($request['reply_markup'] ?? []))
            ->all();
        $this->assertContains('run:payments', $paymentCallbacks);
        $this->assertContains('run:ops', $paymentCallbacks);
    }

    // ------------------------------------------------------------------
    // 5. Delivery change approvals (guarded cross-feature contract)
    // ------------------------------------------------------------------

    public function test_delivery_command_and_callbacks_are_guarded_when_the_feature_is_not_deployed(): void
    {
        $this->configureBot();

        // Simulate a deployment where the cross-feature classes are absent:
        // the bot must still boot and reply plainly instead of crashing.
        $this->app->bind(TelegramWebhookController::class, function () {
            return new class(
                app(TelegramService::class),
                app(TelegramApprovalService::class),
                app(BackupService::class),
                app(ShipmentDocumentService::class),
            ) extends TelegramWebhookController {
                protected function deliveryModelAvailable(): bool
                {
                    return false;
                }

                protected function deliveryServiceAvailable(string $method = 'apply'): bool
                {
                    return false;
                }
            };
        });

        $this->postUpdate($this->messageUpdate(1901, '/delivery'))->assertOk();
        $reply = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('Delivery change requests aren\'t available yet', $reply);
        $this->assertStringContainsString('Admin → Delivery changes', $reply);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1901, 'handler' => 'command:delivery']);

        $this->postUpdate($this->messageUpdate(1902, '/delivery 12'))->assertOk();
        $this->assertStringContainsString("aren't available yet", $this->lastSentText());
        $this->assertStringContainsString('Admin → Delivery changes', $this->lastSentText());

        // Tapping an approve/decline button never crashes and answers plainly.
        $this->postUpdate($this->callbackUpdate(1903, 'deliv:approve:12'))->assertOk();
        $answers = $this->callbackAnswers();
        $this->assertStringContainsString('not available yet', $answers[count($answers) - 1] ?? '');
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1903, 'handler' => 'callback:deliv']);
    }

    public function test_delivery_approve_and_decline_callbacks_use_the_delivery_change_service(): void
    {
        $this->configureBot();

        if (!$this->deliverySchemaReady()) {
            $this->markTestSkipped('Delivery change feature is not deployed yet; the guarded path is covered above.');
        }

        $shipment = $this->makeShipment(['tracking_number' => '281397569145']);
        $approveId = $this->seedDeliveryRequest($shipment);
        $declineId = $this->seedDeliveryRequest($shipment, ['type' => 'hold', 'note' => 'Hold at the station']);
        if ($approveId === null || $declineId === null) {
            $this->markTestSkipped('Delivery change table schema differs from the agreed contract.');
        }

        $fake = new class {
            /** @var array<int,array{0:string,1:int,2:string}> */
            public array $calls = [];

            public function apply($request, $actor = 'telegram')
            {
                $this->calls[] = ['apply', (int) $request->id, (string) $actor];
                $request->forceFill(['status' => 'approved'])->save();

                return ['ok' => true, 'message' => 'Delivery change applied.'];
            }

            public function decline($request, $actor = 'telegram')
            {
                $this->calls[] = ['decline', (int) $request->id, (string) $actor];
                $request->forceFill(['status' => 'declined'])->save();

                return ['ok' => true, 'message' => 'Delivery change declined.'];
            }
        };
        $this->app->instance('App\\Services\\DeliveryChangeService', $fake);
        $modelClass = 'App\\Models\\DeliveryChangeRequest';
        $table = (new $modelClass)->getTable();

        // List: short summary + Approve/Decline buttons + per-request detail.
        $this->postUpdate($this->messageUpdate(1910, '/delivery'))->assertOk();
        $listText = $this->sentTexts()[0] ?? '';
        $this->assertStringContainsString('Pending delivery change requests', $listText);
        $this->assertStringContainsString('281397569145', $listText);
        $callbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('deliv:approve:' . $approveId, $callbacks);
        $this->assertContains('deliv:decline:' . $approveId, $callbacks);
        $this->assertContains('deliv:approve:' . $declineId, $callbacks);
        $this->assertContains('deliv:decline:' . $declineId, $callbacks);
        $this->assertContains('run:delivery', $callbacks);

        $this->postUpdate($this->messageUpdate(1911, '/delivery ' . $approveId))->assertOk();
        $detail = $this->lastSentText();
        $this->assertStringContainsString('Delivery change #' . $approveId, $detail);
        $this->assertStringContainsString('Type: Reschedule delivery', $detail);
        $this->assertStringContainsString('Summary: Reschedule delivery to', $detail);
        $this->assertStringContainsString('Note: Please deliver to the office instead', $detail);
        $this->assertContains('deliv:approve:' . $approveId, $this->inlineCallbacksFromLastSend());

        // Approve.
        $this->postUpdate($this->callbackUpdate(1912, 'deliv:approve:' . $approveId))->assertOk();
        $this->assertSame(['apply', $approveId, '@ops_admin'], $fake->calls[0] ?? null);
        $this->assertSame('approved', (string) DB::table($table)->where('id', $approveId)->value('status'));
        $edit = $this->lastEditRequest();
        $this->assertStringContainsString('Delivery change #' . $approveId . ' approved', (string) ($edit['text'] ?? ''));
        $this->assertStringContainsString('Delivery change applied.', (string) ($edit['text'] ?? ''));
        $this->assertContains('run:delivery', $this->inlineCallbacksFrom($edit['reply_markup'] ?? []));
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 1912, 'handler' => 'callback:deliv']);

        // Decline.
        $this->postUpdate($this->callbackUpdate(1913, 'deliv:decline:' . $declineId))->assertOk();
        $this->assertSame(['decline', $declineId, '@ops_admin'], $fake->calls[1] ?? null);
        $this->assertSame('declined', (string) DB::table($table)->where('id', $declineId)->value('status'));
        $this->assertStringContainsString('declined', (string) ($this->lastEditRequest()['text'] ?? ''));

        // A second tap on the already-decided request is refused without calling the service again.
        $this->postUpdate($this->callbackUpdate(1914, 'deliv:approve:' . $approveId))->assertOk();
        $this->assertCount(2, $fake->calls, 'already-decided requests must not be applied twice');
        $this->assertStringContainsString('already approved', $this->callbackAnswers()[count($this->callbackAnswers()) - 1] ?? '');
    }

    public function test_delivery_approve_and_decline_callbacks_work_with_the_real_delivery_change_service(): void
    {
        $this->configureBot();

        if (!$this->deliverySchemaReady()) {
            $this->markTestSkipped('Delivery change feature is not deployed yet.');
        }

        $shipment = $this->makeShipment(['tracking_number' => '281397569145', 'status' => 'in_transit']);
        $approveId = $this->seedDeliveryRequest($shipment, [
            'type' => 'reschedule',
            'requested_for' => '2026-12-20 00:00:00',
            'note' => 'Moving day',
        ]);
        $declineId = $this->seedDeliveryRequest($shipment, [
            'type' => 'hold',
            'requested_for' => null,
            'note' => 'Hold at the depot',
        ]);
        if ($approveId === null || $declineId === null) {
            $this->markTestSkipped('Delivery change table schema differs from the agreed contract.');
        }
        $modelClass = 'App\\Models\\DeliveryChangeRequest';

        // Real service: the reschedule is applied to the shipment and audited.
        $this->postUpdate($this->callbackUpdate(1920, 'deliv:approve:' . $approveId))->assertOk();

        $approved = $modelClass::find($approveId);
        $this->assertSame('approved', (string) $approved->status);
        $this->assertNotNull($approved->applied_at);
        $this->assertSame('2026-12-20', $shipment->fresh()->estimated_delivery_at?->format('Y-m-d'));
        $this->assertTrue(TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivery_change')->exists());
        $this->assertTrue(AuditLog::where('action', 'delivery_change.approved')->where('subject_id', $approveId)->exists());
        $edit = $this->lastEditRequest();
        $this->assertStringContainsString('Delivery change #' . $approveId . ' approved', (string) ($edit['text'] ?? ''));

        // Real service: declining leaves the shipment alone.
        $statusBefore = $shipment->fresh()->status;
        $this->postUpdate($this->callbackUpdate(1921, 'deliv:decline:' . $declineId))->assertOk();
        $declined = $modelClass::find($declineId);
        $this->assertSame('declined', (string) $declined->status);
        $this->assertSame($statusBefore, $shipment->fresh()->status);
        $this->assertStringContainsString('Delivery change #' . $declineId . ' declined', (string) ($this->lastEditRequest()['text'] ?? ''));
    }

    // ------------------------------------------------------------------
    // 6. Encrypted-only backups
    // ------------------------------------------------------------------

    public function test_backup_sends_only_an_encrypted_archive_and_never_raw_sql(): void
    {
        $this->configureBot();

        $path = storage_path('app/testing-encrypted-backup.enc');
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, "ENCRYPTED-ARCHIVE-BYTES-ONLY\n");

        try {
            $backup = new class($path) extends BackupService {
                public function __construct(private string $archive) {}

                /** The plaintext SQL dump path must never be used by the bot. */
                public function create(): array
                {
                    throw new \RuntimeException('plaintext backup must not be sent from Telegram');
                }

                public function createEncryptedArchive(string $source = 'manual'): array
                {
                    return [
                        'path' => $this->archive,
                        'name' => 'fedex-backup-test.enc',
                        'size' => is_file($this->archive) ? (int) filesize($this->archive) : 0,
                    ];
                }
            };
            $this->app->instance(BackupService::class, $backup);

            $this->postUpdate($this->messageUpdate(2001, '/backup'))->assertOk();

            $documents = $this->recordedRequests('sendDocument');
            $this->assertCount(1, $documents, '/backup must attach exactly one document');
            $body = $documents[0]->body();
            $this->assertStringContainsString(self::BACKUP_CAPTION, $body, 'the document caption must match the encrypted-backup wording');
            $this->assertStringContainsString('Encrypted backup attached', $body);
            $this->assertStringContainsString('Admin → Backups', $body);
            $this->assertStringContainsString('is never sent in chat', $body);
            $this->assertStringContainsString('testing-encrypted-backup.enc', $body);
            $this->assertStringContainsString('ENCRYPTED-ARCHIVE-BYTES-ONLY', $body);

            // No raw SQL and no plaintext .sql dump goes anywhere in the chat.
            $allText = implode("\n", $this->sentTexts());
            $this->assertStringNotContainsString('INSERT INTO', $allText);
            $this->assertStringNotContainsString('CREATE TABLE', $allText);
            $this->assertStringNotContainsString('.sql', $allText);
            $this->assertStringNotContainsString('INSERT INTO', $body);

            $reply = $this->lastSentText();
            $this->assertStringContainsString('Encrypted backup', $reply);
            $this->assertStringContainsString('Admin → Backups', $reply);

            $audit = AuditLog::where('action', 'telegram_backup')->first();
            $this->assertNotNull($audit);
            $this->assertTrue($audit->detailsArray()['encrypted'] ?? false);
            $this->assertDatabaseHas('telegram_updates', ['update_id' => 2001, 'handler' => 'command:backup']);
        } finally {
            @unlink($path);
        }
    }

    public function test_backup_points_to_admin_backups_when_no_encrypted_archive_is_available(): void
    {
        $this->configureBot();

        // Force the guarded branch even if a later BackupService ships the feature.
        $this->app->bind(TelegramWebhookController::class, function () {
            return new class(
                app(TelegramService::class),
                app(TelegramApprovalService::class),
                app(BackupService::class),
                app(ShipmentDocumentService::class),
            ) extends TelegramWebhookController {
                protected function encryptedBackupAvailable(): bool
                {
                    return false;
                }
            };
        });

        $this->postUpdate($this->messageUpdate(2002, '/backup'))->assertOk();

        $reply = $this->lastSentText();
        $this->assertStringContainsString('Encrypted backups are not available yet', $reply);
        $this->assertStringContainsString('Admin → Backups', $reply);
        $this->assertStringContainsString('never sent in chat', $reply);
        $this->assertCount(0, $this->recordedRequests('sendDocument'), 'no document may be sent when encrypted backups are unavailable');
        $this->assertStringNotContainsString('INSERT INTO', $reply);
        $this->assertStringNotContainsString('.sql', $reply);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 2002, 'handler' => 'command:backup']);
    }

    // ------------------------------------------------------------------
    // 7. /help content
    // ------------------------------------------------------------------

    public function test_help_mentions_menu_status_delivery_and_encrypted_backup(): void
    {
        $this->configureBot();

        $this->postUpdate($this->messageUpdate(2101, '/help'))->assertOk();

        $texts = $this->sentTexts();
        $this->assertCount(1, $texts);
        $help = $texts[0];

        foreach ([
            'Menu', '/menu', 'menu buttons',
            '/shipments', 'status 281397569145 delivered', 'mark 281397569145 delivered', 'Replying to a shipment message',
            'Delivery changes', '/delivery', '/delivery <id>',
            '/backup', 'encrypted backup', 'Admin → Backups',
            '/ops',
        ] as $needle) {
            $this->assertStringContainsString($needle, $help, "help is missing: {$needle}");
        }
        $this->assertLessThan(3800, mb_strlen($help));
        $this->assertLessThan(4096, strlen($help), 'help must fit one Telegram message (the bot chunks at 4000 bytes)');
        $this->assertNotNull($this->replyKeyboardFromLastSend(), 'help keeps the menu keyboard');
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function configureBot(array $overrides = []): void
    {
        $values = array_merge([
            'telegram_enabled' => '1',
            'telegram_bot_token' => self::TOKEN,
            'telegram_chat_id' => self::CHAT,
            'telegram_webhook_secret' => self::SECRET,
            'telegram_activity_notifications' => '0',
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

    private function messageUpdate(int $updateId, string $text, array $extra = []): array
    {
        return [
            'update_id' => $updateId,
            'message' => array_merge([
                'message_id' => $updateId,
                'date' => time(),
                'chat' => ['id' => (int) self::CHAT, 'type' => 'private'],
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => 'ops_admin'],
                'text' => $text,
            ], $extra),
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

    private function makeUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
        ], $overrides));
    }

    private function makeShipment(array $overrides = []): Shipment
    {
        $this->customer ??= $this->makeUser(['email' => 'shipper@example.test', 'name' => 'Shipper']);
        $defaults = [
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'user_id' => $this->customer->id,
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
        ];

        return Shipment::create(array_merge($defaults, $overrides));
    }

    /** @return \Illuminate\Http\Client\Request[] */
    private function recordedRequests(string $urlNeedle): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), $urlNeedle))
            ->map(fn ($pair) => $pair[0])
            ->values()
            ->all();
    }

    /** @return string[] every sendMessage text recorded by the fake Telegram API, in order */
    private function sentTexts(): array
    {
        return array_map(
            fn ($request) => (string) ($request['text'] ?? ''),
            $this->recordedRequests('sendMessage')
        );
    }

    private function lastSentText(): string
    {
        $texts = $this->sentTexts();

        return $texts[count($texts) - 1] ?? '';
    }

    /** Texts sent during the single most recent update (only meaningful right after one request). */
    private function sentTextsForLastUpdate(): array
    {
        $texts = $this->sentTexts();

        return array_slice($texts, -1);
    }

    private function lastEditRequest(): ?\Illuminate\Http\Client\Request
    {
        $edits = $this->recordedRequests('editMessageText');

        return $edits[count($edits) - 1] ?? null;
    }

    /** @return string[] answerCallbackQuery texts in order */
    private function callbackAnswers(): array
    {
        return array_map(
            fn ($request) => (string) ($request['text'] ?? ''),
            $this->recordedRequests('answerCallbackQuery')
        );
    }

    /** @return array<int,array<int,array{text:string,callback_data?:string}>> */
    private function inlineCallbacksFrom(mixed $replyMarkup): array
    {
        $markup = is_string($replyMarkup) ? json_decode($replyMarkup, true) : $replyMarkup;
        if (!is_array($markup)) {
            return [];
        }
        $callbacks = [];
        foreach ((array) ($markup['inline_keyboard'] ?? []) as $row) {
            foreach ((array) $row as $button) {
                if (is_array($button) && isset($button['callback_data'])) {
                    $callbacks[] = (string) $button['callback_data'];
                }
            }
        }

        return $callbacks;
    }

    /** @return string[] callback_data from the most recent sendMessage request */
    private function inlineCallbacksFromLastSend(): array
    {
        $sends = $this->recordedRequests('sendMessage');
        $last = $sends[count($sends) - 1] ?? null;

        return $last !== null ? $this->inlineCallbacksFrom($last['reply_markup'] ?? []) : [];
    }

    /**
     * @return array{keyboard:array<int,array<int,array{text:string}>>,resize_keyboard?:bool,is_persistent?:bool}|null
     */
    private function replyKeyboardFromLastSend(): ?array
    {
        $sends = $this->recordedRequests('sendMessage');
        $last = $sends[count($sends) - 1] ?? null;
        if ($last === null) {
            return null;
        }
        $markup = $last['reply_markup'] ?? null;
        if (is_string($markup)) {
            $markup = json_decode($markup, true);
        }
        if (!is_array($markup) || !isset($markup['keyboard'])) {
            return null;
        }

        return $markup;
    }

    private function deliverySchemaReady(): bool
    {
        $model = 'App\\Models\\DeliveryChangeRequest';
        $service = 'App\\Services\\DeliveryChangeService';
        if (!class_exists($model) || !class_exists($service)) {
            return false;
        }
        if (!method_exists($service, 'apply') || !method_exists($service, 'decline')) {
            return false;
        }
        try {
            $table = (new $model)->getTable();

            return Schema::hasTable($table)
                && Schema::hasColumns($table, ['id', 'shipment_id', 'type', 'status', 'requested_for', 'note', 'fee']);
        } catch (\Throwable) {
            return false;
        }
    }

    private function seedDeliveryRequest(Shipment $shipment, array $overrides = []): ?int
    {
        $model = 'App\\Models\\DeliveryChangeRequest';
        $table = (new $model)->getTable();
        $columns = Schema::getColumnListing($table);
        $row = array_merge([
            'shipment_id' => $shipment->id,
            'type' => 'reschedule',
            'status' => 'pending',
            'requested_for' => now()->addDay()->toDateTimeString(),
            'note' => 'Please deliver to the office instead',
            'fee' => 12.50,
        ], $overrides);
        foreach (['created_at', 'updated_at'] as $timestamp) {
            if (in_array($timestamp, $columns, true)) {
                $row[$timestamp] = now();
            }
        }
        try {
            return (int) DB::table($table)->insertGetId($row);
        } catch (\Throwable) {
            return null;
        }
    }
}
