<?php

namespace Tests\Feature;

use App\Mail\ShipmentDocumentsMail;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Interactive Telegram shipment wizard + admin document delivery.
 *
 * No real bot token or chat is used: the Telegram Bot API is faked, the mailer
 * is faked, and the local sqlite database is migrated per test.
 */
class TelegramShipmentWizardTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'wizard-webhook-secret-0123456789abcdef';

    private const CHAT = '123456789';

    private const TOKEN = '123456789:AAWizardFakeTokenForTestsOnly012345';

    private const USERNAME = 'ops_admin';

    private User $admin;

    private User $customer;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
            'services.telegram.actor_map' => null,
            'services.geoip.url' => 'https://ipwho.is/',
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Cache::flush();

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1001]], 200),
            'ipwho.is/*' => Http::response([
                'success' => true,
                'city' => 'Austin',
                'region' => 'Texas',
                'country' => 'United States',
            ], 200),
        ]);
        Mail::fake();

        $this->admin = User::factory()->create([
            'name' => 'Ops Admin',
            'email' => 'ops-admin@example.test',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $this->customer = User::factory()->create([
            'name' => 'Demo Customer',
            'email' => 'customer@example.test',
            'role' => 'user',
            'is_active' => true,
        ]);
        $this->service = Service::create([
            'code' => 'PO',
            'name' => 'FedEx Priority Overnight',
            'description' => 'Overnight express',
            'base_rate' => 25,
            'per_kg_rate' => 4,
            'estimated_days' => 1,
            'tracking_format' => '12',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->configureBot([
            'telegram_actor_map' => '@' . self::USERNAME . '=ops-admin@example.test',
        ]);
    }

    // ------------------------------------------------------------------
    // Wizard happy path
    // ------------------------------------------------------------------

    public function test_wizard_happy_path_creates_shipment_and_sends_documents(): void
    {
        $this->postUpdate($this->messageUpdate(100, '/newshipment'))->assertOk()->assertJson(['ok' => true]);
        $this->assertTelegramTextSent('step 1/7');

        // Step 1 — customer e-mail (guest, no account).
        $this->postUpdate($this->messageUpdate(101, 'guest@example.test'))->assertOk();
        $this->assertTelegramTextSent('step 2/7');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains(json_encode($request['reply_markup'] ?? []), 'wsvc:' . $this->service->id));

        // Step 2 — service selection from the inline keyboard.
        $this->postUpdate($this->callbackUpdate(102, 'wsvc:' . $this->service->id))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'answerCallbackQuery')
            && str_contains((string) ($request['text'] ?? ''), 'Service selected'));
        $this->assertTelegramTextSent('step 3/7');

        // Steps 3-6 — sender, recipient, package, declared value.
        $this->postUpdate($this->messageUpdate(103, 'Acme Corp | +1 901 555 0100 | 1 FedEx Pkwy | Memphis | TN | 38120 | US'))->assertOk();
        $this->assertTelegramTextSent('step 4/7');
        $this->postUpdate($this->messageUpdate(104, 'Joseph Mounts | +1 302 555 0142 | 131 Beaver Pond Rd | Harrington | DE | 19952 | US'))->assertOk();
        $this->assertTelegramTextSent('step 5/7');
        $this->postUpdate($this->messageUpdate(105, '2.5 | 30 | 20 | 10 | 2'))->assertOk();
        $this->assertTelegramTextSent('step 6/7');
        $this->postUpdate($this->messageUpdate(106, '250 | Documents'))->assertOk();
        $this->assertTelegramTextSent('step 7/7');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains(json_encode($request['reply_markup'] ?? []), 'wconf:create'));

        // Step 7 — confirm with the inline ✅ button.
        $this->postUpdate($this->callbackUpdate(107, 'wconf:create'))->assertOk();

        $shipment = Shipment::where('guest_email', 'guest@example.test')->first();
        $this->assertNotNull($shipment, 'the wizard must create the guest shipment');
        $this->assertNull($shipment->user_id, 'unknown e-mail becomes a guest shipment');
        $this->assertSame($this->service->id, $shipment->service_id);
        $this->assertSame('label_created', $shipment->status);
        $this->assertEquals(2.5, (float) $shipment->weight_kg);
        $this->assertSame(2, (int) $shipment->packages);
        $this->assertSame('Memphis', $shipment->sender_city);
        $this->assertSame('Harrington', $shipment->recipient_city);
        $this->assertTrue(TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'label_created')->exists());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'shipment.created_telegram',
            'subject_id' => $shipment->id,
        ]);

        $tracking = (string) $shipment->tracking_number;

        // Three PDFs were uploaded to the chat, each captioned with the tracking number.
        $documentRequests = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'sendDocument'))
            ->values();
        $this->assertCount(3, $documentRequests, 'label + receipt + tracking summary must be uploaded');
        foreach ($documentRequests as [$request]) {
            $this->assertTrue($request->hasFile('document'), 'each upload carries a document file');
            $captions = collect($request->data())->where('name', 'caption')->pluck('contents')->implode(' ');
            $this->assertStringContainsString($tracking, (string) $captions);
        }

        // Success message with the tracking number and the admin link.
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) ($request['text'] ?? ''), '✅ Shipment created')
            && str_contains((string) ($request['text'] ?? ''), $tracking)
            && str_contains((string) ($request['text'] ?? ''), '/portal/admin/shipments/' . $shipment->id));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
            && str_contains((string) ($request['text'] ?? ''), 'Shipment created'));

        // Customer e-mail with all three PDFs attached.
        Mail::assertSent(ShipmentDocumentsMail::class, fn (ShipmentDocumentsMail $mail) => $mail->hasTo('guest@example.test')
            && count($mail->attachments()) === 3);

        // The wizard state is cleared, so later plain text is not consumed.
        $this->postUpdate($this->messageUpdate(108, 'anything else'))->assertOk();
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 108, 'handler' => 'ignored:not_a_command']);
        $this->assertDatabaseCount('shipments', 1);
    }

    public function test_wizard_links_an_existing_customer_account(): void
    {
        $this->runWizardToConfirm('customer@example.test', 200);
        $this->postUpdate($this->callbackUpdate(207, 'wconf:create'))->assertOk();

        $shipment = Shipment::where('user_id', $this->customer->id)->first();
        $this->assertNotNull($shipment, 'a known e-mail must link the shipment to the account');
        $this->assertNull($shipment->guest_email);
        $this->assertSame($this->customer->id, $shipment->user_id);
    }

    public function test_wizard_start_shows_the_cancel_tip(): void
    {
        $this->postUpdate($this->messageUpdate(90, '/newshipment'))->assertOk();

        $this->assertTelegramTextSent('step 1/7');
        $this->assertTelegramTextSent('Tip: send /cancel at any time to stop.');
    }

    // ------------------------------------------------------------------
    // Cancel / invalid input / authorization
    // ------------------------------------------------------------------

    public function test_cancel_clears_wizard_state_and_creates_nothing(): void
    {
        $this->postUpdate($this->messageUpdate(300, '/newshipment'))->assertOk();
        $this->postUpdate($this->messageUpdate(301, '/cancel'))->assertOk();

        $this->assertTelegramTextSent('cancelled');
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 301, 'handler' => 'command:cancel']);

        // No wizard state left: plain text is ignored instead of advancing steps.
        $this->postUpdate($this->messageUpdate(302, 'create'))->assertOk();
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 302, 'handler' => 'ignored:not_a_command']);
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_invalid_step_input_re_prompts_without_advancing(): void
    {
        $this->postUpdate($this->messageUpdate(400, '/newshipment'))->assertOk();

        $this->postUpdate($this->messageUpdate(401, 'not-an-email'))->assertOk();
        $this->assertTelegramTextSent("doesn't look like an e-mail");

        // Still on step 1: a valid e-mail advances to the service keyboard.
        $this->postUpdate($this->messageUpdate(402, 'guest2@example.test'))->assertOk();
        $this->assertTelegramTextSent('step 2/7');

        // Unknown service code re-sends the selection keyboard.
        $this->postUpdate($this->messageUpdate(403, 'NOPE-SERVICE'))->assertOk();
        $this->assertTelegramTextSent('could not match');

        // Invalid weight at the package step is rejected (button selection first).
        $this->postUpdate($this->callbackUpdate(404, 'wsvc:' . $this->service->id))->assertOk();
        $this->postUpdate($this->messageUpdate(405, 'Acme | | 1 FedEx Pkwy | Memphis | TN | 38120 | US'))->assertOk();
        $this->postUpdate($this->messageUpdate(406, 'Recipient | | 2 Main St | Newton | KS | 67114 | US'))->assertOk();
        $this->postUpdate($this->messageUpdate(407, 'heavy | 30 | 20 | 10 | 1'))->assertOk();
        $this->assertTelegramTextSent('Weight is required');

        // The shipment was never created by these rejected inputs.
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_unauthorized_chat_cannot_start_the_wizard(): void
    {
        $this->postUpdate($this->messageUpdate(500, '/newshipment', '999999999'))->assertOk()->assertJson(['ok' => true]);

        $this->assertDatabaseHas('telegram_updates', ['update_id' => 500, 'handler' => 'ignored:unauthorized_chat']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_wizard_refuses_when_actor_is_not_mapped_to_staff(): void
    {
        // Mapping resolves to a customer account — not a staff actor.
        $this->configureBot(['telegram_actor_map' => '@' . self::USERNAME . '=customer@example.test']);

        $this->postUpdate($this->messageUpdate(600, '/newshipment'))->assertOk();
        $this->assertTelegramTextSent('needs a mapped staff account');

        // No wizard state was opened, so the next text is not swallowed.
        $this->postUpdate($this->messageUpdate(601, 'guest@example.test'))->assertOk();
        $this->assertDatabaseHas('telegram_updates', ['update_id' => 601, 'handler' => 'ignored:not_a_command']);
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_confirm_cancel_button_aborts_without_creating(): void
    {
        $this->runWizardToConfirm(null, 700);

        // Instead of tapping create, tap cancel on the confirmation card.
        $this->postUpdate($this->callbackUpdate(710, 'wconf:cancel'))->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'editMessageText')
            && str_contains((string) ($request['text'] ?? ''), 'cancelled'));
        $this->assertDatabaseCount('shipments', 0);
    }

    // ------------------------------------------------------------------
    // Admin document delivery
    // ------------------------------------------------------------------

    public function test_admin_can_download_all_three_pdfs(): void
    {
        $shipment = $this->makeShipment();

        foreach (['admin.shipments.documents.label', 'admin.shipments.documents.receipt', 'admin.shipments.documents.summary'] as $route) {
            $response = $this->actingAs($this->admin)->get(route($route, $shipment));
            $response->assertOk();
            $response->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-1.4', (string) $response->getContent());
            $this->assertStringContainsString('%%EOF', (string) $response->getContent());
        }
    }

    public function test_officer_can_download_another_customers_pdf_via_portal_route(): void
    {
        $officer = User::factory()->create([
            'name' => 'Olivia Officer',
            'email' => 'officer@example.test',
            'role' => 'officer',
            'is_active' => true,
        ]);
        $shipment = $this->makeShipment();

        $response = $this->actingAs($officer)->get(route('portal.shipments.label', $shipment));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($officer)->get(route('portal.shipments.receipt', $shipment))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_admin_email_action_sends_label_receipt_and_summary_as_attachments(): void
    {
        $shipment = $this->makeShipment();

        $response = $this->actingAs($this->admin)->post(route('admin.shipments.documents.email', $shipment), [
            'email' => 'customer@example.test',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Mail::assertSent(ShipmentDocumentsMail::class, function (ShipmentDocumentsMail $mail) use ($shipment) {
            $names = array_map(fn ($document) => $document['name'], $mail->documents);

            return $mail->hasTo('customer@example.test')
                && count($mail->attachments()) === 3
                && in_array('FedEx-Label-' . $shipment->tracking_number . '.pdf', $names, true)
                && in_array('FedEx-Receipt-' . $shipment->tracking_number . '.pdf', $names, true)
                && in_array('FedEx-Tracking-Summary-' . $shipment->tracking_number . '.pdf', $names, true);
        });

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'shipment.documents_emailed',
            'subject_id' => $shipment->id,
        ]);
    }

    public function test_admin_email_action_defaults_to_the_owner_address(): void
    {
        $shipment = $this->makeShipment();

        $this->actingAs($this->admin)
            ->post(route('admin.shipments.documents.email', $shipment))
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(ShipmentDocumentsMail::class, fn (ShipmentDocumentsMail $mail) => $mail->hasTo($this->customer->email));
    }

    public function test_admin_telegram_action_uploads_all_three_pdfs(): void
    {
        $shipment = $this->makeShipment();

        $this->actingAs($this->admin)
            ->post(route('admin.shipments.documents.telegram', $shipment))
            ->assertRedirect()
            ->assertSessionHas('success');

        $uploads = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'sendDocument'));
        $this->assertCount(3, $uploads);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'shipment.documents_telegram',
            'subject_id' => $shipment->id,
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** Walk the wizard up to the confirmation card. */
    private function runWizardToConfirm(?string $email, int $updateId): void
    {
        $this->postUpdate($this->messageUpdate($updateId++, '/newshipment'))->assertOk();
        $this->postUpdate($this->messageUpdate($updateId++, $email ?? 'guest@example.test'))->assertOk();
        $this->postUpdate($this->callbackUpdate($updateId++, 'wsvc:' . $this->service->id))->assertOk();
        $this->postUpdate($this->messageUpdate($updateId++, 'Acme Corp | +1 901 555 0100 | 1 FedEx Pkwy | Memphis | TN | 38120 | US'))->assertOk();
        $this->postUpdate($this->messageUpdate($updateId++, 'Joseph Mounts | +1 302 555 0142 | 131 Beaver Pond Rd | Harrington | DE | 19952 | US'))->assertOk();
        $this->postUpdate($this->messageUpdate($updateId++, '2.5 | 30 | 20 | 10 | 2'))->assertOk();
        $this->postUpdate($this->messageUpdate($updateId, '250 | Documents'))->assertOk();
    }

    private function makeShipment(array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'user_id' => $this->customer->id,
            'service_id' => $this->service->id,
            'status' => 'label_created',
            'sender_name' => 'Acme Corp',
            'sender_phone' => '+1 901 555 0100',
            'sender_address' => '1 FedEx Pkwy',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'sender_postal' => '38120',
            'sender_country' => 'US',
            'recipient_name' => 'Joseph Mounts',
            'recipient_phone' => '+1 302 555 0142',
            'recipient_address' => '131 Beaver Pond Rd',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'recipient_postal' => '19952',
            'recipient_country' => 'US',
            'weight_kg' => 2.5,
            'packages' => 1,
            'declared_value' => 250,
        ], $overrides));
    }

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

    private function messageUpdate(int $updateId, string $text, string $chatId = self::CHAT): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => $updateId,
                'date' => time(),
                'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => self::USERNAME],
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
                'from' => ['id' => 555, 'is_bot' => false, 'first_name' => 'Ops', 'username' => self::USERNAME],
                'data' => $data,
                'message' => [
                    'message_id' => 500 + $updateId,
                    'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                ],
            ],
        ];
    }

    private function assertTelegramTextSent(string $needle): void
    {
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) ($request['text'] ?? ''), $needle));
    }
}
