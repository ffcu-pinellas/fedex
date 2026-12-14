<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Interactive shipment note / photo / POD-photo flows on Telegram:
 * card buttons + reply prompts capture the next text or photo message and
 * publish it on the public tracking page (note event, event photo, POD).
 */
class TelegramShipmentMediaTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'unit-test-webhook-secret-0123456789';

    private const CHAT = '123456789';

    private const TOKEN = '123456789:AAFakeTokenForTestsOnly0123456789';

    private const PHOTO_BYTES = "\xFF\xD8\xFF\xE0fake-jpeg-bytes-for-tests";

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Storage::fake('local');

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/file/bot*' => Http::response(self::PHOTO_BYTES, 200),
            'api.telegram.org/bot*/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/file_1.jpg']], 200),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1001]], 200),
        ]);
    }

    public function test_shipment_card_offers_note_photo_and_pod_buttons(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment();

        $this->postUpdate($this->messageUpdate(2001, '/shipment ' . $shipment->tracking_number))->assertOk();

        $callbacks = $this->inlineCallbacksFromLastSend();
        $this->assertContains('shipnote:' . $shipment->id, $callbacks);
        $this->assertContains('shipphoto:' . $shipment->id, $callbacks);
        $this->assertContains('shippod:' . $shipment->id, $callbacks);
    }

    public function test_note_command_posts_customer_visible_tracking_note(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment();

        $this->postUpdate($this->messageUpdate(2002, '/note ' . $shipment->tracking_number . ' Left at front door'))->assertOk();

        $this->assertDatabaseHas('tracking_events', [
            'shipment_id' => $shipment->id,
            'type' => 'note',
            'remark_visible' => 'Left at front door',
        ]);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 2002, 'handler' => 'command:note']);
        $this->assertStringContainsString('Note posted', $this->lastSentText() . implode(' ', $this->sentTexts()));

        // Visible on the public tracking page.
        $this->get('/portal/track?number=' . $shipment->tracking_number)
            ->assertOk()
            ->assertSee('Left at front door');
    }

    public function test_note_button_prompt_captures_next_text_message(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment();

        $this->postUpdate($this->callbackUpdate(2003, 'shipnote:' . $shipment->id))->assertOk();
        $this->assertStringContainsString('Add a note', implode(' ', $this->sentTexts()));
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 2003, 'handler' => 'callback:shipnote']);

        $this->postUpdate($this->messageUpdate(2004, 'Driver is two streets away'))->assertOk();

        $this->assertDatabaseHas('tracking_events', [
            'shipment_id' => $shipment->id,
            'type' => 'note',
            'remark_visible' => 'Driver is two streets away',
        ]);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 2004, 'handler' => 'message:shipment_prompt']);
    }

    public function test_reply_note_prefix_to_shipment_card_posts_note(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment();

        // Open the card first so the bot message is remembered (fake id 1001).
        $this->postUpdate($this->messageUpdate(2005, '/shipment ' . $shipment->tracking_number))->assertOk();

        $this->postUpdate($this->messageUpdate(2006, 'note: Guard desk has it', [
            'reply_to_message' => [
                'message_id' => 1001,
                'chat' => ['id' => (int) self::CHAT, 'type' => 'private'],
                'from' => ['id' => 999, 'is_bot' => true],
                'text' => $shipment->tracking_number,
            ],
        ]))->assertOk();

        $this->assertDatabaseHas('tracking_events', [
            'shipment_id' => $shipment->id,
            'type' => 'note',
            'remark_visible' => 'Guard desk has it',
        ]);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 2006, 'handler' => 'message:reply_shipment']);
    }

    public function test_photo_prompt_attaches_photo_to_tracking_note(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment();

        $this->postUpdate($this->callbackUpdate(2007, 'shipphoto:' . $shipment->id))->assertOk();

        $this->postUpdate($this->photoUpdate(2008, 'At the Memphis hub'))->assertOk();

        $event = TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'note')->first();
        $this->assertNotNull($event);
        $this->assertSame('At the Memphis hub', $event->remark_visible);
        $this->assertNotEmpty($event->photo_path);
        Storage::disk('local')->assertExists($event->photo_path);
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 2008, 'handler' => 'message:shipment_photo']);

        // Public tracking page shows the photo.
        $this->get('/portal/track?number=' . $shipment->tracking_number)
            ->assertOk()
            ->assertSee(route('portal.track.eventPhoto', $event), false);
    }

    public function test_pod_photo_marks_delivered_and_publishes_proof(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment(['status' => 'out_for_delivery']);

        $this->postUpdate($this->callbackUpdate(2009, 'shippod:' . $shipment->id))->assertOk();
        $this->postUpdate($this->photoUpdate(2010, ''))->assertOk();

        $shipment->refresh();
        $this->assertSame('delivered', $shipment->status);
        $this->assertNotEmpty($shipment->pod_photo_path);
        Storage::disk('local')->assertExists($shipment->pod_photo_path);

        $delivered = TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivered')->first();
        $this->assertNotNull($delivered);
        $this->assertNotEmpty($delivered->photo_path);
        Storage::disk('local')->assertExists($delivered->photo_path);
    }

    public function test_cancel_clears_an_open_note_prompt(): void
    {
        $this->configureBot();
        $shipment = $this->makeShipment();

        $this->postUpdate($this->callbackUpdate(2011, 'shipnote:' . $shipment->id))->assertOk();
        $this->postUpdate($this->messageUpdate(2012, '/cancel'))->assertOk();
        $this->postUpdate($this->messageUpdate(2013, 'Driver is two streets away'))->assertOk();

        $this->assertSame(0, TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'note')->count());
    }

    // ------------------------------------------------------------------
    // Helpers (mirrors TelegramInteractiveMenuTest)
    // ------------------------------------------------------------------

    private function configureBot(): void
    {
        foreach ([
            'telegram_enabled' => '1',
            'telegram_bot_token' => self::TOKEN,
            'telegram_chat_id' => self::CHAT,
            'telegram_webhook_secret' => self::SECRET,
            'telegram_activity_notifications' => '0',
        ] as $key => $value) {
            Setting::setValue($key, $value, $key === 'telegram_enabled' ? 'bool' : 'string', 'telegram');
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

    private function photoUpdate(int $updateId, string $caption): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => $updateId,
                'date' => time(),
                'chat' => ['id' => (int) self::CHAT, 'type' => 'private'],
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => 'ops_admin'],
                'caption' => $caption,
                'photo' => [
                    ['file_id' => 'small-file', 'file_unique_id' => 'u1', 'width' => 90, 'height' => 90, 'file_size' => 1200],
                    ['file_id' => 'large-file', 'file_unique_id' => 'u2', 'width' => 1280, 'height' => 960, 'file_size' => 54321],
                ],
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

    private function makeUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
        ], $overrides));
    }

    private function makeShipment(array $overrides = []): Shipment
    {
        $customer = $this->makeUser(['email' => 'shipper@example.test', 'name' => 'Shipper']);
        $defaults = [
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'user_id' => $customer->id,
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
}
